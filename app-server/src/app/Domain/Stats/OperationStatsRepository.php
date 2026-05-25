<?php

declare(strict_types=1);

namespace App\Domain\Stats;

/**
 * 运营数据统计仓储契约（只读跨域聚合 · US-113）
 *
 * 为 admin 数据看板（US-099 → §十 M2/M5）提供两类聚合，区别于既有局部统计：
 *  - 活动统计：跨【全部】活动汇总 浏览量 / 报名数 / 嘉宾数 / 议程数，支持按活动 / 分舞台 / 时间筛选与分页，
 *    区别于 US-073（仅本人负责活动概览）；浏览量读 US-112 落地的 hc_activity.view_count；
 *  - 邀请转化：邀请记录按 未访问 / 已访问 / 已注册成功 计数（口径与 US-110 全量记录一致），转化率由
 *    {@see OperationStatsService} 计算（仓储只出计数，不算比率）。
 *
 * 沿用 {@see \App\Domain\Social\BusinessConnectionStatsRepository} 的「计数下沉仓储 SQL、服务只组装」口径：
 *  - 生产实现 {@see \App\Model\OperationStatsModel}（NotORM/MySQL），经 DI 单例 `operationStatsRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryOperationStatsRepository）。
 *
 * 只读聚合不含写；与既有「DB 行为靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致。
 */
interface OperationStatsRepository
{
    /**
     * 活动统计汇总（跨【符合筛选】的全部活动，不分页，不受 signup_enabled 限制——运营统计含已关闭活动）。
     *
     * @param ActivityStatsQuery $query 筛选条件（分页字段不影响汇总）
     * @return array{activityCount:int, viewCount:int, signupCount:int, speakerCount:int, agendaCount:int}
     */
    public function activityTotals(ActivityStatsQuery $query): array;

    /**
     * 活动统计逐活动明细（符合筛选，按 activity_date、start_time、activity_id 升序，按 query 分页）。
     *
     * @param ActivityStatsQuery $query 筛选 + 分页条件
     * @return array<int, array{
     *     activityId:int, title:array<string,string>, stageId:int, activityDate:string|null,
     *     viewCount:int, signupCount:int, speakerCount:int, agendaCount:int
     * }> 逐活动统计行（title 已解码为 {zh,en} 数组）
     */
    public function activityItems(ActivityStatsQuery $query): array;

    /**
     * 邀请转化各状态计数（hc_invite_record 全量，按 visit_status 归并）。
     *
     * @return array{notVisited:int, visited:int, registered:int}
     */
    public function inviteStatusCounts(): array;
}
