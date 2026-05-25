<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use App\Common\Code;
use App\Common\Exception\BizException;
use Closure;

/**
 * 验证码业务服务
 *
 * 收口发码 / 校验的业务规则（与具体存储、第三方网关解耦，纯类可测）：
 *  - issue() ：频率限制（重发间隔 + 窗口内次数上限）→ 生成验证码 → 存储；超限抛 {@see Code::TOO_MANY_REQUESTS}。
 *  - verify()：校验验证码并一次性消费；缺失/过期抛 {@see Code::CODE_EXPIRED}，不匹配抛 {@see Code::CODE_INVALID}。
 *
 * 开发期固定验证码（fixedCode 非空）：issue 生成固定值、verify 直接放行匹配的固定值（无需持久化即可走通链路）；
 * 生产留空 → 随机验证码 + 真实持久化存储（见 {@see VerificationCodeStore} 注释）。
 *
 * 频率与时长由配置注入；时钟可注入以便测试确定性（默认 time()）。
 */
final class VerificationCodeService
{
    private readonly Closure $clock;

    public function __construct(
        private readonly VerificationCodeStore $store,
        private readonly int $codeLength = 6,
        private readonly int $ttlSeconds = 300,
        private readonly int $resendIntervalSeconds = 60,
        private readonly int $maxPerWindow = 5,
        private readonly int $windowSeconds = 3600,
        private readonly string $fixedCode = '',
        ?callable $clock = null
    ) {
        $this->clock = $clock !== null ? Closure::fromCallable($clock) : static fn (): int => time();
    }

    /**
     * 从配置数组构造（app.auth.verification）。
     *
     * @param array<string, mixed> $cfg
     */
    public static function fromConfig(VerificationCodeStore $store, array $cfg, ?callable $clock = null): self
    {
        return new self(
            $store,
            (int) ($cfg['code_length'] ?? 6),
            (int) ($cfg['ttl'] ?? 300),
            (int) ($cfg['resend_interval'] ?? 60),
            (int) ($cfg['max_per_window'] ?? 5),
            (int) ($cfg['window'] ?? 3600),
            (string) ($cfg['fixed_code'] ?? ''),
            $clock
        );
    }

    /**
     * 生成并存储验证码（发码接口调用）。
     *
     * @throws BizException 频率超限（ret=429）
     */
    public function issue(string $channel, string $account, string $scene): VerificationCode
    {
        $now = ($this->clock)();

        // 重发间隔：上一条仍在间隔内则拒绝
        $existing = $this->store->find($channel, $account, $scene);
        if ($existing !== null && ($now - $existing->issuedAt) < $this->resendIntervalSeconds) {
            $wait = $this->resendIntervalSeconds - ($now - $existing->issuedAt);

            throw new BizException("验证码发送过于频繁，请 {$wait} 秒后再试", Code::TOO_MANY_REQUESTS);
        }

        // 窗口内次数上限
        if ($this->store->countSendsSince($channel, $account, $now - $this->windowSeconds) >= $this->maxPerWindow) {
            throw new BizException('验证码发送次数已达上限，请稍后再试', Code::TOO_MANY_REQUESTS);
        }

        $record = new VerificationCode(
            $channel,
            $account,
            $scene,
            $this->generateCode(),
            $now,
            $now + $this->ttlSeconds
        );
        $this->store->save($record);
        $this->store->recordSend($channel, $account, $now);

        return $record;
    }

    /**
     * 校验验证码并一次性消费（注册 / 短信登录接口调用）。
     *
     * @throws BizException 验证码缺失/过期（ret=CODE_EXPIRED）或错误（ret=CODE_INVALID）
     */
    public function verify(string $channel, string $account, string $scene, string $code): void
    {
        $code = trim($code);
        if ($code === '') {
            throw new BizException('请输入验证码', Code::CODE_INVALID);
        }

        // 开发期固定验证码：直接放行（同时消费可能存在的记录）
        if ($this->fixedCode !== '' && hash_equals($this->fixedCode, $code)) {
            $this->store->delete($channel, $account, $scene);

            return;
        }

        $record = $this->store->find($channel, $account, $scene);
        if ($record === null) {
            throw new BizException('验证码不存在或已失效，请重新获取', Code::CODE_EXPIRED);
        }

        if ($record->isExpired(($this->clock)())) {
            $this->store->delete($channel, $account, $scene);

            throw new BizException('验证码已过期，请重新获取', Code::CODE_EXPIRED);
        }

        if (!hash_equals($record->code, $code)) {
            throw new BizException('验证码错误', Code::CODE_INVALID);
        }

        // 校验通过：一次性消费
        $this->store->delete($channel, $account, $scene);
    }

    /** 生成验证码：配置了固定值则用固定值，否则随机 N 位数字（长度收敛到 4~8）。 */
    private function generateCode(): string
    {
        if ($this->fixedCode !== '') {
            return $this->fixedCode;
        }

        $len = max(4, min(8, $this->codeLength));
        $max = (10 ** $len) - 1;

        return str_pad((string) random_int(0, $max), $len, '0', STR_PAD_LEFT);
    }
}
