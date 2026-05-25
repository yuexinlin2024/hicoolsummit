<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Admin\AdminLoginService;
use App\Domain\Admin\AdminMenu;
use App\Domain\Admin\AdminPermissionResolver;
use App\Domain\Admin\AdminRole;
use App\Domain\Auth\ArrayVerificationCodeStore;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\LoginService;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class AdminLoginServiceTest extends TestCase
{
    private InMemoryUserRepository $users;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
    }

    private function service(): AdminLoginService
    {
        $codes = new VerificationCodeService(new ArrayVerificationCodeStore(), 6, 300, 60, 5, 3600, '123456');

        return new AdminLoginService(new LoginService($this->users, $codes), new AdminPermissionResolver());
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function seed(string $erc, string $password = 'secret123', array $extra = array()): array
    {
        return $this->users->create(array_merge(array(
            'mobile'              => '13800138000',
            'password_hash'       => password_hash($password, PASSWORD_DEFAULT),
            'role_codes'          => array($erc),
            'effective_role_code' => $erc,
            'status'              => 1,
            'lang'                => 'zh',
        ), $extra));
    }

    public function testStaffLoginReturnsSuperAdminSession(): void
    {
        $this->seed(Role::STAFF);

        $session = $this->service()->loginByPassword('13800138000', 'secret123');

        $this->assertSame(AdminRole::SUPER_ADMIN, $session->role);
        $this->assertSame(Role::STAFF, $session->userRow['effective_role_code']);
        $this->assertTrue($session->scope->hasMenu(AdminMenu::SYSTEM));
        $this->assertTrue($session->scope->hasAction('ticket.save'));
    }

    public function testValidNonStaffCredentialsDeniedWith403(): void
    {
        // 凭据正确但非工作人员 / 无运营角色 → 无后台访问权限（403），区别于账密错误的 4005
        $this->seed(Role::AUDIENCE);

        $this->assertThrowsWithCode(Code::FORBIDDEN, function (): void {
            $this->service()->loginByPassword('13800138000', 'secret123');
        });
    }

    public function testWrongPasswordDelegatesToCredentialsInvalid(): void
    {
        $this->seed(Role::STAFF);

        $this->assertThrowsWithCode(Code::CREDENTIALS_INVALID, function (): void {
            $this->service()->loginByPassword('13800138000', 'wrong-pass');
        });
    }

    public function testUnknownAccountReturnsCredentialsInvalid(): void
    {
        $this->assertThrowsWithCode(Code::CREDENTIALS_INVALID, function (): void {
            $this->service()->loginByPassword('13900139000', 'secret123');
        });
    }

    public function testDisabledStaffRejected(): void
    {
        $this->seed(Role::STAFF, 'secret123', array('status' => 0));

        $this->assertThrowsWithCode(Code::FORBIDDEN, function (): void {
            $this->service()->loginByPassword('13800138000', 'secret123');
        });
    }

    public function testExplicitAdminRoleColumnGrantsScopedAccess(): void
    {
        // 预留钩子：非工作人员但被显式指派 operator → 可进后台，按 operator 权限范围
        $this->seed(Role::AUDIENCE, 'secret123', array('admin_role' => AdminRole::OPERATOR));

        $session = $this->service()->loginByPassword('13800138000', 'secret123');

        $this->assertSame(AdminRole::OPERATOR, $session->role);
        $this->assertTrue($session->scope->hasMenu(AdminMenu::CMS));
        $this->assertFalse($session->scope->hasMenu(AdminMenu::SYSTEM));
    }

    // ---- 会话刷新路径（不校验密码） ----

    public function testSessionForRowReturnsScopeForStaff(): void
    {
        $row = array('effective_role_code' => Role::STAFF);

        $session = $this->service()->sessionForRow($row);

        $this->assertSame(AdminRole::SUPER_ADMIN, $session->role);
        $this->assertTrue($session->scope->hasMenu(AdminMenu::SYSTEM));
    }

    public function testSessionForRowDeniesNonStaffWith403(): void
    {
        $this->assertThrowsWithCode(Code::FORBIDDEN, function (): void {
            $this->service()->sessionForRow(array('effective_role_code' => Role::AUDIENCE));
        });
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
