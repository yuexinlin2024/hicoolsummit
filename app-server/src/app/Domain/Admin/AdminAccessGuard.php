<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Common\Auth\Identity;
use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 后台 RBAC 运行时校验器（供 admin 各接口调用）
 *
 * 绑定当前请求解析出的【运营角色 + 权限范围】，提供：
 *  - 布尔查询：hasMenu() / canAction() / scope()；
 *  - 断言式守卫：requireMenu() / requireAction()，越权时抛 {@see BizException} 携带【明确错误码】——
 *    未登录 401、已登录但无后台 / 无该菜单·按钮权限 403。
 *
 * 由 {@see self::forIdentity} 从当前请求身份构造（无 DB）：
 *  - 身份为 null / 游客（userId<=0）→ 未认证 → 空范围 → 越权 401；
 *  - 已登录但非工作人员（无后台访问权限）→ 已认证但空范围 → 越权 403；
 *  - 工作人员 → 默认 super_admin（{@see AdminRole::forBusinessRole}）→ 全量范围。
 *
 * ⚠️ 与 C 端 {@see \App\Common\Auth\PermissionGuard} 分工：那是参会者业务权限（角色等级 + 展商绑定），
 *    本类是【后台运营菜单 / 按钮】权限；admin 接口用本类，C 端受限接口仍用 PermissionGuard。
 */
final class AdminAccessGuard
{
    private function __construct(
        private readonly bool $authenticated,
        private readonly AdminPermissionScope $scope
    ) {
    }

    /**
     * 由当前请求身份构造。
     *
     * @param Identity|null $identity         当前请求身份（鉴权后注入；未登录为 null）
     * @param string|null   $explicitRole     显式运营角色（预留：待「后台账号 / 角色管理」落地后由调用方按账号传入；
     *                                         默认 null → 按业务角色派生，工作人员 → super_admin）
     */
    public static function forIdentity(?Identity $identity, ?string $explicitRole = null): self
    {
        $authenticated = $identity !== null && !$identity->isGuest();
        if (!$authenticated) {
            return new self(false, AdminPermissionScope::empty());
        }

        $role = ($explicitRole !== null && AdminRole::isValid($explicitRole))
            ? $explicitRole
            : AdminRole::forBusinessRole($identity->effectiveRoleCode);

        $scope = (new AdminPermissionResolver())->resolve($role);

        return new self(true, $scope);
    }

    /** 由已解析的权限范围构造（如登录服务已算得 scope 时复用，避免重复解析）。 */
    public static function forScope(AdminPermissionScope $scope, bool $authenticated = true): self
    {
        return new self($authenticated, $scope);
    }

    /** 当前权限范围。 */
    public function scope(): AdminPermissionScope
    {
        return $this->scope;
    }

    /** 是否已登录（持有有效身份）。 */
    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    /** 是否具备后台访问权限（已登录且范围非空）。 */
    public function isAdmin(): bool
    {
        return $this->authenticated && !$this->scope->isEmpty();
    }

    /** 是否可见某菜单。 */
    public function hasMenu(string $menu): bool
    {
        return $this->scope->hasMenu($menu);
    }

    /**
     * 是否具备某操作（按钮级）。支持 canAction('ticket.save') 或 canAction('ticket','save')。
     */
    public function canAction(string $menuOrQualified, ?string $action = null): bool
    {
        return $this->scope->hasAction($menuOrQualified, $action);
    }

    /**
     * 要求可见某菜单；不满足抛明确错误码（未登录 401 / 越权 403）。
     *
     * @throws BizException
     */
    public function requireMenu(string $menu): void
    {
        if ($this->scope->hasMenu($menu)) {
            return;
        }

        $this->deny();
    }

    /**
     * 要求具备某操作（按钮级）；不满足抛明确错误码。
     *
     * @throws BizException
     */
    public function requireAction(string $menuOrQualified, ?string $action = null): void
    {
        if ($this->scope->hasAction($menuOrQualified, $action)) {
            return;
        }

        $this->deny();
    }

    /**
     * 统一拒绝：未登录 → 401；已登录但越权（无后台 / 无该菜单·按钮）→ 403。
     *
     * @throws BizException
     */
    private function deny(): void
    {
        if (!$this->authenticated) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        throw new BizException('无权限访问', Code::FORBIDDEN);
    }
}
