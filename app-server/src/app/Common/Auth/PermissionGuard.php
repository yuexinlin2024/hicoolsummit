<?php

declare(strict_types=1);

namespace App\Common\Auth;

use App\Common\Code;
use App\Common\Exception\BizException;
use InvalidArgumentException;

/**
 * 权限校验器（运行时·供各接口调用）
 *
 * 绑定当前请求的「生效角色码 + 是否绑定展商主体」，提供：
 *  - 布尔查询：hasRole() / can() / canManageExhibitor()
 *  - 断言式守卫：requireRole() / requirePermission() / requireExhibitorManage()，
 *    越权时抛出 {@see BizException} 携带【明确错误码】——未登录 401、已登录但越权 403。
 *
 * ⚠️ 用 {@see PermissionGuard::forIdentity()} 由 {@see Identity} 构造时，
 *    访客（未登录 / userId<=0）会被映射为 {@see Role::VISITOR}（等级最低），
 *    从而区别于业务角色 guest（嘉宾），杜绝「游客被当成嘉宾」的越权。
 */
final class PermissionGuard
{
    /** 生效角色码（合法业务角色，或访客哨兵 Role::VISITOR） */
    private string $roleCode;

    /** 当前用户是否已绑定展商主体（由具体业务从 Model 层查得后传入） */
    private bool $exhibitorBound;

    /** 是否为已登录的业务角色（访客 / 非法角色码为 false） */
    private bool $authenticated;

    public function __construct(string $effectiveRoleCode, bool $exhibitorBound = false)
    {
        $this->authenticated = Role::isBusinessRole($effectiveRoleCode);
        $this->roleCode = $this->authenticated ? $effectiveRoleCode : Role::VISITOR;
        $this->exhibitorBound = $exhibitorBound;
    }

    /**
     * 由当前请求身份构造；身份为 null 或游客（userId<=0）一律视为访客（无业务权限）。
     */
    public static function forIdentity(?Identity $identity, bool $exhibitorBound = false): self
    {
        if ($identity === null || $identity->isGuest()) {
            return new self(Role::VISITOR, $exhibitorBound);
        }

        return new self($identity->effectiveRoleCode, $exhibitorBound);
    }

    /** 生效角色码（访客为 Role::VISITOR）。 */
    public function effectiveRoleCode(): string
    {
        return $this->roleCode;
    }

    /** 是否已登录（持有合法业务角色）。 */
    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    /** 是否已绑定展商主体。 */
    public function isExhibitorBound(): bool
    {
        return $this->exhibitorBound;
    }

    /** 是否至少具备 $minRoleCode 等级（高阶继承低阶基础权限）。 */
    public function hasRole(string $minRoleCode): bool
    {
        return Role::atLeast($this->roleCode, $minRoleCode);
    }

    /** 是否可管理展商：展商角色（或更高）且已绑定展商主体。 */
    public function canManageExhibitor(): bool
    {
        return $this->exhibitorBound && $this->hasRole(Role::EXHIBITOR);
    }

    /**
     * 是否具备某功能权限（含展商绑定校验）。
     *
     * @throws InvalidArgumentException 未注册的权限码
     */
    public function can(string $permission): bool
    {
        if (!$this->hasRole(Permission::requiredRole($permission))) {
            return false;
        }

        if (Permission::needsExhibitorBinding($permission) && !$this->exhibitorBound) {
            return false;
        }

        return true;
    }

    /**
     * 要求至少具备 $minRoleCode；不满足抛出明确错误码（未登录 401 / 越权 403）。
     *
     * @throws BizException
     */
    public function requireRole(string $minRoleCode): void
    {
        if ($this->hasRole($minRoleCode)) {
            return;
        }

        $this->deny();
    }

    /**
     * 要求具备某功能权限；不满足抛出明确错误码。
     *
     * 区分三种拒绝：未登录 401；角色不足 403；角色满足但未绑定展商主体 403（提示绑定）。
     *
     * @throws BizException
     * @throws InvalidArgumentException 未注册的权限码
     */
    public function requirePermission(string $permission): void
    {
        if ($this->can($permission)) {
            return;
        }

        if (!$this->hasRole(Permission::requiredRole($permission))) {
            $this->deny();
        }

        // 角色满足但缺展商主体绑定
        throw new BizException('请先绑定展商主体', Code::FORBIDDEN);
    }

    /**
     * 要求可管理展商；不满足抛出明确错误码。
     *
     * @throws BizException
     */
    public function requireExhibitorManage(): void
    {
        if ($this->canManageExhibitor()) {
            return;
        }

        if (!$this->hasRole(Role::EXHIBITOR)) {
            $this->deny();
        }

        // 展商角色但未绑定主体
        throw new BizException('请先绑定展商主体', Code::FORBIDDEN);
    }

    /**
     * 统一拒绝：未登录 → 401；已登录但越权 → 403。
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
