<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\MyScheduleService;
use App\Domain\Activity\ScheduleService;

use function PhalApi\DI;

/**
 * 我的日程接口（读取 · 活动域 · US-032 / US-034）
 *
 * service=App.Activity_MySchedule.index → \App\Api\Activity\MySchedule::index（前端 service：GET /activity/my-schedule）
 *
 * 受限接口（loginRequired()=true）：我的日程为本人数据，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则下沉纯类 {@see MyScheduleService}（复用 {@see ScheduleService} 日聚合 + 过滤已报名），本接口仅负责传输层。
 * 返回前端 `MyScheduleResult` 契约：{visible, days: ScheduleDay[]}（可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * ⚠️ REST 路径（/activity/my-schedule）→ service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class MySchedule extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 我的日程（前端 MyScheduleResult）。
     *
     * @return array{visible: bool, days: array<int, array<string, mixed>>}
     */
    public function index(): array
    {
        return $this->service()->mySchedule($this->currentUserId());
    }

    private function service(): MyScheduleService
    {
        return new MyScheduleService(new ScheduleService(DI()->activityRepository));
    }
}
