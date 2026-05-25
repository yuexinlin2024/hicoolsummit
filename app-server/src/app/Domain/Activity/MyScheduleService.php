<?php

declare(strict_types=1);

namespace App\Domain\Activity;

/**
 * 我的日程读取服务（US-032 / US-034）
 *
 * 业务规则下沉的纯类。组装前端 `MyScheduleResult` 契约：{visible, days: ScheduleDay[]}。
 *
 * 「我的日程 = 用户已报名（signed/ended）的活动」：直接【复用】{@see ScheduleService}（同一日聚合 + Day 文案
 * + 三层状态派生口径），再按 userSignupStatus 过滤掉未报名活动、丢弃空日，保持与前端 myScheduleMock 完全一致
 * （保留各日原始 Day 文案，不重新编号）。无需新增仓储读方法。
 *
 * visible = 后台『我的日程显示开关』（原始 PRD §3.3.2，默认开启）：当前后台 CMS 开关尚未落库
 * （并入 admin 配置 story），故默认 true；开关接入后在此读取覆盖即可（契约不变）。
 */
final class MyScheduleService
{
    public function __construct(
        private readonly ScheduleService $scheduleService,
    ) {
    }

    /**
     * 我的日程（前端 MyScheduleResult）。
     *
     * @param int $userId 当前用户 id（受限接口已保证 >0；游客防御性返回空日程）
     * @return array{visible: bool, days: array<int, array<string, mixed>>}
     */
    public function mySchedule(int $userId): array
    {
        if ($userId <= 0) {
            return array('visible' => true, 'days' => array());
        }

        $days = array();
        foreach ($this->scheduleService->schedule(null, null, $userId) as $day) {
            $signed = array_values(array_filter(
                $day['activities'],
                static fn (array $activity): bool => ($activity['userSignupStatus'] ?? 'not_signed') !== 'not_signed',
            ));
            if ($signed === array()) {
                continue; // 当日无已报名活动 → 不展示该日（与前端 myScheduleMock 一致）。
            }

            $days[] = array(
                'date'       => $day['date'],
                'label'      => $day['label'],
                'activities' => $signed,
            );
        }

        return array('visible' => true, 'days' => $days);
    }
}
