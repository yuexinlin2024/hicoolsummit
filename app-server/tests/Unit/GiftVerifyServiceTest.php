<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Exception\BizException;
use App\Domain\Ticket\GiftVerifyService;
use App\Tests\Support\InMemoryTicketRepository;
use PHPUnit\Framework\TestCase;

final class GiftVerifyServiceTest extends TestCase
{
    private InMemoryTicketRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryTicketRepository();
    }

    private function service(): GiftVerifyService
    {
        return new GiftVerifyService($this->repo);
    }

    // ---- verify() ----

    public function testVerifyReturnsUserProgressRecordsAndStatus(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-GIFT26', array('collected_count' => 5, 'total_count' => 5));
        $this->repo->seedUserBrief(7, '林越', 'guest');
        $this->repo->seedStampRecord(7, 'b1', array('zh' => 'A01 海创汇', 'en' => 'A01 HICOOL'), '2026-08-18 10:20:00');
        $this->repo->seedStampRecord(7, 'b2', array('zh' => 'A02 智造未来', 'en' => 'A02 SmartMfg'), '2026-08-18 11:05:00');

        $result = $this->service()->verify('HC-GIFT26');

        $this->assertSame('林越', $result['userName']);
        $this->assertSame('HC-GIFT26', $result['redeemCode']);
        $this->assertSame(array('collected' => 5, 'total' => 5), $result['progress']);
        $this->assertFalse($result['delivered']);
        $this->assertArrayNotHasKey('deliveredAt', $result);
        $this->assertCount(2, $result['records']);
        $this->assertSame(array('zh' => 'A01 海创汇', 'en' => 'A01 HICOOL'), $result['records'][0]['name']);
        $this->assertSame('2026-08-18 10:20:00', $result['records'][0]['time']);
        $this->assertSame(array('zh' => '嘉宾', 'en' => 'Guest'), $result['badge']);
    }

    public function testVerifyNormalizesCodeCaseAndWhitespace(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-GIFT26');
        $this->repo->seedUserBrief(7, '林越', 'audience');

        $result = $this->service()->verify('  hc-gift26 ');

        $this->assertSame('HC-GIFT26', $result['redeemCode']);
        $this->assertSame(array('zh' => '观众', 'en' => 'Audience'), $result['badge']);
    }

    public function testVerifyDeliveredEchoesDeliveredAt(): void
    {
        $this->repo->seedGiftRedeem(8, 'HC-DONE26', array(
            'delivered'    => 1,
            'delivered_at' => '2026-08-18 15:30:00',
        ));
        $this->repo->seedUserBrief(8, '王嘉宾', 'guest');

        $result = $this->service()->verify('HC-DONE26');

        $this->assertTrue($result['delivered']);
        $this->assertSame('2026-08-18 15:30:00', $result['deliveredAt']);
    }

    public function testVerifyUnknownRoleOmitsBadge(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-GIFT26');
        $this->repo->seedUserBrief(7, '匿名', 'wizard');

        $result = $this->service()->verify('HC-GIFT26');

        $this->assertArrayNotHasKey('badge', $result);
    }

    public function testVerifyMissingUserYieldsEmptyNameAndNoBadge(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-GIFT26');
        // 未 seed user brief。

        $result = $this->service()->verify('HC-GIFT26');

        $this->assertSame('', $result['userName']);
        $this->assertArrayNotHasKey('badge', $result);
    }

    public function testVerifyInvalidCodeThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(404);
        $this->service()->verify('NOPE');
    }

    public function testVerifyEmptyCodeThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(404);
        $this->service()->verify('   ');
    }

    // ---- deliver() ----

    public function testDeliverMarksDeliveredWhenComplete(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-GIFT26', array('collected_count' => 5, 'total_count' => 5));

        $this->assertSame(array('delivered' => true), $this->service()->deliver('HC-GIFT26', 99));

        // 已发放回写：再次核验 delivered=true。
        $verified = $this->service()->verify('HC-GIFT26');
        $this->assertTrue($verified['delivered']);
    }

    public function testDeliverNotEnoughThrows(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-PART26', array('collected_count' => 3, 'total_count' => 5));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(422);
        $this->service()->deliver('HC-PART26', 99);
    }

    public function testDeliverAlreadyDeliveredThrows(): void
    {
        $this->repo->seedGiftRedeem(8, 'HC-DONE26', array(
            'collected_count' => 5,
            'total_count'     => 5,
            'delivered'       => 1,
            'delivered_at'    => '2026-08-18 15:30:00',
        ));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(422);
        $this->service()->deliver('HC-DONE26', 99);
    }

    public function testDeliverInvalidCodeThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(404);
        $this->service()->deliver('NOPE', 99);
    }

    public function testDeliverIsIdempotentlyGuardedAgainstDoubleSubmit(): void
    {
        $this->repo->seedGiftRedeem(7, 'HC-GIFT26', array('collected_count' => 5, 'total_count' => 5));

        $this->service()->deliver('HC-GIFT26', 99);

        // 二次发放被防重拦截。
        $this->expectException(BizException::class);
        $this->expectExceptionCode(422);
        $this->service()->deliver('HC-GIFT26', 99);
    }
}
