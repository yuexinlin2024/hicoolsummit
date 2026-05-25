<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Identity;
use App\Common\Auth\Permission;
use App\Common\Auth\PermissionGuard;
use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PermissionGuardTest extends TestCase
{
    // ---- 构造 / 角色识别 ----

    public function testBusinessRoleAuthenticated(): void
    {
        $guard = new PermissionGuard(Role::STAFF);
        $this->assertTrue($guard->isAuthenticated());
        $this->assertSame(Role::STAFF, $guard->effectiveRoleCode());
    }

    public function testUnknownRoleCollapsesToVisitor(): void
    {
        $guard = new PermissionGuard('bogus');
        $this->assertFalse($guard->isAuthenticated());
        $this->assertSame(Role::VISITOR, $guard->effectiveRoleCode());
    }

    // ---- hasRole 等级继承 ----

    public function testHasRoleInherits(): void
    {
        $staff = new PermissionGuard(Role::STAFF);
        $this->assertTrue($staff->hasRole(Role::AUDIENCE));
        $this->assertTrue($staff->hasRole(Role::EXHIBITOR));
        $this->assertTrue($staff->hasRole(Role::STAFF));

        $audience = new PermissionGuard(Role::AUDIENCE);
        $this->assertTrue($audience->hasRole(Role::AUDIENCE));
        $this->assertFalse($audience->hasRole(Role::GUEST));
    }

    public function testVisitorHasNoBusinessRole(): void
    {
        $guard = new PermissionGuard(Role::VISITOR);
        $this->assertFalse($guard->hasRole(Role::AUDIENCE));
        $this->assertFalse($guard->hasRole(Role::STAFF));
    }

    // ---- forIdentity：游客 vs 登录嘉宾（命名坑） ----

    public function testForIdentityNullIsVisitor(): void
    {
        $guard = PermissionGuard::forIdentity(null);
        $this->assertFalse($guard->isAuthenticated());
        $this->assertFalse($guard->hasRole(Role::AUDIENCE));
    }

    public function testForIdentityGuestUserIdIsVisitor(): void
    {
        // userId<=0 即游客（即使 erc 字符串恰为某业务角色）
        $guard = PermissionGuard::forIdentity(new Identity(0, Role::STAFF));
        $this->assertFalse($guard->isAuthenticated());
        $this->assertSame(Role::VISITOR, $guard->effectiveRoleCode());
    }

    public function testForIdentityLoggedInGuestIsSpeakerNotVisitor(): void
    {
        // erc='guest'（嘉宾）且 userId>0 → 业务角色嘉宾，不是访客
        $guard = PermissionGuard::forIdentity(new Identity(7, Role::GUEST));
        $this->assertTrue($guard->isAuthenticated());
        $this->assertSame(Role::GUEST, $guard->effectiveRoleCode());
        $this->assertTrue($guard->hasRole(Role::GUEST));
        $this->assertTrue($guard->hasRole(Role::AUDIENCE));
    }

    // ---- can()：权限注册表 + 展商绑定 ----

    public function testCanPermissionByRole(): void
    {
        $audience = new PermissionGuard(Role::AUDIENCE);
        $this->assertTrue($audience->can(Permission::ACTIVITY_SIGNUP));
        $this->assertTrue($audience->can(Permission::INTENTION_SUBMIT));
        $this->assertFalse($audience->can(Permission::CARD_PUBLISH));
        $this->assertFalse($audience->can(Permission::STAFF_CHECKIN));

        $guest = new PermissionGuard(Role::GUEST);
        $this->assertTrue($guest->can(Permission::CARD_PUBLISH));
        $this->assertTrue($guest->can(Permission::CARD_EXCHANGE_HANDLE));
        $this->assertFalse($guest->can(Permission::STAFF_GIFT_VERIFY));

        $staff = new PermissionGuard(Role::STAFF);
        $this->assertTrue($staff->can(Permission::STAFF_CHECKIN));
        $this->assertTrue($staff->can(Permission::STAFF_GIFT_VERIFY));
        $this->assertTrue($staff->can(Permission::ACTIVITY_SIGNUP)); // 继承低阶
    }

    public function testExhibitorManagePermissionNeedsBinding(): void
    {
        $unbound = new PermissionGuard(Role::EXHIBITOR, false);
        $this->assertFalse($unbound->can(Permission::EXHIBITOR_MANAGE));
        $this->assertFalse($unbound->canManageExhibitor());

        $bound = new PermissionGuard(Role::EXHIBITOR, true);
        $this->assertTrue($bound->can(Permission::EXHIBITOR_MANAGE));
        $this->assertTrue($bound->canManageExhibitor());
        $this->assertTrue($bound->isExhibitorBound());
    }

    public function testCanThrowsOnUnknownPermission(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PermissionGuard(Role::STAFF))->can('not.registered');
    }

    // ---- requireRole：越权错误码 ----

    public function testRequireRolePassesWhenSufficient(): void
    {
        $this->expectNotToPerformAssertions();
        (new PermissionGuard(Role::STAFF))->requireRole(Role::AUDIENCE);
    }

    public function testRequireRoleVisitorThrows401(): void
    {
        $this->assertThrowsWithCode(
            Code::UNAUTHORIZED,
            fn () => (new PermissionGuard(Role::VISITOR))->requireRole(Role::AUDIENCE)
        );
    }

    public function testRequireRoleInsufficientAuthenticatedThrows403(): void
    {
        $this->assertThrowsWithCode(
            Code::FORBIDDEN,
            fn () => (new PermissionGuard(Role::AUDIENCE))->requireRole(Role::STAFF)
        );
    }

    // ---- requirePermission ----

    public function testRequirePermissionPasses(): void
    {
        $this->expectNotToPerformAssertions();
        (new PermissionGuard(Role::STAFF))->requirePermission(Permission::STAFF_CHECKIN);
    }

    public function testRequirePermissionVisitorThrows401(): void
    {
        $this->assertThrowsWithCode(
            Code::UNAUTHORIZED,
            fn () => (new PermissionGuard(Role::VISITOR))->requirePermission(Permission::ACTIVITY_SIGNUP)
        );
    }

    public function testRequirePermissionInsufficientRoleThrows403(): void
    {
        $this->assertThrowsWithCode(
            Code::FORBIDDEN,
            fn () => (new PermissionGuard(Role::AUDIENCE))->requirePermission(Permission::STAFF_CHECKIN)
        );
    }

    public function testRequirePermissionExhibitorRoleButUnboundThrows403(): void
    {
        $e = $this->assertThrowsWithCode(
            Code::FORBIDDEN,
            fn () => (new PermissionGuard(Role::EXHIBITOR, false))->requirePermission(Permission::EXHIBITOR_MANAGE)
        );
        $this->assertSame('请先绑定展商主体', $e->getMessage());
    }

    // ---- requireExhibitorManage ----

    public function testRequireExhibitorManagePassesWhenBound(): void
    {
        $this->expectNotToPerformAssertions();
        (new PermissionGuard(Role::EXHIBITOR, true))->requireExhibitorManage();
    }

    public function testRequireExhibitorManageVisitorThrows401(): void
    {
        $this->assertThrowsWithCode(
            Code::UNAUTHORIZED,
            fn () => (new PermissionGuard(Role::VISITOR))->requireExhibitorManage()
        );
    }

    public function testRequireExhibitorManageNonExhibitorThrows403(): void
    {
        $this->assertThrowsWithCode(
            Code::FORBIDDEN,
            fn () => (new PermissionGuard(Role::AUDIENCE))->requireExhibitorManage()
        );
    }

    public function testRequireExhibitorManageExhibitorUnboundThrowsBindingMessage(): void
    {
        $e = $this->assertThrowsWithCode(
            Code::FORBIDDEN,
            fn () => (new PermissionGuard(Role::EXHIBITOR, false))->requireExhibitorManage()
        );
        $this->assertSame('请先绑定展商主体', $e->getMessage());
    }

    /**
     * 断言闭包抛出携带指定错误码的 BizException，并返回该异常以便进一步断言。
     */
    private function assertThrowsWithCode(int $expectedCode, callable $fn): BizException
    {
        try {
            $fn();
        } catch (BizException $e) {
            $this->assertSame($expectedCode, $e->getCode());

            return $e;
        }

        $this->fail("期望抛出 BizException(code={$expectedCode})，但未抛出");
    }
}
