<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Auth\ArrayVerificationCodeStore;
use App\Domain\Auth\VerificationCode;
use PHPUnit\Framework\TestCase;

final class ArrayVerificationCodeStoreTest extends TestCase
{
    public function testSaveFindDelete(): void
    {
        $store  = new ArrayVerificationCodeStore();
        $record = new VerificationCode('mobile', '13800138000', 'register', '123456', 1000, 1300);

        $this->assertNull($store->find('mobile', '13800138000', 'register'));

        $store->save($record);
        $found = $store->find('mobile', '13800138000', 'register');
        $this->assertSame($record, $found);

        $store->delete('mobile', '13800138000', 'register');
        $this->assertNull($store->find('mobile', '13800138000', 'register'));
    }

    public function testRecordsKeyedByChannelAccountScene(): void
    {
        $store = new ArrayVerificationCodeStore();
        $store->save(new VerificationCode('mobile', '13800138000', 'register', 'aaaaaa', 1000, 1300));
        $store->save(new VerificationCode('mobile', '13800138000', 'login', 'bbbbbb', 1000, 1300));

        // 同账号不同场景互不覆盖
        $this->assertSame('aaaaaa', $store->find('mobile', '13800138000', 'register')?->code);
        $this->assertSame('bbbbbb', $store->find('mobile', '13800138000', 'login')?->code);
    }

    public function testCountSendsSinceWindow(): void
    {
        $store = new ArrayVerificationCodeStore();
        $store->recordSend('mobile', '13800138000', 100);
        $store->recordSend('mobile', '13800138000', 200);
        $store->recordSend('mobile', '13800138000', 300);

        $this->assertSame(3, $store->countSendsSince('mobile', '13800138000', 0));
        $this->assertSame(2, $store->countSendsSince('mobile', '13800138000', 200)); // 含边界
        $this->assertSame(0, $store->countSendsSince('mobile', '13800138000', 301));
        // 不同账号互不干扰
        $this->assertSame(0, $store->countSendsSince('mobile', '13900000000', 0));
    }
}
