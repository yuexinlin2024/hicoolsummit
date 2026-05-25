<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Stats\ActivityStatsQuery;
use App\Domain\Stats\OperationStatsRepository;

/**
 * 运营数据统计仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用：以构造入参充当各聚合的预置结果，覆盖 {@see \App\Domain\Stats\OperationStatsService}
 * 的组装 / 转化率计算逻辑（聚合 SQL 本身靠真实库 smoke，沿用「DB 行为不写单测」既有口径，同
 * {@see InMemoryBusinessConnectionStatsRepository} 测法）。最近一次查询入参记录在 {@see $lastQuery}，
 * 供断言「查询条件被透传到仓储」。
 */
final class InMemoryOperationStatsRepository implements OperationStatsRepository
{
    public ?ActivityStatsQuery $lastQuery = null;

    /**
     * @param array{activityCount?:int, viewCount?:int, signupCount?:int, speakerCount?:int, agendaCount?:int} $totals
     * @param array<int, array<string, mixed>>                                                                  $items
     * @param array{notVisited?:int, visited?:int, registered?:int}                                             $inviteCounts
     */
    public function __construct(
        private array $totals = array(),
        private array $items = array(),
        private array $inviteCounts = array(),
    ) {
    }

    public function activityTotals(ActivityStatsQuery $query): array
    {
        $this->lastQuery = $query;

        return $this->totals;
    }

    public function activityItems(ActivityStatsQuery $query): array
    {
        $this->lastQuery = $query;

        return $this->items;
    }

    public function inviteStatusCounts(): array
    {
        return $this->inviteCounts;
    }
}
