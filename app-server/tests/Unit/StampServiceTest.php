<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Exception\BizException;
use App\Domain\Ticket\DefaultStampConfig;
use App\Domain\Ticket\StampService;
use App\Tests\Support\InMemoryTicketRepository;
use PHPUnit\Framework\TestCase;

final class StampServiceTest extends TestCase
{
    private InMemoryTicketRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryTicketRepository();
    }

    private function service(): StampService
    {
        // 注入确定性兑换码生成器，避免随机性影响断言。
        return new StampService($this->repo, static fn (int $userId): string => 'HC-FIX-' . $userId);
    }

    /** 目录全部展台 id（按目录顺序）。 */
    private function boothIds(): array
    {
        return array_map(static fn (array $b): string => $b['boothId'], DefaultStampConfig::booths());
    }

    // ---- progress() ----

    public function testGuestProgressAllUnstampedNoRedeem(): void
    {
        $result = $this->service()->progress(0);

        $this->assertSame(DefaultStampConfig::total(), $result['total']);
        $this->assertSame(0, $result['collected']);
        $this->assertFalse($result['redeemed']);
        $this->assertArrayNotHasKey('redeemCode', $result);
        $this->assertCount(DefaultStampConfig::total(), $result['booths']);
        foreach ($result['booths'] as $booth) {
            $this->assertFalse($booth['stamped']);
            $this->assertArrayNotHasKey('stampedAt', $booth);
        }
    }

    public function testProgressReflectsPartialStampsWithStampedAt(): void
    {
        $ids = $this->boothIds();
        $this->repo->seedStampRecord(7, $ids[0], array('zh' => 'A', 'en' => 'A'), '2026-08-18 10:20:00');
        $this->repo->seedStampRecord(7, $ids[1], array('zh' => 'B', 'en' => 'B'), '2026-08-18 11:05:00');

        $result = $this->service()->progress(7);

        $this->assertSame(2, $result['collected']);
        $this->assertTrue($result['booths'][0]['stamped']);
        $this->assertSame('2026-08-18 10:20:00', $result['booths'][0]['stampedAt']);
        $this->assertFalse($result['booths'][count($ids) - 1]['stamped']);
        // 未集齐不生成兑换码。
        $this->assertArrayNotHasKey('redeemCode', $result);
        $this->assertFalse($result['redeemed']);
    }

    public function testProgressGeneratesRedeemCodeWhenComplete(): void
    {
        foreach ($this->boothIds() as $id) {
            $this->repo->seedStampRecord(7, $id);
        }

        $result = $this->service()->progress(7);

        $this->assertSame(DefaultStampConfig::total(), $result['collected']);
        $this->assertSame('HC-FIX-7', $result['redeemCode']);
        $this->assertSame('HC-FIX-7', $result['redeemQr']); // 二维码内容 = 兑换码
        $this->assertFalse($result['redeemed']);             // 尚未发放
        $this->assertArrayNotHasKey('redeemedAt', $result);

        // 幂等：再次查询复用同一兑换码，不重复生成。
        $again = $this->service()->progress(7);
        $this->assertSame('HC-FIX-7', $again['redeemCode']);
        $this->assertNotNull($this->repo->findGiftRedeem(7));
    }

    public function testProgressReusesExistingRedeemAndReportsDelivered(): void
    {
        foreach ($this->boothIds() as $id) {
            $this->repo->seedStampRecord(9, $id);
        }
        $this->repo->seedGiftRedeem(9, 'HC-DONE9', array(
            'delivered'    => 1,
            'delivered_at' => '2026-08-18 15:30:00',
        ));

        $result = $this->service()->progress(9);

        $this->assertSame('HC-DONE9', $result['redeemCode']);
        $this->assertTrue($result['redeemed']);
        $this->assertSame('2026-08-18 15:30:00', $result['redeemedAt']);
    }

    public function testStampedCountIgnoresBoothsOutsideCatalog(): void
    {
        foreach ($this->boothIds() as $id) {
            $this->repo->seedStampRecord(5, $id);
        }
        $this->repo->seedStampRecord(5, 'ghost-booth'); // 目录外展台不计入

        $result = $this->service()->progress(5);

        $this->assertSame(DefaultStampConfig::total(), $result['collected']);
    }

    // ---- stamp() ----

    public function testStampNewBoothSucceedsThenDuplicateFails(): void
    {
        $boothId = $this->boothIds()[0];

        $this->assertSame(array('success' => true), $this->service()->stamp(3, $boothId));
        // 每展台仅一次：再次打卡返回 success=false。
        $this->assertSame(array('success' => false), $this->service()->stamp(3, $boothId));
    }

    public function testStampGuestThrowsUnauthorized(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(401);
        $this->service()->stamp(0, 'b1');
    }

    public function testStampEmptyBoothIdThrowsBadRequest(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(400);
        $this->service()->stamp(3, '   ');
    }

    public function testStampingAllBoothsGeneratesRedeemCode(): void
    {
        $this->assertNull($this->repo->findGiftRedeem(11));

        foreach ($this->boothIds() as $id) {
            $this->service()->stamp(11, $id);
        }

        $redeem = $this->repo->findGiftRedeem(11);
        $this->assertNotNull($redeem);
        $this->assertSame('HC-FIX-11', $redeem['redeem_code']);
    }
}
