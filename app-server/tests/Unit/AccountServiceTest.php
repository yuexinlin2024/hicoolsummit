<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\User\AccountService;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class AccountServiceTest extends TestCase
{
    private InMemoryUserRepository $users;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
    }

    private function service(array $supported = AccountService::DEFAULT_SUPPORTED_LANGS): AccountService
    {
        return new AccountService($this->users, $supported);
    }

    /**
     * 预置一个已注册观众（默认 zh）。
     *
     * @return array<string, mixed>
     */
    private function seedUser(string $lang = 'zh'): array
    {
        return $this->users->create(array(
            'mobile'              => '13800138000',
            'email'               => 'demo@hicool.com',
            'real_name'           => '张三',
            'role_codes'          => array(Role::AUDIENCE),
            'effective_role_code' => Role::AUDIENCE,
            'identity_tags'       => array('founder'),
            'status'              => 1,
            'lang'                => $lang,
        ));
    }

    // ---- current ----

    public function testCurrentReturnsFullRow(): void
    {
        $seeded = $this->seedUser();

        $row = $this->service()->current((int) $seeded['user_id']);

        $this->assertSame($seeded['user_id'], $row['user_id']);
        $this->assertSame('13800138000', $row['mobile']);
        $this->assertSame(Role::AUDIENCE, $row['effective_role_code']);
        $this->assertSame(array('founder'), $row['identity_tags']);
    }

    public function testCurrentRejectsGuestUserId(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->current(0);
        });
    }

    public function testCurrentRejectsUnknownUser(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->current(999999);
        });
    }

    // ---- setLanguage ----

    public function testSetLanguagePersistsAndReturnsUpdatedRow(): void
    {
        $seeded = $this->seedUser('zh');

        $row = $this->service()->setLanguage((int) $seeded['user_id'], 'en');

        $this->assertSame('en', $row['lang']);
        // 持久化校验：再查一次仍为 en
        $this->assertSame('en', $this->users->findById((int) $seeded['user_id'])['lang']);
    }

    public function testSetLanguageNormalizesCaseAndWhitespace(): void
    {
        $seeded = $this->seedUser('zh');

        $row = $this->service()->setLanguage((int) $seeded['user_id'], '  EN ');

        $this->assertSame('en', $row['lang']);
    }

    public function testSetLanguageRejectsUnsupportedLang(): void
    {
        $seeded = $this->seedUser('zh');

        $this->assertThrowsWithCode(Code::BAD_REQUEST, function () use ($seeded): void {
            $this->service()->setLanguage((int) $seeded['user_id'], 'fr');
        });
        // 非法语言不写入：仍为原值
        $this->assertSame('zh', $this->users->findById((int) $seeded['user_id'])['lang']);
    }

    public function testSetLanguageHonorsCustomSupportedList(): void
    {
        $seeded = $this->seedUser('zh');

        $row = $this->service(array('zh', 'en', 'ja'))->setLanguage((int) $seeded['user_id'], 'ja');

        $this->assertSame('ja', $row['lang']);
    }

    public function testSetLanguageRejectsGuestUserId(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->setLanguage(0, 'en');
        });
    }

    public function testSetLanguageRejectsUnknownUser(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->setLanguage(999999, 'en');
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
