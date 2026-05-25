<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Common\BaseApi;
use App\Domain\Admin\AdminAccessGuard;

/**
 * 后台运营接口基类（admin RBAC 接入点）
 *
 * 所有【受限的】后台运营接口（US-105~111 各写域、US-097 通知推送等）应继承本类，以统一：
 *  - 登录闸：loginRequired()=true（未登录由 {@see BaseApi::userCheck()} 抛 401）；
 *  - 后台 RBAC：{@see self::adminGuard()} 由当前身份构造 {@see AdminAccessGuard}，
 *    在动作内按【菜单级 / 按钮级】校验（越权 401/403），如：
 *      $this->adminGuard()->requireMenu(AdminMenu::TICKET);
 *      $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::SAVE);
 *
 * ⚠️ 后台访问权限当前按业务角色派生（工作人员 → super_admin，见 {@see \App\Domain\Admin\AdminRole}）；
 *    待「后台账号 / 角色管理」story 落地后，可在此读取按账号指派的运营角色并传入 forIdentity 的 explicitRole，
 *    RBAC 机制无需改动。登录接口本身（{@see Login}）不受限，故不继承本类。
 */
abstract class BaseAdminApi extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 构造后台 RBAC 校验器（由当前请求身份）。
     */
    protected function adminGuard(): AdminAccessGuard
    {
        return AdminAccessGuard::forIdentity($this->identity);
    }
}
