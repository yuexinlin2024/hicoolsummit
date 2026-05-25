<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Social\BusinessConnectionKpiService;
use App\Tests\Support\InMemoryBusinessConnectionStatsRepository;
use PHPUnit\Framework\TestCase;

final class BusinessConnectionKpiServiceTest extends TestCase
{
    public function testSummaryAssemblesAllSixMetrics(): void
    {
        // 构造序：cardExposure / emailClick / activeFavorites / intentions / delivered / effectiveConnections
        $stats = new InMemoryBusinessConnectionStatsRepository(120, 30, 45, 18, 7, 4);

        $summary = (new BusinessConnectionKpiService($stats))->summary();

        $this->assertSame(
            array(
                'cardExposure'        => 120,
                'favorite'            => 45,
                'emailClick'          => 30,
                'intentionSubmitted'  => 18,
                'delivered'           => 7,
                'effectiveConnection' => 4,
            ),
            $summary,
        );
    }

    public function testZeroWhenEmpty(): void
    {
        $summary = (new BusinessConnectionKpiService(new InMemoryBusinessConnectionStatsRepository()))->summary();

        $this->assertSame(
            array(
                'cardExposure'        => 0,
                'favorite'            => 0,
                'emailClick'          => 0,
                'intentionSubmitted'  => 0,
                'delivered'           => 0,
                'effectiveConnection' => 0,
            ),
            $summary,
        );
    }
}
