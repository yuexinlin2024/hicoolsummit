<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Auth\ArrayVerificationCodeStore;
use App\Domain\Auth\VerificationCodeService;
use App\Domain\User\RegistrationService;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class RegistrationServiceTest extends TestCase
{
    private InMemoryUserRepository $users;
    private ArrayVerificationCodeStore $codeStore;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->codeStore = new ArrayVerificationCodeStore();
    }

    /** 固定验证码旁路的服务（无需跨请求持久化即可校验）。 */
    private function service(string $fixedCode = '123456'): RegistrationService
    {
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, $fixedCode);

        return new RegistrationService($this->users, $codes);
    }

    // ---- happy path ----

    public function testRegisterMobileCreatesAudienceUser(): void
    {
        $row = $this->service()->register('mobile', '13800138000', '123456', 'secret123', true);

        $this->assertSame('13800138000', $row['mobile']);
        $this->assertNull($row['email']);
        $this->assertSame(Role::AUDIENCE, $row['effective_role_code']);
        $this->assertSame(array(Role::AUDIENCE), $row['role_codes']);
        $this->assertSame(1, $this->users->count());
        $this->assertArrayHasKey('user_id', $row);
        $this->assertGreaterThan(0, (int) $row['user_id']);
    }

    public function testRegisterHashesPasswordAndNeverStoresPlaintext(): void
    {
        $row = $this->service()->register('mobile', '13800138000', '123456', 'secret123', true);

        $this->assertArrayHasKey('password_hash', $row);
        $this->assertNotSame('secret123', $row['password_hash']);
        $this->assertTrue(password_verify('secret123', (string) $row['password_hash']));
        $this->assertArrayNotHasKey('password', $row);
    }

    public function testRegisterEmailChannelSetsEmailColumn(): void
    {
        $row = $this->service()->register('email', 'demo@hicool.com', '123456', 'secret123', true, 'en');

        $this->assertSame('demo@hicool.com', $row['email']);
        $this->assertNull($row['mobile']);
        $this->assertSame('en', $row['lang']);
    }

    public function testRegisterConsumesVerificationCode(): void
    {
        // 用随机码（非固定旁路）验证一次性消费：先发码再注册，记录应被删除。
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, '');
        $service = new RegistrationService($this->users, $codes);
        $record = $codes->issue('mobile', '13800138000', 'register');

        $service->register('mobile', '13800138000', $record->code, 'secret123', true);

        $this->assertNull($this->codeStore->find('mobile', '13800138000', 'register'));
    }

    // ---- 协议确认 ----

    public function testRegisterRequiresAgreement(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->register('mobile', '13800138000', '123456', 'secret123', false);
        });
        $this->assertSame(0, $this->users->count());
    }

    // ---- 格式 / 密码 ----

    public function testRegisterRejectsInvalidMobile(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->register('mobile', 'not-a-phone', '123456', 'secret123', true);
        });
    }

    public function testRegisterRejectsInvalidEmail(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->register('email', 'bad-email', '123456', 'secret123', true);
        });
    }

    public function testRegisterRejectsUnknownChannel(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->register('wechat', '13800138000', '123456', 'secret123', true);
        });
    }

    public function testRegisterRejectsShortPassword(): void
    {
        $this->assertThrowsWithCode(Code::BAD_REQUEST, function (): void {
            $this->service()->register('mobile', '13800138000', '123456', '123', true);
        });
    }

    // ---- 查重 ----

    public function testDuplicateAccountReturnsAccountExists(): void
    {
        $service = $this->service();
        $service->register('mobile', '13800138000', '123456', 'secret123', true);

        $this->assertThrowsWithCode(Code::ACCOUNT_EXISTS, function () use ($service): void {
            $service->register('mobile', '13800138000', '123456', 'secret123', true);
        });
        $this->assertSame(1, $this->users->count());
    }

    public function testDuplicateCheckedBeforeConsumingCode(): void
    {
        // 查重在消费验证码之前：重复注册不应烧掉一次性验证码。
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, '');
        $service = new RegistrationService($this->users, $codes);

        $first = $codes->issue('mobile', '13800138000', 'register');
        $service->register('mobile', '13800138000', $first->code, 'secret123', true);

        $second = $codes->issue('mobile', '13800138000', 'register');
        $this->assertThrowsWithCode(Code::ACCOUNT_EXISTS, function () use ($service, $second): void {
            $service->register('mobile', '13800138000', $second->code, 'secret123', true);
        });

        // 验证码记录未被消费，仍在
        $this->assertNotNull($this->codeStore->find('mobile', '13800138000', 'register'));
    }

    // ---- 验证码 ----

    public function testWrongCodeRejected(): void
    {
        // 已发码（记录在存）但提交错误码 -> CODE_INVALID（区别于记录缺失的 CODE_EXPIRED）。
        $codes = new VerificationCodeService($this->codeStore, 6, 300, 60, 5, 3600, '');
        $service = new RegistrationService($this->users, $codes);
        $record = $codes->issue('mobile', '13800138000', 'register');
        $wrong = $record->code === '000000' ? '111111' : '000000';

        $this->assertThrowsWithCode(Code::CODE_INVALID, function () use ($service, $wrong): void {
            $service->register('mobile', '13800138000', $wrong, 'secret123', true);
        });
        $this->assertSame(0, $this->users->count());
    }

    public function testMissingCodeWithoutFixedBypassRejected(): void
    {
        $service = $this->service(''); // 无固定码且未发码 -> 记录缺失
        $this->assertThrowsWithCode(Code::CODE_EXPIRED, function () use ($service): void {
            $service->register('mobile', '13800138000', '123456', 'secret123', true);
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
