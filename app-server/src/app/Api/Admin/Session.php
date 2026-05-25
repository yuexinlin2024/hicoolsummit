<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Common\Exception\BizException;
use App\Domain\Admin\AdminLoginService;
use App\Domain\Admin\AdminPermissionResolver;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\AccountService;
use App\Domain\User\LoginService;
use App\Domain\User\UserPresenter;

use function PhalApi\DI;

/**
 * 后台当前会话接口（路由守卫 / 刷新用）
 *
 * service=App.Admin_Session.index → \App\Api\Admin\Session::index（前端 service：GET /admin/session）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）：
 *  - 未登录 → 401（BaseApi::userCheck()）；
 *  - 已登录但无后台访问权限（非工作人员 / 无运营角色）→ 403（{@see AdminLoginService::sessionForRow}）。
 *
 * 这是 US-082 AC#2「按角色 / 权限范围控制可访问资源，越权返回明确错误码」在接口层的落地示例，
 * 同时为前端（US-083）页面刷新后重新拉取权限范围、重建菜单 / 路由守卫提供端点。
 * 返回 {admin, permissions}（同登录出参的后两段，不含 token——会话已凭 token 建立）。
 */
class Session extends BaseAdminApi
{
    /**
     * 当前后台会话（账号 + 权限范围）。
     *
     * @return array{admin: array<string, mixed>, permissions: array<string, mixed>}
     * @throws BizException 未登录（401）、账号不存在（401）、无后台访问权限（403）
     */
    public function index(): array
    {
        $row = (new AccountService(DI()->userRepository))->current($this->currentUserId());

        $session = $this->adminService()->sessionForRow($row);

        return array(
            'admin'       => UserPresenter::toApi($session->userRow),
            'permissions' => $session->scope->toApi($this->lang()),
        );
    }

    private function adminService(): AdminLoginService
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
