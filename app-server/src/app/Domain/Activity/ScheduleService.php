<?php

declare(strict_types=1);

namespace App\Domain\Activity;

/**
 * 日程读取服务（US-030）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - stages()  ：已启用分舞台列表（前端 Stage[]，按 sort_order 升序，仓储已过滤/排序）。
 *  - schedule()：日程「按日聚合」列表（前端 ScheduleDay[]）——日期列表 + 每日活动列表，
 *                可选按日期 / 分舞台过滤。每条活动派生 register_count（前台人数 = 基数 + 报名数）
 *                与 user_signup_status（当前用户报名态），三层状态独立不混用。
 *
 * 三层状态【独立判断】（AC#2）：
 *  - signup_status / live_status 为活动列，原样透传（presenter）。
 *  - user_signup_status 由「是否已报名」+ 活动 live_status 在此派生（不存列）：
 *      未报名 → not_signed；已报名且活动直播已结束 → ended；已报名且未结束 → signed。
 *    （游客 userId<=0 一律 not_signed；只有已报名者才会进入「我的日程」US-034。）
 */
final class ScheduleService
{
    /** 英文月份缩写（生成日期 Tab 文案用，对齐前端 mock「Day N · Aug 18」）。 */
    private const EN_MONTHS = array(
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
    );

    public function __construct(
        private readonly ActivityRepository $repository,
    ) {
    }

    /**
     * 已启用分舞台列表（前端 Stage[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function stages(): array
    {
        $stages = array();
        foreach ($this->repository->listEnabledStages() as $row) {
            $stages[] = ActivityPresenter::stage($row);
        }

        return $stages;
    }

    /**
     * 已启用议程分类库（前端 AgendaCategory[]，按 sort_order 升序，仓储已过滤/排序）。
     *
     * 供日程 / 活动详情筛选与活动管理议程编辑（US-074/079）的「议程分类库中单选」下拉复用（AC#3）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function agendaCategories(): array
    {
        $categories = array();
        foreach ($this->repository->listAgendaCategories() as $row) {
            $categories[] = ActivityPresenter::agendaCategory($row);
        }

        return $categories;
    }

    /**
     * 日程按日聚合列表（前端 ScheduleDay[]）。
     *
     * @param string|null $date    日期过滤 YYYY-MM-DD（null=不限）
     * @param string|null $stageId 分舞台过滤（null/空=不限）
     * @param int         $userId  当前用户 id（游客传 0；用于派生 user_signup_status）
     * @return array<int, array{date: string, label: array{zh: string, en: string}, activities: array<int, array<string, mixed>>}>
     */
    public function schedule(?string $date, ?string $stageId, int $userId): array
    {
        $dateFilter  = ($date !== null && trim($date) !== '') ? trim($date) : null;
        $stageFilter = $this->normalizeStageId($stageId);

        $rows = $this->repository->listActivities($dateFilter, $stageFilter);
        if ($rows === array()) {
            return array();
        }

        $activityIds = array();
        foreach ($rows as $row) {
            $activityIds[] = (int) ($row['activity_id'] ?? 0);
        }

        $counts    = $this->repository->signupCounts($activityIds);
        $signedSet = array();
        foreach ($this->repository->signedActivityIds($userId, $activityIds) as $signedId) {
            $signedSet[(int) $signedId] = true;
        }

        // 按日期分组（保留仓储的 date、start_time 升序：插入顺序即时序）。
        $byDate = array();
        foreach ($rows as $row) {
            $activityId = (int) ($row['activity_id'] ?? 0);
            $rowDate    = (string) ($row['activity_date'] ?? '');

            $registerCount    = (int) ($counts[$activityId] ?? 0);
            $userSignupStatus = $this->deriveUserSignupStatus(
                isset($signedSet[$activityId]),
                (string) ($row['live_status'] ?? 'not_started'),
            );

            $byDate[$rowDate] ??= array();
            $byDate[$rowDate][] = ActivityPresenter::activity($row, $registerCount, $userSignupStatus);
        }

        // 日期升序，分配 Day 序号生成 Tab 文案。
        $dates = array_keys($byDate);
        sort($dates, SORT_STRING);

        $days = array();
        $index = 1;
        foreach ($dates as $dayDate) {
            $days[] = array(
                'date'       => $dayDate,
                'label'      => $this->dayLabel($dayDate, $index),
                'activities' => $byDate[$dayDate],
            );
            $index++;
        }

        return $days;
    }

    /**
     * 派生当前用户报名状态。
     *
     * @param bool   $signed     当前用户是否已对该活动有效报名
     * @param string $liveStatus 活动直播状态（not_started/living/ended）
     * @return string not_signed | signed | ended
     */
    private function deriveUserSignupStatus(bool $signed, string $liveStatus): string
    {
        if (!$signed) {
            return 'not_signed';
        }

        return $liveStatus === 'ended' ? 'ended' : 'signed';
    }

    /**
     * 日期 Tab 文案 {zh,en}：zh「Day N · M月D日」/ en「Day N · Mon D」（对齐前端 mock）。
     * 日期非 YYYY-MM-DD 时回退为「Day N」+ 原始日期串，避免抛错。
     *
     * @return array{zh: string, en: string}
     */
    private function dayLabel(string $date, int $index): array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            $fallback = $date !== '' ? ("Day {$index} · {$date}") : "Day {$index}";

            return array('zh' => $fallback, 'en' => $fallback);
        }

        $month = (int) $m[2];
        $day   = (int) $m[3];
        $enMonth = self::EN_MONTHS[$month] ?? $m[2];

        return array(
            'zh' => "Day {$index} · {$month}月{$day}日",
            'en' => "Day {$index} · {$enMonth} {$day}",
        );
    }

    /**
     * 分舞台过滤归一：null / 空 / 非正整数 → null（不限）。
     */
    private function normalizeStageId(?string $stageId): ?int
    {
        if ($stageId === null) {
            return null;
        }
        $trimmed = trim($stageId);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }
}
