<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Auth\ArrayVerificationCodeStore;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\LoginService;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class LoginServiceTest extends TestCase
{
    private InMemoryUserRepository $users;
    private ArrayVerificationCodeStore $codeStore;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->codeStore = new ArrayVerificationCodeStore();
    }

    /** 固定验证码旁路的服务（无需跨请求持久化即可校验）。 */
    private function service(string $fixedCode = '123456'): LoginService
    {
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, $fixedCode);

        return new LoginService($this->users, $codes);
    }

    /**
     * 预置一个可登录用户（默认观众、status=1、密码哈希）。
     *
     * @return array<string, mixed>
     */
    private function seedUser(string $channel, string $account, string $password, int $status = 1): array
    {
        return $this->users->create(array(
            $channel              => $account,
            'password_hash'       => password_hash($password, PASSWORD_DEFAULT),
            'role_codes'          => array(Role::AUDIENCE),
            'effective_role_code' => Role::AUDIENCE,
            'status'              => $status,
            'lang'                => 'zh',
        ));
    }

    // ---- 账密登录 ----

    public function testLoginByPasswordWithMobileReturnsUser(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');

        $row = $this->service()->loginByPassword('13800138000', 'secret123');

        $this->assertSame('13800138000', $row['mobile']);
        $this->assertSame(Role::AUDIENCE, $row['effective_role_code']);
    }

    public function testLoginByPasswordWithEmailReturnsUser(): void
    {
        $this->seedUser('email', 'demo@hicool.com', 'secret123');

        $row = $this->service()->loginByPassword('demo@hicool.com', 'secret123');

        $this->assertSame('demo@hicool.com', $row['email']);
    }

    public function testLoginByPasswordReturnsEffectiveRoleCode(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');

        $row = $this->service()->loginByPassword('13800138000', 'secret123');

        // AC#2：登录成功返回用户对象（含 effective_role_code）
        $this->assertArrayHasKey('effective_role_code', $row);
        $this->assertNotSame('', (string) $row['effective_role_code']);
    }

    public function testWrongPasswordReturnsCredentialsInvalid(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');

        $this->assertThrowsWithCode(Code::CREDENTIALS_INVALID, function (): void {
            $this->service()->loginByPassword('13800138000', 'wrong-pass');
        });
    }

    public function testUnknownAccountReturnsCredentialsInvalidNotLeak(): void
    {
        // 账号不存在与密码错误同码同文案，防账号枚举（不泄露账号是否存在）
        $this->assertThrowsWithCode(Code::CREDENTIALS_INVALID, function (): void {
            $this->service()->loginByPassword('13900139000', 'secret123');
        });
    }

    public function testMalformedAccountReturnsCredentialsInvalid(): void
    {
        $this->assertThrowsWithCode(Code::CREDENTIALS_INVALID, function (): void {
            $this->service()->loginByPassword('not-an-account!!', 'secret123');
        });
    }

    public function testEmptyCredentialsRejected(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->loginByPassword('', '');
        });
    }

    public function testSmsOnlyUserCannotPasswordLogin(): void
    {
        // password_hash 为空（短信 / 第三方用户）→ 视作不匹配 → 凭据错误
        $this->users->create(array(
            'mobile'              => '13800138000',
            'password_hash'       => null,
            'role_codes'          => array(Role::AUDIENCE),
            'effective_role_code' => Role::AUDIENCE,
            'status'              => 1,
        ));

        $this->assertThrowsWithCode(Code::CREDENTIALS_INVALID, function (): void {
            $this->service()->loginByPassword('13800138000', 'whatever');
        });
    }

    public function testDisabledAccountRejectedOnPasswordLogin(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123', 0);

        $this->assertThrowsWithCode(Code::FORBIDDEN, function (): void {
            $this->service()->loginByPassword('13800138000', 'secret123');
        });
    }

    // ---- 短信登录 ----

    public function testLoginBySmsReturnsUser(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');

        $row = $this->service()->loginBySms('13800138000', '123456');

        $this->assertSame('13800138000', $row['mobile']);
        $this->assertSame(Role::AUDIENCE, $row['effective_role_code']);
    }

    public function testLoginBySmsRejectsInvalidMobile(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->loginBySms('not-a-phone', '123456');
        });
    }

    public function testLoginBySmsUnknownMobileReturnsAccountNotFound(): void
    {
        $this->assertThrowsWithCode(Code::ACCOUNT_NOT_FOUND, function (): void {
            $this->service()->loginBySms('13900139000', '123456');
        });
    }

    public function testLoginBySmsDoesNotConsumeCodeWhenAccountMissing(): void
    {
        // 未注册账号在校验验证码之前被拦截，验证码记录不应被消费
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, '');
        $service = new LoginService($this->users, $codes);
        $codes->issue('mobile', '13900139000', 'login');

        $this->assertThrowsWithCode(Code::ACCOUNT_NOT_FOUND, function () use ($service): void {
            $service->loginBySms('13900139000', '000000');
        });

        $this->assertNotNull($this->codeStore->find('mobile', '13900139000', 'login'));
    }

    public function testLoginBySmsWrongCodeRejected(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, '');
        $service = new LoginService($this->users, $codes);
        $record = $codes->issue('mobile', '13800138000', 'login');
        $wrong = $record->code === '000000' ? '111111' : '000000';

        $this->assertThrowsWithCode(Code::CODE_INVALID, function () use ($service, $wrong): void {
            $service->loginBySms('13800138000', $wrong);
        });
    }

    public function testLoginBySmsMissingCodeRejected(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');
        $service = $this->service(''); // 无固定码且未发码 -> 记录缺失

        $this->assertThrowsWithCode(Code::CODE_EXPIRED, function () use ($service): void {
            $service->loginBySms('13800138000', '123456');
        });
    }

    public function testLoginBySmsConsumesCode(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123');
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, '');
        $service = new LoginService($this->users, $codes);
        $record = $codes->issue('mobile', '13800138000', 'login');

        $service->loginBySms('13800138000', $record->code);

        $this->assertNull($this->codeStore->find('mobile', '13800138000', 'login'));
    }

    public function testDisabledAccountRejectedOnSmsLogin(): void
    {
        $this->seedUser('mobile', '13800138000', 'secret123', 0);

        $this->assertThrowsWithCode(Code::FORBIDDEN, function (): void {
            $this->service()->loginBySms('13800138000', '123456');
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
