<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    public function testAllBusinessRolesAscendingByRank(): void
    {
        $this->assertSame(
            array(Role::AUDIENCE, Role::GUEST, Role::EXHIBITOR, Role::STAFF),
            Role::all()
        );
    }

    public function testRankOrderingMatchesPriority(): void
    {
        // 工作人员 > 展商 > 嘉宾 > 观众 > 访客
        $this->assertGreaterThan(Role::rank(Role::EXHIBITOR), Role::rank(Role::STAFF));
        $this->assertGreaterThan(Role::rank(Role::GUEST), Role::rank(Role::EXHIBITOR));
        $this->assertGreaterThan(Role::rank(Role::AUDIENCE), Role::rank(Role::GUEST));
        $this->assertGreaterThan(Role::rank(Role::VISITOR), Role::rank(Role::AUDIENCE));
        $this->assertSame(0, Role::rank(Role::VISITOR));
    }

    public function testRankUnknownCodeIsZero(): void
    {
        $this->assertSame(0, Role::rank('not-a-role'));
        $this->assertSame(0, Role::rank(''));
    }

    /**
     * @dataProvider businessRoleProvider
     */
    public function testIsBusinessRoleTrueForRealRoles(string $code): void
    {
        $this->assertTrue(Role::isBusinessRole($code));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function businessRoleProvider(): array
    {
        return array(
            'audience'  => array(Role::AUDIENCE),
            'guest'     => array(Role::GUEST),
            'exhibitor' => array(Role::EXHIBITOR),
            'staff'     => array(Role::STAFF),
        );
    }

    public function testVisitorIsNotBusinessRole(): void
    {
        $this->assertFalse(Role::isBusinessRole(Role::VISITOR));
        $this->assertFalse(Role::isBusinessRole('unknown'));
    }

    public function testAtLeastInheritsLowerRanks(): void
    {
        // 工作人员继承所有低阶基础权限
        $this->assertTrue(Role::atLeast(Role::STAFF, Role::AUDIENCE));
        $this->assertTrue(Role::atLeast(Role::STAFF, Role::EXHIBITOR));
        $this->assertTrue(Role::atLeast(Role::EXHIBITOR, Role::GUEST));
        // 同级满足
        $this->assertTrue(Role::atLeast(Role::GUEST, Role::GUEST));
        // 低阶不满足高阶要求
        $this->assertFalse(Role::atLeast(Role::AUDIENCE, Role::GUEST));
        $this->assertFalse(Role::atLeast(Role::GUEST, Role::EXHIBITOR));
    }

    public function testAtLeastVisitorNeverMeetsBusinessRequirement(): void
    {
        $this->assertFalse(Role::atLeast(Role::VISITOR, Role::AUDIENCE));
        $this->assertFalse(Role::atLeast(Role::VISITOR, Role::STAFF));
    }

    public function testHighestPicksTopPriority(): void
    {
        $this->assertSame(Role::STAFF, Role::highest(array(Role::AUDIENCE, Role::STAFF, Role::GUEST)));
        $this->assertSame(Role::EXHIBITOR, Role::highest(array(Role::EXHIBITOR, Role::AUDIENCE)));
        $this->assertSame(Role::AUDIENCE, Role::highest(array(Role::AUDIENCE)));
    }

    public function testHighestIgnoresInvalidAndVisitorCodes(): void
    {
        $this->assertSame(Role::GUEST, Role::highest(array('bogus', Role::VISITOR, Role::GUEST, 123, null)));
    }

    public function testHighestReturnsNullWhenNoBusinessRole(): void
    {
        $this->assertNull(Role::highest(array()));
        $this->assertNull(Role::highest(array(Role::VISITOR, 'nope', '')));
    }
}
