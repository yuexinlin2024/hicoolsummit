<?php

declare(strict_types=1);

namespace App\Domain\Admin;

/**
 * 后台运营角色 → 权限范围解析器（纯类）
 *
 * 维护「运营角色 → 可见菜单 + 可操作按钮」矩阵，是后台 RBAC 的单一事实来源：
 *  - super_admin：全部菜单 + 全部按钮；
 *  - operator   ：除 system（权限管理）外的全部运营菜单与按钮；
 *  - viewer     ：全部菜单可见，仅每个菜单的 view 操作（只读）；
 *  - 非法 / 空角色：空范围（无任何菜单）。
 *
 * 后续新增菜单 / 按钮只改 {@see AdminMenu} 目录，新增角色或调整可操作范围只改本矩阵；
 * 运行时校验（{@see AdminAccessGuard}）与序列化（{@see AdminPermissionScope}）自动随动。
 */
final class AdminPermissionResolver
{
    /**
     * 解析运营角色的权限范围。
     */
    public function resolve(?string $role): AdminPermissionScope
    {
        if ($role === null || !AdminRole::isValid($role)) {
            return AdminPermissionScope::empty((string) $role);
        }

        return match ($role) {
            AdminRole::SUPER_ADMIN => $this->fullScope($role),
            AdminRole::OPERATOR    => $this->operatorScope($role),
            AdminRole::VIEWER      => $this->viewerScope($role),
            default                => AdminPermissionScope::empty($role),
        };
    }

    /** 全部菜单 + 全部按钮。 */
    private function fullScope(string $role): AdminPermissionScope
    {
        return new AdminPermissionScope(
            $role,
            AdminMenu::menuCodes(),
            AdminMenu::qualifiedActionCodes()
        );
    }

    /** 除权限管理（system）外的全部菜单与按钮。 */
    private function operatorScope(string $role): AdminPermissionScope
    {
        $menus = array();
        $actions = array();
        foreach (AdminMenu::menuCodes() as $menu) {
            if ($menu === AdminMenu::SYSTEM) {
                continue;
            }
            $menus[] = $menu;
            foreach (AdminMenu::actionsOf($menu) as $action) {
                $actions[] = AdminMenu::qualify($menu, $action);
            }
        }

        return new AdminPermissionScope($role, $menus, $actions);
    }

    /** 全部菜单可见，仅 view 操作（只读）。 */
    private function viewerScope(string $role): AdminPermissionScope
    {
        $menus = AdminMenu::menuCodes();
        $actions = array();
        foreach ($menus as $menu) {
            if (AdminMenu::hasAction($menu, AdminMenu::VIEW)) {
                $actions[] = AdminMenu::qualify($menu, AdminMenu::VIEW);
            }
        }

        return new AdminPermissionScope($role, $menus, $actions);
    }
}
