<?php

declare(strict_types=1);

namespace App\Api\Auth;

use App\Common\Auth\AuthToken;
use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\RegistrationService;
use App\Domain\User\UserPresenter;
use App\Domain\User\UserTokenIssuer;

use function PhalApi\DI;

/**
 * 注册接口（手机 / 邮箱）
 *
 * service=App.Auth_Register.register → \App\Api\Auth\Register::register（前端 service：POST /auth/register）
 *
 * 主链路（AC）：
 *  1. 校验手机 / 邮箱 + 验证码 + 密码必填，校验协议确认（业务规则下沉 {@see RegistrationService}）；
 *  2. 注册成功创建 user 记录（默认观众角色）并返回用户对象；
 *  3. 重复手机号 / 邮箱返回明确错误码（{@see \App\Common\Code::ACCOUNT_EXISTS}）。
 *
 * 公开接口（无需登录）。返回 {token, user}（前端 LoginResult 契约）：注册即登录，
 * 已配置令牌密钥时签发自包含令牌，未配置（开发期）则返回空 token，用户对象仍正常返回。
 */
class Register extends BaseApi
{
    /**
     * @return array<string, mixed>
     */
    public function getRules()
    {
        return array(
            'register' => array(
                'channel' => array(
                    'name'    => 'channel',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '注册渠道：mobile | email',
                ),
                'account' => array(
                    'name'    => 'account',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '手机号或邮箱',
                ),
                'code' => array(
                    'name'    => 'code',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '验证码',
                ),
                'password' => array(
                    'name'    => 'password',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '登录密码',
                ),
                'agreed' => array(
                    'name'    => 'agreed',
                    'type'    => 'boolean',
                    'default' => false,
                    'desc'    => '是否勾选注册协议与隐私政策',
                ),
                'captchaToken' => array(
                    'name'    => 'captchaToken',
                    'type'    => 'string',
                    'default' => '',
                    'desc'    => '人机滑动验证票据（发码前置，注册不再二次校验）',
                ),
            ),
        );
    }

    /**
     * 注册。
     *
     * @return array{token: string, user: array<string, mixed>}
     * @throws BizException 协议未确认 / 格式 / 密码（400）、重复账号（ACCOUNT_EXISTS）、验证码错误或过期
     */
    public function register(): array
    {
        $codes = VerificationCodeService::fromConfig(
            DI()->verificationCodeStore,
            (array) DI()->config->get('app.auth.verification', array())
        );
        $service = new RegistrationService(DI()->userRepository, $codes);

        $row = $service->register(
            (string) $this->channel,
            (string) $this->account,
            (string) $this->code,
            (string) $this->password,
            (bool) $this->agreed,
            $this->lang()
        );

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
