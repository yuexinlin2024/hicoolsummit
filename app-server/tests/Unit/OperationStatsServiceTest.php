<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Stats\ActivityStatsQuery;
use App\Domain\Stats\OperationStatsService;
use App\Tests\Support\InMemoryOperationStatsRepository;
use PHPUnit\Framework\TestCase;

final class OperationStatsServiceTest extends TestCase
{
    public function testActivityStatsAssemblesSummaryItemsAndPagination(): void
    {
        $repo = new InMemoryOperationStatsRepository(
            array(
                'activityCount' => 12,
                'viewCount'     => 3400,
                'signupCount'   => 560,
                'speakerCount'  => 48,
                'agendaCount'   => 73,
            ),
            array(
                array('activityId' => 1, 'viewCount' => 200, 'signupCount' => 30),
                array('activityId' => 2, 'viewCount' => 150, 'signupCount' => 12),
            ),
        );
        $query = ActivityStatsQuery::fromInputs(0, 0, '', '', 2, 5);

        $result = (new OperationStatsService($repo))->activityStats($query);

        $this->assertSame(
            array(
                'activityCount' => 12,
                'viewCount'     => 3400,
                'signupCount'   => 560,
                'speakerCount'  => 48,
                'agendaCount'   => 73,
            ),
            $result['summary'],
        );
        $this->assertCount(2, $result['items']);
        $this->assertSame(1, $result['items'][0]['activityId']);
        // 分页 total 取汇总活动总数；page/pageSize 回显归一后的查询。
        $this->assertSame(12, $result['total']);
        $this->assertSame(2, $result['page']);
        $this->assertSame(5, $result['pageSize']);
        // 查询条件透传到仓储。
        $this->assertSame($query, $repo->lastQuery);
    }

    public function testActivityStatsDefaultsMissingTotalsToZero(): void
    {
        $repo   = new InMemoryOperationStatsRepository(array(), array(), array());
        $result = (new OperationStatsService($repo))->activityStats(ActivityStatsQuery::fromInputs(0, 0, '', '', 1, 20));

        $this->assertSame(
            array(
                'activityCount' => 0,
                'viewCount'     => 0,
                'signupCount'   => 0,
                'speakerCount'  => 0,
                'agendaCount'   => 0,
            ),
            $result['summary'],
        );
        $this->assertSame(array(), $result['items']);
        $this->assertSame(0, $result['total']);
    }

    public function testInviteConversionComputesTotalAndRate(): void
    {
        $repo = new InMemoryOperationStatsRepository(
            array(),
            array(),
            array('notVisited' => 40, 'visited' => 35, 'registered' => 25),
        );

        $conversion = (new OperationStatsService($repo))->inviteConversion();

        $this->assertSame(100, $conversion['total']);
        $this->assertSame(40, $conversion['notVisited']);
        $this->assertSame(35, $conversion['visited']);
        $this->assertSame(25, $conversion['registered']);
        // 25 / 100 = 0.25。
        $this->assertSame(0.25, $conversion['conversionRate']);
    }

    public function testInviteConversionRoundsRateToFourDecimals(): void
    {
        $repo = new InMemoryOperationStatsRepository(
            array(),
            array(),
            array('notVisited' => 0, 'visited' => 2, 'registered' => 1),
        );

        $conversion = (new OperationStatsService($repo))->inviteConversion();

        $this->assertSame(3, $conversion['total']);
        // 1 / 3 = 0.3333…（保留 4 位）。
        $this->assertSame(0.3333, $conversion['conversionRate']);
    }

    public function testInviteConversionZeroSampleGuard(): void
    {
        $repo       = new InMemoryOperationStatsRepository(array(), array(), array());
        $conversion = (new OperationStatsService($repo))->inviteConversion();

        $this->assertSame(0, $conversion['total']);
        $this->assertSame(0, $conversion['notVisited']);
        $this->assertSame(0, $conversion['visited']);
        $this->assertSame(0, $conversion['registered']);
        // 零样本不除零，转化率 0.0。
        $this->assertSame(0.0, $conversion['conversionRate']);
    }
}
