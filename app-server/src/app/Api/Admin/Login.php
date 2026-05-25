<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Common\Auth\AuthToken;
use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Admin\AdminLoginService;
use App\Domain\Admin\AdminPermissionResolver;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\LoginService;
use App\Domain\User\UserPresenter;
use App\Domain\User\UserTokenIssuer;

use function PhalApi\DI;

/**
 * 后台登录接口（账密）
 *
 * service=App.Admin_Login.login → \App\Api\Admin\Login::login（前端 service：POST /admin/login）
 *
 * 主链路（US-082 AC#1）：账密登录成功返回 {token, admin, permissions}：
 *  - token      ：自包含令牌（复用 {@see UserTokenIssuer}，与 C 端同一账号体系；密钥未配置时为空串）；
 *  - admin      ：登录运营账号（经 {@see UserPresenter} 序列化，手机/邮箱脱敏）；
 *  - permissions：权限范围（菜单级 + 按钮级菜单树，经 {@see \App\Domain\Admin\AdminPermissionScope::toApi}），驱动前端菜单 / 按钮 / 路由守卫。
 *
 * 业务规则下沉纯类 {@see AdminLoginService}（复用 C 端 {@see LoginService} 账密校验 + 防枚举 + 禁用闸，
 * 再加后台访问闸：非工作人员 / 无运营角色 → 403「无后台访问权限」）。公开接口（登录前无身份）。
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
                'account' => array(
                    'name'    => 'account',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '后台账号：手机号或邮箱',
                ),
                'password' => array(
                    'name'    => 'password',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '登录密码',
                ),
            ),
        );
    }

    /**
     * 后台账密登录。
     *
     * @return array{token: string, admin: array<string, mixed>, permissions: array<string, mixed>}
     * @throws BizException 入参为空（400）、账号或密码错误（4005）、账号禁用（403）、无后台访问权限（403）
     */
    public function login(): array
    {
        $session = $this->service()->loginByPassword((string) $this->account, (string) $this->password);

        $di = DI();

        return array(
            'token' => UserTokenIssuer::issue(
                (string) $di->config->get('app.auth.token_secret', ''),
                (int) $di->config->get('app.auth.token_ttl', AuthToken::DEFAULT_TTL),
                $session->userRow
            ),
            'admin'       => UserPresenter::toApi($session->userRow),
            'permissions' => $session->scope->toApi($this->lang()),
        );
    }

    private function service(): AdminLoginService
    {
        return new AdminLoginService(
            new LoginService(
                DI()->userRepository,
                VerificationCodeService::fromConfig(
                    DI()->verificationCodeStore,
                    (array) DI()->config->get('app.auth.verification', array())
                )
            ),
            new AdminPermissionResolver()
        );
    }
}
