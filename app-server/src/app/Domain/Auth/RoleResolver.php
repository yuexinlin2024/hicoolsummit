<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use App\Common\Auth\Role;

/**
 * 角色解析器（业务规则）
 *
 * 把多来源信号（{@see RoleSources}）按固定优先级 工作人员>展商>嘉宾>观众
 * 归一为【唯一】effective_role_code（PRD §5.2/§5.4）。
 *
 * 约定：所有已注册账号至少为「观众」，因此无任何升级来源（或来源低于地板角色）时，
 * 回退到 $floor（默认观众）。effective_role_code 单一不叠加；高阶继承低阶基础权限由
 * 权限校验层（{@see \App\Common\Auth\PermissionGuard}）以等级比较实现。
 */
final class RoleResolver
{
    /**
     * 产出唯一 effective_role_code。
     *
     * @param string $floor 地板角色（已登录账号的最低角色，默认观众）
     */
    public function resolve(RoleSources $sources, string $floor = Role::AUDIENCE): string
    {
        $highest = Role::highest($sources->candidateRoleCodes());

        if ($highest === null) {
            return $floor;
        }

        // 候选最高仍可能低于地板（如票种映射为观众）→ 取较高者，保证不低于地板。
        return Role::atLeast($highest, $floor) ? $highest : $floor;
    }

    /**
     * 产出用户持有的全部角色码（去重，按优先级升序），便于写入令牌 rcs 字段。
     *
     * 含地板角色，且与 {@see resolve()} 的最高项一致（高阶继承低阶语义）。
     *
     * @param string $floor 地板角色（默认观众）
     * @return string[]
     */
    public function resolveRoleCodes(RoleSources $sources, string $floor = Role::AUDIENCE): array
    {
        $candidates = $sources->candidateRoleCodes();
        if (Role::isBusinessRole($floor)) {
            $candidates[] = $floor;
        }

        $ordered = array();
        foreach (Role::all() as $role) {
            // Role::all() 已按等级升序
            if (in_array($role, $candidates, true)) {
                $ordered[] = $role;
            }
        }

        return $ordered;
    }
}
