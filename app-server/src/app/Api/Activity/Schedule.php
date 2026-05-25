<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\ScheduleService;

use function PhalApi\DI;

/**
 * 日程接口（读取 · 活动域 · US-030）
 *
 * service=App.Activity_Schedule.stages           → \App\Api\Activity\Schedule::stages           （前端 service：GET /activity/stages）
 * service=App.Activity_Schedule.agendaCategories  → \App\Api\Activity\Schedule::agendaCategories  （前端 service：GET /activity/agenda-categories）
 * service=App.Activity_Schedule.index             → \App\Api\Activity\Schedule::index            （前端 service：GET /activity/schedule）
 *
 * 公开接口（游客可浏览日程）：业务规则下沉纯类 {@see ScheduleService}，本接口仅负责传输层
 * （取参 / 注入当前用户 id 以派生 user_signup_status）。返回前端 `Stage[]` / `ScheduleDay[]` 契约
 * （camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * 当前用户 user_signup_status：登录用户由其有效报名记录派生（signed/ended），游客（userId=0）一律 not_signed。
 *
 * ⚠️ REST 路径（/activity/stages、/activity/schedule）→ service 的映射由部署层（Nginx 重写）承载，
 *    与既有 auth/user/cms 接口同口径，不在本 story 收口范围。
 */
class Schedule extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'index' => array(
                'date'    => array('name' => 'date', 'type' => 'string', 'default' => ''),
                'stageId' => array('name' => 'stageId', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 已启用分舞台列表（前端 Stage[]，按 sortOrder 升序）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function stages(): array
    {
        return $this->service()->stages();
    }

    /**
     * 已启用议程分类库（前端 AgendaCategory[]，按 sortOrder 升序）。
     *
     * 公开读（议程分类为下拉字典）；供日程/详情筛选与活动管理议程编辑（US-074/079）复用。
     *
     * @return array<int, array<string, mixed>>
     */
    public function agendaCategories(): array
    {
        return $this->service()->agendaCategories();
    }

    /**
     * 日程按日聚合列表（前端 ScheduleDay[]）。
     *
     * 可选 date（YYYY-MM-DD）/ stageId 过滤；每日活动含三层状态与前台报名人数口径（基数 + 报名数）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function index(): array
    {
        $date    = trim((string) $this->date);
        $stageId = trim((string) $this->stageId);

        return $this->service()->schedule(
            $date !== '' ? $date : null,
            $stageId !== '' ? $stageId : null,
            $this->currentUserId(),
        );
    }

    private function service(): ScheduleService
    {
        return new ScheduleService(DI()->activityRepository);
    }
}
