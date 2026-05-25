<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Auth\ArrayVerificationCodeStore;
use App\Domain\Auth\VerificationCodeService;
use PHPUnit\Framework\TestCase;

final class VerificationCodeServiceTest extends TestCase
{
    private int $now = 1000;

    /** 可推进的测试时钟。 */
    private function clock(): callable
    {
        return function (): int {
            return $this->now;
        };
    }

    private function service(ArrayVerificationCodeStore $store, string $fixedCode = ''): VerificationCodeService
    {
        // codeLength 6 / ttl 300 / resend 60 / max 5 / window 3600
        return new VerificationCodeService($store, 6, 300, 60, 5, 3600, $fixedCode, $this->clock());
    }

    // ---- issue ----

    public function testIssueGeneratesSixDigitCodeAndStores(): void
    {
        $store  = new ArrayVerificationCodeStore();
        $record = $this->service($store)->issue('mobile', '13800138000', 'register');

        $this->assertSame(6, strlen($record->code));
        $this->assertTrue(ctype_digit($record->code));
        $this->assertSame(1000, $record->issuedAt);
        $this->assertSame(1300, $record->expiresAt);
        $this->assertSame($record->code, $store->find('mobile', '13800138000', 'register')?->code);
    }

    public function testIssueRespectsResendInterval(): void
    {
        $store = new ArrayVerificationCodeStore();
        $svc   = $this->service($store);

        $svc->issue('mobile', '13800138000', 'register');

        // 间隔内重发 -> 429
        $this->assertThrowsWithCode(Code::TOO_MANY_REQUESTS, function () use ($svc): void {
            $svc->issue('mobile', '13800138000', 'register');
        });

        // 超过重发间隔 -> 放行
        $this->now = 1060;
        $second    = $svc->issue('mobile', '13800138000', 'register');
        $this->assertSame(1060, $second->issuedAt);
    }

    public function testIssueEnforcesWindowCap(): void
    {
        $store = new ArrayVerificationCodeStore();
        $svc   = $this->service($store);

        // 窗口（3600s）内允许 5 次，每次间隔 60s 规避重发限制
        for ($i = 0; $i < 5; $i++) {
            $svc->issue('mobile', '13800138000', 'register');
            $this->now += 60;
        }

        // 第 6 次仍在窗口内 -> 429
        $this->assertThrowsWithCode(Code::TOO_MANY_REQUESTS, function () use ($svc): void {
            $svc->issue('mobile', '13800138000', 'register');
        });
    }

    public function testIssueDifferentAccountsIndependent(): void
    {
        $store = new ArrayVerificationCodeStore();
        $svc   = $this->service($store);

        $svc->issue('mobile', '13800138000', 'register');
        // 不同账号不受彼此频率限制影响
        $other = $svc->issue('mobile', '13900000000', 'register');
        $this->assertSame(1000, $other->issuedAt);
    }

    // ---- verify ----

    public function testVerifyHappyPathConsumesCode(): void
    {
        $store  = new ArrayVerificationCodeStore();
        $svc    = $this->service($store);
        $record = $svc->issue('mobile', '13800138000', 'register');

        $svc->verify('mobile', '13800138000', 'register', $record->code);

        // 一次性消费：记录已删除，再次校验视作失效
        $this->assertNull($store->find('mobile', '13800138000', 'register'));
        $this->assertThrowsWithCode(Code::CODE_EXPIRED, function () use ($svc, $record): void {
            $svc->verify('mobile', '13800138000', 'register', $record->code);
        });
    }

    public function testVerifyWrongCodeKeepsRecord(): void
    {
        $store  = new ArrayVerificationCodeStore();
        $svc    = $this->service($store);
        $record = $svc->issue('mobile', '13800138000', 'register');

        $this->assertThrowsWithCode(Code::CODE_INVALID, function () use ($svc): void {
            $svc->verify('mobile', '13800138000', 'register', '000000');
        });

        // 错误验证不消费记录，正确码仍可校验通过
        $this->assertNotNull($store->find('mobile', '13800138000', 'register'));
        $svc->verify('mobile', '13800138000', 'register', $record->code);
    }

    public function testVerifyEmptyCodeIsInvalid(): void
    {
        $store = new ArrayVerificationCodeStore();
        $svc   = $this->service($store);
        $svc->issue('mobile', '13800138000', 'register');

        $this->assertThrowsWithCode(Code::CODE_INVALID, function () use ($svc): void {
            $svc->verify('mobile', '13800138000', 'register', '   ');
        });
    }

    public function testVerifyExpiredCode(): void
    {
        $store  = new ArrayVerificationCodeStore();
        $svc    = $this->service($store);
        $record = $svc->issue('mobile', '13800138000', 'register'); // exp = 1300

        $this->now = 1301;
        $this->assertThrowsWithCode(Code::CODE_EXPIRED, function () use ($svc, $record): void {
            $svc->verify('mobile', '13800138000', 'register', $record->code);
        });
        // 过期即清理
        $this->assertNull($store->find('mobile', '13800138000', 'register'));
    }

    public function testVerifyMissingRecord(): void
    {
        $svc = $this->service(new ArrayVerificationCodeStore());

        $this->assertThrowsWithCode(Code::CODE_EXPIRED, function () use ($svc): void {
            $svc->verify('mobile', '13800138000', 'register', '123456');
        });
    }

    // ---- 开发期固定验证码 ----

    public function testFixedCodeIsUsedAndBypassesStore(): void
    {
        $store = new ArrayVerificationCodeStore();
        $svc   = $this->service($store, '888888');

        $record = $svc->issue('mobile', '13800138000', 'register');
        $this->assertSame('888888', $record->code);

        // 即便未在本进程存储记录（模拟跨请求），固定码也直接放行
        $fresh = $this->service(new ArrayVerificationCodeStore(), '888888');
        $fresh->verify('mobile', '13800138000', 'login', '888888');

        // 非固定码仍走存储校验 -> 缺失 -> 过期/失效
        $this->assertThrowsWithCode(Code::CODE_EXPIRED, function () use ($fresh): void {
            $fresh->verify('mobile', '13800138000', 'login', '000000');
        });
    }

    public function testFromConfigMapsKeys(): void
    {
        $store = new ArrayVerificationCodeStore();
        $svc   = VerificationCodeService::fromConfig(
            $store,
            array('code_length' => 4, 'ttl' => 120, 'fixed_code' => ''),
            $this->clock()
        );

        $record = $svc->issue('email', 'demo@hicool.com', 'register');
        $this->assertSame(4, strlen($record->code));
        $this->assertSame(1120, $record->expiresAt);
    }

    /**
     * 断言闭包抛出携带指定错误码的 BizException。
     */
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
