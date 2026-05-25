<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Stats\ActivityStatsQuery;
use PHPUnit\Framework\TestCase;

final class ActivityStatsQueryTest extends TestCase
{
    public function testNonPositiveIdsBecomeNull(): void
    {
        $query = ActivityStatsQuery::fromInputs(0, -3, '', '', 1, 20);

        $this->assertNull($query->activityId);
        $this->assertNull($query->stageId);
        $this->assertFalse($query->hasFilters());
    }

    public function testPositiveIdsKept(): void
    {
        $query = ActivityStatsQuery::fromInputs(7, 2, '', '', 1, 20);

        $this->assertSame(7, $query->activityId);
        $this->assertSame(2, $query->stageId);
        $this->assertTrue($query->hasFilters());
    }

    public function testOnlyValidDatesAreAccepted(): void
    {
        $valid = ActivityStatsQuery::fromInputs(0, 0, '2026-05-01', '2026-05-31', 1, 20);
        $this->assertSame('2026-05-01', $valid->dateFrom);
        $this->assertSame('2026-05-31', $valid->dateTo);
        $this->assertTrue($valid->hasFilters());

        $invalid = ActivityStatsQuery::fromInputs(0, 0, '2026/05/01', 'soon', 1, 20);
        $this->assertNull($invalid->dateFrom);
        $this->assertNull($invalid->dateTo);
        $this->assertFalse($invalid->hasFilters());
    }

    public function testPageNormalizedToAtLeastOne(): void
    {
        $this->assertSame(1, ActivityStatsQuery::fromInputs(0, 0, '', '', 0, 20)->page);
        $this->assertSame(1, ActivityStatsQuery::fromInputs(0, 0, '', '', -5, 20)->page);
        $this->assertSame(3, ActivityStatsQuery::fromInputs(0, 0, '', '', 3, 20)->page);
    }

    public function testPageSizeDefaultsAndClamps(): void
    {
        // <=0 取默认。
        $this->assertSame(ActivityStatsQuery::DEFAULT_PAGE_SIZE, ActivityStatsQuery::fromInputs(0, 0, '', '', 1, 0)->pageSize);
        // 超上限封顶。
        $this->assertSame(ActivityStatsQuery::MAX_PAGE_SIZE, ActivityStatsQuery::fromInputs(0, 0, '', '', 1, 9999)->pageSize);
        // 合法值保留。
        $this->assertSame(15, ActivityStatsQuery::fromInputs(0, 0, '', '', 1, 15)->pageSize);
    }

    public function testOffsetDerivedFromPageAndSize(): void
    {
        $this->assertSame(0, ActivityStatsQuery::fromInputs(0, 0, '', '', 1, 20)->offset());
        $this->assertSame(20, ActivityStatsQuery::fromInputs(0, 0, '', '', 2, 20)->offset());
        $this->assertSame(50, ActivityStatsQuery::fromInputs(0, 0, '', '', 6, 10)->offset());
    }
}
