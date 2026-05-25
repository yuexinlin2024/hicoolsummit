<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Domain\Admin\AdminRole;
use PHPUnit\Framework\TestCase;

final class AdminRoleTest extends TestCase
{
    public function testAllRolesAreValid(): void
    {
        $this->assertSame(
            array(AdminRole::SUPER_ADMIN, AdminRole::OPERATOR, AdminRole::VIEWER),
            AdminRole::all()
        );
        foreach (AdminRole::all() as $role) {
            $this->assertTrue(AdminRole::isValid($role));
            $this->assertNotSame('', AdminRole::label($role)['zh']);
            $this->assertNotSame('', AdminRole::label($role)['en']);
        }
    }

    public function testInvalidRoleRejected(): void
    {
        $this->assertFalse(AdminRole::isValid('root'));
        $this->assertFalse(AdminRole::isValid(''));
        $this->assertSame(array('zh' => '', 'en' => ''), AdminRole::label('root'));
    }

    public function testStaffBusinessRoleMapsToSuperAdmin(): void
    {
        $this->assertSame(AdminRole::SUPER_ADMIN, AdminRole::forBusinessRole(Role::STAFF));
    }

    public function testNonStaffBusinessRolesHaveNoAdminRole(): void
    {
        foreach (array(Role::AUDIENCE, Role::GUEST, Role::EXHIBITOR, Role::VISITOR, '', 'whatever') as $erc) {
            $this->assertNull(AdminRole::forBusinessRole($erc), "业务角色 {$erc} 不应有后台访问权限");
        }
    }

    public function testResolveForRowPrefersExplicitAdminRole(): void
    {
        // 预留钩子：显式 admin_role 列优先（即便业务角色非工作人员）
        $row = array('effective_role_code' => Role::AUDIENCE, 'admin_role' => AdminRole::OPERATOR);
        $this->assertSame(AdminRole::OPERATOR, AdminRole::resolveForRow($row));
    }

    public function testResolveForRowIgnoresInvalidExplicitRoleAndFallsBack(): void
    {
        // 非法 admin_role → 回退按业务角色派生
        $row = array('effective_role_code' => Role::STAFF, 'admin_role' => 'bogus');
        $this->assertSame(AdminRole::SUPER_ADMIN, AdminRole::resolveForRow($row));
    }

    public function testResolveForRowReturnsNullForNonStaffWithoutExplicit(): void
    {
        $this->assertNull(AdminRole::resolveForRow(array('effective_role_code' => Role::AUDIENCE)));
        $this->assertNull(AdminRole::resolveForRow(array()));
    }
}
