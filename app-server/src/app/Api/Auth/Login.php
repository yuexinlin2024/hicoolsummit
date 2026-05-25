<?php

declare(strict_types=1);

namespace App\Api\Auth;

use App\Common\Auth\AuthToken;
use App\Common\BaseApi;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\LoginService;
use App\Domain\User\UserPresenter;
use App\Domain\User\UserTokenIssuer;

use function PhalApi\DI;

/**
 * 登录接口（账密 / 短信验证码）
 *
 * service=App.Auth_Login.login → \App\Api\Auth\Login::login（前端 service：POST /auth/login）
 *
 * 主链路（AC）：
 *  1. 账密登录校验手机 / 邮箱 + 密码；短信登录校验手机号 + 验证码（业务规则下沉 {@see LoginService}）；
 *  2. 登录成功返回 {token, user}（用户对象含 effectiveRoleCode）；
 *  3. 失败返回明确错误码（账密 → CREDENTIALS_INVALID 统一文案防枚举、短信未注册 → ACCOUNT_NOT_FOUND、
 *     验证码 → CODE_INVALID/CODE_EXPIRED、禁用 → 403），不泄露敏感信息。
 *
 * 公开接口（无需登录）。令牌签发与注册（US-015）共用 {@see UserTokenIssuer}：
 * 未配置令牌密钥（开发期）时返回空 token，用户对象仍正常返回。
 */
class Login extends BaseApi
{
    /**
     * @return array<string, mixed>
     */
    public function getRules()
    {
        return array(
            'login' => array(
                'type' => array(
                    'name'    => 'type',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '登录方式：password | sms',
                ),
                'account' => array(
                    'name'    => 'account',
                    'type'    => 'string',
                    'default' => '',
                    'desc'    => '账密登录：手机号或邮箱',
                ),
                'password' => array(
                    'name'    => 'password',
                    'type'    => 'string',
                    'default' => '',
                    'desc'    => '账密登录：登录密码',
                ),
                'mobile' => array(
                    'name'    => 'mobile',
                    'type'    => 'string',
                    'default' => '',
                    'desc'    => '短信登录：手机号',
                ),
                'code' => array(
                    'name'    => 'code',
                    'type'    => 'string',
                    'default' => '',
                    'desc'    => '短信登录：验证码',
                ),
            ),
        );
    }

    /**
     * 登录。
     *
     * @return array{token: string, user: array<string, mixed>}
     * @throws BizException 不支持的登录方式 / 入参（400）、凭据错误、未注册、验证码错误或过期、账号禁用
     */
    public function login(): array
    {
        $service = new LoginService(
            DI()->userRepository,
            VerificationCodeService::fromConfig(
                DI()->verificationCodeStore,
                (array) DI()->config->get('app.auth.verification', array())
            )
        );

        $type = strtolower(trim((string) $this->type));
        $row = match ($type) {
            'password' => $service->loginByPassword((string) $this->account, (string) $this->password),
            'sms'      => $service->loginBySms((string) $this->mobile, (string) $this->code),
            default    => throw new BizException('不支持的登录方式', Code::BAD_REQUEST),
        };

        $di = DI();

        return array(
            'token' => UserTokenIssuer::issue(
                (string) $di->config->get('app.auth.token_secret', ''),
                (int) $di->config->get('app.auth.token_ttl', AuthToken::DEFAULT_TTL),
                $row
            ),
            'user'  => UserPresenter::toApi($row),
        );
    }
}
