<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\ActivityDetailService;

use function PhalApi\DI;

/**
 * 活动详情接口（读取 · 活动域 · US-031）
 *
 * service=App.Activity_Detail.index → \App\Api\Activity\Detail::index（前端 service：GET /activity/detail?id=）
 *
 * 公开接口（游客可浏览活动详情）：业务规则下沉纯类 {@see ActivityDetailService}，本接口仅负责传输层
 * （取参 / 注入当前用户 id 以派生 user_signup_status）。返回前端 `ActivityDetail` 契约
 * （camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * 进入详情即累计浏览量 PV（前台不展示，FR-12）；活动不存在 / 已关闭 → ret=404。
 *
 * ⚠️ REST 路径（/activity/detail）→ service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Detail extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'index' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 活动详情（前端 ActivityDetail）。
     *
     * @return array<string, mixed>
     */
    public function index(): array
    {
        return $this->service()->detail(
            trim((string) $this->id),
            $this->currentUserId(),
        );
    }

    private function service(): ActivityDetailService
    {
        return new ActivityDetailService(DI()->activityRepository);
    }
}
