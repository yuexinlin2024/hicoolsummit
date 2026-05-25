<?php

declare(strict_types=1);

namespace App\Domain\Stats;

/**
 * 运营数据统计聚合服务（US-113 · 供 US-099 数据看板读取）
 *
 * 组装 {@see OperationStatsRepository} 的计数为看板可直接渲染的只读响应，承担纯计算/组装职责（可单测）：
 *  - {@see activityStats()} 活动统计：汇总 summary（跨筛选集合总计）+ items（逐活动分页明细）+ 分页元信息；
 *  - {@see inviteConversion()} 邀请转化：各状态计数 + 总量 + 转化率（registered/total，零样本守卫、保留 4 位小数）。
 *
 * 数据看板读取整合口径（AC#3 / §十 M2·M5）：商务连接 KPI 走 {@see \App\Domain\Social\BusinessConnectionKpiService}，
 * 活动统计与邀请转化走本服务，US-099 据此渲染三块。沿用 {@see \App\Domain\Social\BusinessConnectionKpiService}
 * 的「计数下沉仓储、服务只组装、纯类可测」范式。
 */
final class OperationStatsService
{
    public function __construct(
        private readonly OperationStatsRepository $stats,
    ) {
    }

    /**
     * 活动统计：汇总 + 逐活动明细（分页）。
     *
     * @param ActivityStatsQuery $query 筛选 + 分页条件
     * @return array{
     *     summary: array{activityCount:int, viewCount:int, signupCount:int, speakerCount:int, agendaCount:int},
     *     items: array<int, array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     pageSize: int
     * }
     */
    public function activityStats(ActivityStatsQuery $query): array
    {
        $totals = $this->stats->activityTotals($query);

        $summary = array(
            'activityCount' => $this->intOf($totals, 'activityCount'),
            'viewCount'     => $this->intOf($totals, 'viewCount'),
            'signupCount'   => $this->intOf($totals, 'signupCount'),
            'speakerCount'  => $this->intOf($totals, 'speakerCount'),
            'agendaCount'   => $this->intOf($totals, 'agendaCount'),
        );

        return array(
            'summary'  => $summary,
            'items'    => array_values($this->stats->activityItems($query)),
            // 分页总数=符合筛选的活动总数（与汇总 activityCount 同口径，作分页 total）。
            'total'    => $summary['activityCount'],
            'page'     => $query->page,
            'pageSize' => $query->pageSize,
        );
    }

    /**
     * 邀请转化：各状态计数 + 总量 + 转化率。
     *
     * 转化率 = 已注册成功 / 邀请总量，零样本（total=0）守卫返回 0.0，保留 4 位小数（如 0.1234=12.34%）。
     *
     * @return array{
     *     total:int, notVisited:int, visited:int, registered:int, conversionRate:float
     * }
     */
    public function inviteConversion(): array
    {
        $counts = $this->stats->inviteStatusCounts();

        $notVisited = $this->intOf($counts, 'notVisited');
        $visited    = $this->intOf($counts, 'visited');
        $registered = $this->intOf($counts, 'registered');
        $total      = $notVisited + $visited + $registered;

        return array(
            'total'          => $total,
            'notVisited'     => $notVisited,
            'visited'        => $visited,
            'registered'     => $registered,
            'conversionRate' => $total > 0 ? round($registered / $total, 4) : 0.0,
        );
    }

    /**
     * 防御性取整：缺失键 / 非数值归一为 0（仓储输出契约外的脏值不污染响应）。
     *
     * @param array<string, mixed> $row
     */
    private function intOf(array $row, string $key): int
    {
        return isset($row[$key]) && is_numeric($row[$key]) ? (int) $row[$key] : 0;
    }
}
