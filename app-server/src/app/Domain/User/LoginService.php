<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\Util\AccountFormat;
use App\Domain\Auth\VerificationCodeService;

/**
 * 登录业务服务（账密 / 短信验证码）
 *
 * 收口登录的业务规则（与存储、验证码网关解耦，纯类可测）：
 *  - loginByPassword()：account 自动识别手机 / 邮箱 → 查账号 + password_verify；
 *    账号不存在或密码错误一律抛 {@see Code::CREDENTIALS_INVALID}（统一文案，不泄露账号是否存在，防枚举）。
 *  - loginBySms()    ：仅手机号 → 先查账号（命中未注册抛 {@see Code::ACCOUNT_NOT_FOUND}，
 *    在消费验证码之前判断，避免误烧用户验证码，与注册查重口径一致）→ 一次性校验验证码（复用 {@see VerificationCodeService}）。
 *  - 两路均校验账号状态（status≠1 抛 {@see Code::FORBIDDEN}），失败均不泄露敏感信息。
 *
 * 返回持久化的完整用户行（snake_case 列名 + 解码后的数组列，含 effective_role_code），
 * 由调用方经 {@see UserPresenter} 序列化、{@see UserTokenIssuer} 签发令牌。
 */
final class LoginService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly VerificationCodeService $codes
    ) {
    }

    /**
     * 账密登录：account 为手机号或邮箱。
     *
     * @return array<string, mixed> 命中的完整用户行
     * @throws BizException 入参为空（400）、账号或密码错误（CREDENTIALS_INVALID）、账号禁用（403）
     */
    public function loginByPassword(string $account, string $password): array
    {
        $account = trim($account);
        if ($account === '' || $password === '') {
            throw new BizException('请输入账号与密码', Code::BAD_REQUEST);
        }

        $channel = $this->detectChannel($account);
        // 账号格式非法 / 不存在 / 密码不匹配：统一凭据错误，不区分以防账号枚举
        if ($channel === null) {
            throw new BizException('账号或密码错误', Code::CREDENTIALS_INVALID);
        }

        $row = $this->users->findByAccount($channel, $account);
        if ($row === null || !$this->passwordMatches($password, $row)) {
            throw new BizException('账号或密码错误', Code::CREDENTIALS_INVALID);
        }

        $this->assertActive($row);

        return $row;
    }

    /**
     * 短信验证码登录（仅手机号）。
     *
     * @return array<string, mixed> 命中的完整用户行
     * @throws BizException 手机号格式非法（400）、未注册（ACCOUNT_NOT_FOUND）、
     *                      验证码错误（CODE_INVALID）或过期（CODE_EXPIRED）、账号禁用（403）
     */
    public function loginBySms(string $mobile, string $code): array
    {
        $mobile = trim($mobile);
        if (!AccountFormat::isMobile($mobile)) {
            throw new BizException('手机号格式不正确', Code::BAD_REQUEST);
        }

        // 先查账号：未注册不消费验证码（避免误烧用户验证码，与注册查重前置同口径），并引导前往注册
        $row = $this->users->findByAccount('mobile', $mobile);
        if ($row === null) {
            throw new BizException('该手机号尚未注册，请先注册', Code::ACCOUNT_NOT_FOUND);
        }

        // 验证码一次性校验（login 场景，复用 US-014 校验，CODE_INVALID/CODE_EXPIRED 已就位）
        $this->codes->verify('mobile', $mobile, 'login', $code);

        $this->assertActive($row);

        return $row;
    }

    /** 自动识别账号渠道：邮箱优先（含 @），否则按手机号规则；都不匹配返回 null。 */
    private function detectChannel(string $account): ?string
    {
        if (AccountFormat::isEmail($account)) {
            return 'email';
        }
        if (AccountFormat::isMobile($account)) {
            return 'mobile';
        }

        return null;
    }

    /** 校验明文密码与存储哈希；password_hash 为空（短信 / 第三方用户）一律视作不匹配。 */
    private function passwordMatches(string $password, array $row): bool
    {
        $hash = (string) ($row['password_hash'] ?? '');

        return $hash !== '' && password_verify($password, $hash);
    }

    /** 账号状态闸：status 存在且非 1（禁用）→ 403。 */
    private function assertActive(array $row): void
    {
        if (array_key_exists('status', $row) && (int) $row['status'] !== 1) {
            throw new BizException('账号已被禁用，请联系主办方', Code::FORBIDDEN);
        }
    }
}
