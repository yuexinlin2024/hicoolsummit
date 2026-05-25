<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Identity;
use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Admin\AdminAccessGuard;
use App\Domain\Admin\AdminMenu;
use App\Domain\Admin\AdminPermissionResolver;
use App\Domain\Admin\AdminRole;
use PHPUnit\Framework\TestCase;

final class AdminAccessGuardTest extends TestCase
{
    private function staff(int $userId = 5): Identity
    {
        return new Identity($userId, Role::STAFF, array(Role::STAFF));
    }

    private function audience(int $userId = 7): Identity
    {
        return new Identity($userId, Role::AUDIENCE, array(Role::AUDIENCE));
    }

    // ---- 未登录 → 401 ----

    public function testNullIdentityDeniesWith401(): void
    {
        $guard = AdminAccessGuard::forIdentity(null);

        $this->assertFalse($guard->isAuthenticated());
        $this->assertFalse($guard->isAdmin());
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $guard->requireMenu(AdminMenu::CMS));
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $guard->requireAction(AdminMenu::CMS, AdminMenu::SAVE));
    }

    public function testGuestIdentityDeniesWith401(): void
    {
        // userId<=0 视为游客（未登录）
        $guard = AdminAccessGuard::forIdentity(new Identity(0, Role::STAFF));

        $this->assertFalse($guard->isAuthenticated());
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $guard->requireMenu(AdminMenu::CMS));
    }

    // ---- 已登录但无后台权限 → 403 ----

    public function testLoggedInNonStaffDeniesWith403(): void
    {
        $guard = AdminAccessGuard::forIdentity($this->audience());

        $this->assertTrue($guard->isAuthenticated());
        $this->assertFalse($guard->isAdmin());
        $this->assertFalse($guard->hasMenu(AdminMenu::CMS));
        $this->assertThrowsWithCode(Code::FORBIDDEN, fn () => $guard->requireMenu(AdminMenu::CMS));
        $this->assertThrowsWithCode(Code::FORBIDDEN, fn () => $guard->requireAction(AdminMenu::CMS, AdminMenu::SAVE));
    }

    // ---- 工作人员 → 默认 super_admin（全量） ----

    public function testStaffDefaultsToSuperAdminFullAccess(): void
    {
        $guard = AdminAccessGuard::forIdentity($this->staff());

        $this->assertTrue($guard->isAdmin());
        $this->assertSame(AdminRole::SUPER_ADMIN, $guard->scope()->role());
        $this->assertTrue($guard->hasMenu(AdminMenu::SYSTEM));
        $this->assertTrue($guard->canAction('ticket.save'));

        // 全量角色不抛
        $guard->requireMenu(AdminMenu::SYSTEM);
        $guard->requireAction(AdminMenu::TICKET, AdminMenu::SAVE);
        $this->assertTrue(true);
    }

    // ---- 显式运营角色（预留钩子）按菜单 / 按钮精确控制 ----

    public function testExplicitViewerRoleControlsButtonLevel(): void
    {
        // 工作人员身份 + 显式 viewer 角色：菜单可见但写按钮越权 403
        $guard = AdminAccessGuard::forIdentity($this->staff(), AdminRole::VIEWER);

        $this->assertTrue($guard->isAdmin());
        $this->assertSame(AdminRole::VIEWER, $guard->scope()->role());

        // 菜单级可见、view 按钮可用
        $guard->requireMenu(AdminMenu::TICKET);
        $guard->requireAction(AdminMenu::TICKET, AdminMenu::VIEW);

        // 写按钮越权 → 403
        $this->assertThrowsWithCode(Code::FORBIDDEN, fn () => $guard->requireAction(AdminMenu::TICKET, AdminMenu::SAVE));
        $this->assertTrue(true);
    }

    public function testExplicitOperatorRoleCannotAccessSystemMenu(): void
    {
        $guard = AdminAccessGuard::forIdentity($this->staff(), AdminRole::OPERATOR);

        $this->assertTrue($guard->hasMenu(AdminMenu::CMS));
        $this->assertFalse($guard->hasMenu(AdminMenu::SYSTEM));
        $this->assertThrowsWithCode(Code::FORBIDDEN, fn () => $guard->requireMenu(AdminMenu::SYSTEM));
    }

    public function testInvalidExplicitRoleFallsBackToBusinessRole(): void
    {
        // 非法显式角色被忽略 → 按业务角色（工作人员 → super_admin）
        $guard = AdminAccessGuard::forIdentity($this->staff(), 'bogus');

        $this->assertSame(AdminRole::SUPER_ADMIN, $guard->scope()->role());
        $this->assertTrue($guard->hasMenu(AdminMenu::SYSTEM));
    }

    // ---- forScope 直接构造 ----

    public function testForScopeReusesResolvedScope(): void
    {
        $scope = (new AdminPermissionResolver())->resolve(AdminRole::OPERATOR);
        $guard = AdminAccessGuard::forScope($scope);

        $this->assertTrue($guard->isAdmin());
        $this->assertTrue($guard->hasMenu(AdminMenu::CMS));
        $this->assertThrowsWithCode(Code::FORBIDDEN, fn () => $guard->requireMenu(AdminMenu::SYSTEM));
    }

    /** 断言闭包抛出携带指定错误码的 BizException。 */
    private function assertThrowsWithCode(int $expectedCode, callable $fn): void
    {
        try {
            $fn();
        } catch (BizException $e) {
            $this->assertSame($expectedCode, $e->getCode());

            return;
        }

        $this->fail("期望抛出 BizException(code={$expectedCode})，但未抛出");
    }
}
