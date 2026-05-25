<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\ActivityEditService;
use App\Domain\Activity\ManagedActivityService;

use function PhalApi\DI;

/**
 * 活动管理首页接口（活动域 · US-073 读概览 / US-074 报名开关）
 *
 * service=App.Activity_Managed.index  → \App\Api\Activity\Managed::index  （前端 service：GET  /activity/managed?id=）
 * service=App.Activity_Managed.toggle → \App\Api\Activity\Managed::toggle （前端 service：POST /activity/managed/toggle）
 *
 * 受限接口（loginRequired()=true）：管理首页为运营 / 负责人数据，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则下沉纯类：读概览 {@see ManagedActivityService}（AC 见 US-073），报名开关 {@see ActivityEditService::toggleOpen}
 * （归属校验后写 signup_enabled，US-076）。本接口仅负责传输层。
 *
 * index 返回前端 `ManagedActivity | null`（非负责人 / 无负责活动返回 null 门控态）；toggle 返回 {open}。
 *
 * ⚠️ REST 路径（/activity/managed、/activity/managed/toggle）→ service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Managed extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'index' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'default' => ''),
            ),
            'toggle' => array(
                'id'   => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'open' => array('name' => 'open', 'type' => 'boolean', 'default' => true),
            ),
        );
    }

    /**
     * 当前用户的受管活动（前端 ManagedActivity），非负责人 / 无负责活动返回 null。
     *
     * @return array<string, mixed>|null
     */
    public function index(): ?array
    {
        return (new ManagedActivityService(DI()->activityRepository))->managedActivity(
            trim((string) $this->id),
            $this->currentUserId(),
        );
    }

    /**
     * 活动开启/关闭（报名开关 US-076）。关闭后观众无法查看和报名。
     *
     * @return array{open: bool}
     */
    public function toggle(): array
    {
        return (new ActivityEditService(DI()->activityRepository))->toggleOpen(
            trim((string) $this->id),
            (bool) $this->open,
            $this->currentUserId(),
        );
    }
}
