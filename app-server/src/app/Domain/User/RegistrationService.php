<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\Util\AccountFormat;
use App\Domain\Auth\VerificationCodeService;

/**
 * 注册业务服务（手机 / 邮箱注册）
 *
 * 收口注册的业务规则（与存储、验证码网关解耦，纯类可测）：
 *  1. 协议确认：未勾选注册协议与隐私政策 → 400；
 *  2. 渠道 / 账号格式 / 密码必填校验（系统边界）；
 *  3. 查重：手机号 / 邮箱已注册 → {@see Code::ACCOUNT_EXISTS}（在消费验证码之前判断，避免误烧用户验证码）；
 *  4. 验证码一次性校验（复用 {@see VerificationCodeService::verify} 的 register 场景，错误/过期携明确码）；
 *  5. 创建账号：密码经 password_hash 存储，默认角色【观众】（高阶角色由票务 / 邀请 / 展商绑定等其他流程升级）。
 *
 * 返回持久化后的完整用户行（snake_case 列名 + 解码后的数组列），由调用方经 {@see UserPresenter} 序列化为前端契约。
 */
final class RegistrationService
{
    /** 密码最小长度（注册系统边界基线）。 */
    private const MIN_PASSWORD_LENGTH = 6;

    public function __construct(
        private readonly UserRepository $users,
        private readonly VerificationCodeService $codes
    ) {
    }

    /**
     * 注册账号。
     *
     * @param string $channel  mobile | email
     * @param string $account  手机号或邮箱
     * @param string $code     验证码
     * @param string $password 明文密码（仅在此哈希，不落库 / 不返回）
     * @param bool   $agreed   是否已勾选注册协议与隐私政策
     * @param string $lang     语言偏好（zh / en），默认 zh
     * @return array<string, mixed> 创建后的完整用户行
     * @throws BizException 协议未确认 / 格式非法 / 密码不合规（400）、查重失败（ACCOUNT_EXISTS）、
     *                      验证码错误（CODE_INVALID）或过期（CODE_EXPIRED）
     */
    public function register(
        string $channel,
        string $account,
        string $code,
        string $password,
        bool $agreed,
        string $lang = 'zh'
    ): array {
        if (!$agreed) {
            throw new BizException('请先阅读并同意注册协议与隐私政策', Code::BAD_REQUEST);
        }

        $channel = $this->normalizeChannel($channel);
        $account = trim($account);

        if (!AccountFormat::matches($channel, $account)) {
            throw new BizException(
                $channel === 'email' ? '邮箱格式不正确' : '手机号格式不正确',
                Code::BAD_REQUEST
            );
        }

        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new BizException('密码至少需要 ' . self::MIN_PASSWORD_LENGTH . ' 位', Code::BAD_REQUEST);
        }

        // 查重在消费验证码之前：重复注册不应烧掉用户已获取的验证码（AC：重复返回明确错误码）
        if ($this->users->findByAccount($channel, $account) !== null) {
            throw new BizException(
                $channel === 'email' ? '该邮箱已注册，请直接登录' : '该手机号已注册，请直接登录',
                Code::ACCOUNT_EXISTS
            );
        }

        // 验证码一次性校验（register 场景）
        $this->codes->verify($channel, $account, 'register', $code);

        $attributes = array(
            'mobile'              => $channel === 'mobile' ? $account : null,
            'email'               => $channel === 'email' ? $account : null,
            'password_hash'       => password_hash($password, PASSWORD_DEFAULT),
            'role_codes'          => array(Role::AUDIENCE),
            'effective_role_code' => Role::AUDIENCE,
            'role_source'         => null,
            'identity_tags'       => array(),
            'lang'                => $this->normalizeLang($lang),
        );

        return $this->users->create($attributes);
    }

    private function normalizeChannel(string $raw): string
    {
        $channel = strtolower(trim($raw));
        if (!in_array($channel, array('mobile', 'email'), true)) {
            throw new BizException('不支持的注册渠道', Code::BAD_REQUEST);
        }

        return $channel;
    }

    private function normalizeLang(string $raw): string
    {
        $lang = strtolower(trim($raw));

        return in_array($lang, array('zh', 'en'), true) ? $lang : 'zh';
    }
}
