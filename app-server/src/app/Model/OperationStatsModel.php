<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Stats\ActivityStatsQuery;
use App\Domain\Stats\OperationStatsRepository;

use function PhalApi\DI;

/**
 * 运营数据统计数据访问（NotORM / MySQL · 跨域只读聚合 · US-113）
 *
 * {@see OperationStatsRepository} 的生产实现，沿用 {@see BusinessConnectionStatsModel} 的「跨表只读聚合」范式。
 * 聚合来源：
 *  - hc_activity：活动筛选基底（按活动 / 分舞台 / 时间），浏览量 = SUM(view_count)（US-112 落地列）；
 *    ⚠️ 运营统计【不】过滤 signup_enabled——含已关闭活动，区别于 US-073/US-031 仅可见活动；
 *  - hc_activity_signup：报名数（status=1，按活动归并）；
 *  - hc_speaker / hc_agenda：嘉宾数 / 议程数（按活动归并）；
 *  - hc_invite_record：邀请转化（按 visit_status 计数）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class OperationStatsModel implements OperationStatsRepository
{
    /** 邀请记录 visit_status → 响应 camelCase 键（与 004_create_invite.sql 注释口径一致）。 */
    private const VISIT_STATUS_MAP = array(
        'not_visited' => 'notVisited',
        'visited'     => 'visited',
        'registered'  => 'registered',
    );

    public function activityTotals(ActivityStatsQuery $query): array
    {
        // 跨【符合筛选】的全部活动（不分页）：收集 id 并累加 view_count（手动累加，不依赖驱动 SUM 差异）。
        $activityIds = array();
        $viewCount   = 0;
        foreach ($this->filteredActivityQuery($query) as $row) {
            $aid = (int) ($row['activity_id'] ?? 0);
            if ($aid > 0) {
                $activityIds[$aid] = $aid;
            }
            $viewCount += (int) ($row['view_count'] ?? 0);
        }

        $ids = array_values($activityIds);

        return array(
            'activityCount' => count($ids),
            'viewCount'     => $viewCount,
            'signupCount'   => $this->countSignups($ids),
            'speakerCount'  => $this->countByActivityIds('speaker', $ids),
            'agendaCount'   => $this->countByActivityIds('agenda', $ids),
        );
    }

    public function activityItems(ActivityStatsQuery $query): array
    {
        // 当前页活动行（按日期、起止时间、id 升序；分页用 NotORM page(offset,count) 口径）。
        $result = $this->filteredActivityQuery($query)
            ->order('activity_date')
            ->order('start_time')
            ->order('activity_id')
            ->page($query->page, $query->pageSize);

        $rows    = array();
        $pageIds = array();
        foreach ($result as $row) {
            $r   = iterator_to_array($row);
            $aid = (int) ($r['activity_id'] ?? 0);
            if ($aid <= 0) {
                continue;
            }
            $rows[]    = $r;
            $pageIds[] = $aid;
        }
        if ($rows === array()) {
            return array();
        }

        // 当前页活动的逐活动计数（批量 IN 查询后按 activity_id 归并，避免逐行 N+1）。
        $signupMap  = $this->groupCountByActivity('activity_signup', $pageIds, 1);
        $speakerMap = $this->groupCountByActivity('speaker', $pageIds, null);
        $agendaMap  = $this->groupCountByActivity('agenda', $pageIds, null);

        $items = array();
        foreach ($rows as $r) {
            $aid = (int) ($r['activity_id'] ?? 0);
            $items[] = array(
                'activityId'   => $aid,
                'title'        => $this->decodeJson($r['title'] ?? null),
                'stageId'      => (int) ($r['stage_id'] ?? 0),
                'activityDate' => $this->nullableString($r['activity_date'] ?? null),
                'viewCount'    => (int) ($r['view_count'] ?? 0),
                'signupCount'  => $signupMap[$aid] ?? 0,
                'speakerCount' => $speakerMap[$aid] ?? 0,
                'agendaCount'  => $agendaMap[$aid] ?? 0,
            );
        }

        return $items;
    }

    public function inviteStatusCounts(): array
    {
        $counts = array('notVisited' => 0, 'visited' => 0, 'registered' => 0);

        foreach (DI()->notorm->invite_record->select('visit_status') as $row) {
            $status = (string) ($row['visit_status'] ?? '');
            $key    = self::VISIT_STATUS_MAP[$status] ?? null;
            if ($key !== null) {
                $counts[$key]++;
            }
        }

        return $counts;
    }

    /**
     * 活动筛选基底查询（活动 id / 分舞台 / 起止日期；不过滤 signup_enabled）。
     *
     * @return \NotORM_Result
     */
    private function filteredActivityQuery(ActivityStatsQuery $query)
    {
        $result = DI()->notorm->activity;

        if ($query->activityId !== null) {
            $result = $result->where('activity_id', $query->activityId);
        }
        if ($query->stageId !== null) {
            $result = $result->where('stage_id', $query->stageId);
        }
        if ($query->dateFrom !== null) {
            $result = $result->where('activity_date >= ?', $query->dateFrom);
        }
        if ($query->dateTo !== null) {
            $result = $result->where('activity_date <= ?', $query->dateTo);
        }

        return $result;
    }

    /**
     * 报名数（hc_activity_signup status=1，限定 $activityIds）。空 id 集返回 0。
     *
     * @param int[] $activityIds
     */
    private function countSignups(array $activityIds): int
    {
        if ($activityIds === array()) {
            return 0;
        }

        return (int) DI()->notorm->activity_signup
            ->where('activity_id', $activityIds)
            ->where('status', 1)
            ->count('*');
    }

    /**
     * 指定表在 $activityIds 范围内的行数（按 activity_id 关联）。空 id 集返回 0。
     *
     * @param string $table       NotORM 表名（speaker / agenda）
     * @param int[]  $activityIds  活动 id 集
     */
    private function countByActivityIds(string $table, array $activityIds): int
    {
        if ($activityIds === array()) {
            return 0;
        }

        return (int) DI()->notorm->$table
            ->where('activity_id', $activityIds)
            ->count('*');
    }

    /**
     * 按 activity_id 归并计数（一次 IN 查询遍历归并，供逐活动明细列，避免 N+1）。
     *
     * @param string   $table        NotORM 表名（activity_signup / speaker / agenda）
     * @param int[]    $activityIds   活动 id 集
     * @param int|null $statusFilter  status 过滤值（null=不过滤；activity_signup 传 1 取有效报名）
     * @return array<int, int> activity_id => 计数
     */
    private function groupCountByActivity(string $table, array $activityIds, ?int $statusFilter): array
    {
        if ($activityIds === array()) {
            return array();
        }

        $result = DI()->notorm->$table
            ->select('activity_id')
            ->where('activity_id', $activityIds);
        if ($statusFilter !== null) {
            $result = $result->where('status', $statusFilter);
        }

        $counts = array();
        foreach ($result as $row) {
            $aid = (int) ($row['activity_id'] ?? 0);
            if ($aid > 0) {
                $counts[$aid] = ($counts[$aid] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /** 把 JSON 列解码为 PHP 数组（{zh,en}），非数组归一为空数组（同 ActivityModel 口径）。 */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : array();
        }

        return array();
    }

    /** null / 空白归一为 null，否则原样字符串（活动日期可空）。 */
    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);

        return $str === '' ? null : $str;
    }
}
