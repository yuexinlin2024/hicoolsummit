<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\ActivityEditService;

use function PhalApi\DI;

/**
 * 活动编辑接口（活动域 · US-074 / 编辑活动页 US-077）
 *
 * service=App.Activity_Manage.ownerOptions → \App\Api\Activity\Manage::ownerOptions （前端 service：GET  /activity/owner-options）
 * service=App.Activity_Manage.editable     → \App\Api\Activity\Manage::editable     （前端 service：GET  /activity/editable?id=）
 * service=App.Activity_Manage.update       → \App\Api\Activity\Manage::update       （前端 service：POST /activity/update）
 *
 * 受限接口（loginRequired()=true）：活动编辑为负责人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 归属过滤 / 校验等业务规则下沉纯类 {@see ActivityEditService}（活动负责人 hc_activity_owner，非角色），本接口仅负责传输层。
 *
 * ownerOptions 返回 ActivityOwnerOption[]；editable 返回 EditableActivity（空 id → 新增空白模板，非本人负责活动抛 403）；
 * update 返回 {id}（空 id → 新增，否则归属校验后更新；负责人多选≥1、名称必填，违则 422）。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Manage extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'ownerOptions' => array(),
            'editable' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'default' => ''),
            ),
            'update' => array(
                'id'             => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'cover'          => array('name' => 'cover', 'type' => 'string', 'default' => ''),
                'stageId'        => array('name' => 'stageId', 'type' => 'string', 'default' => ''),
                'name'           => array('name' => 'name', 'type' => 'string', 'default' => ''),
                'ownerIds'       => array('name' => 'ownerIds', 'type' => 'array', 'default' => array()),
                'date'           => array('name' => 'date', 'type' => 'string', 'default' => ''),
                'startTime'      => array('name' => 'startTime', 'type' => 'string', 'default' => ''),
                'endTime'        => array('name' => 'endTime', 'type' => 'string', 'default' => ''),
                'location'       => array('name' => 'location', 'type' => 'string', 'default' => ''),
                'capacity'       => array('name' => 'capacity', 'type' => 'int', 'default' => 0),
                'frontBaseCount' => array('name' => 'frontBaseCount', 'type' => 'int', 'default' => 0),
                'intro'          => array('name' => 'intro', 'type' => 'string', 'default' => ''),
                'liveEnabled'    => array('name' => 'liveEnabled', 'type' => 'boolean', 'default' => false),
                'liveRoomId'     => array('name' => 'liveRoomId', 'type' => 'string', 'default' => ''),
                'replayEnabled'  => array('name' => 'replayEnabled', 'type' => 'boolean', 'default' => false),
                'replayUrl'      => array('name' => 'replayUrl', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 活动负责人候选用户列表（前端 ActivityOwnerOption[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function ownerOptions(): array
    {
        return $this->service()->ownerOptions();
    }

    /**
     * 可编辑活动回填（前端 EditableActivity）。
     *
     * @return array<string, mixed>
     */
    public function editable(): array
    {
        return $this->service()->editableActivity(
            trim((string) $this->id),
            $this->currentUserId(),
        );
    }

    /**
     * 保存活动（create / update）+ 重置负责人。
     *
     * @return array{id: string}
     */
    public function update(): array
    {
        return $this->service()->saveActivity(
            trim((string) $this->id),
            array(
                'cover'          => $this->cover,
                'stageId'        => $this->stageId,
                'name'           => $this->name,
                'ownerIds'       => $this->ownerIds,
                'date'           => $this->date,
                'startTime'      => $this->startTime,
                'endTime'        => $this->endTime,
                'location'       => $this->location,
                'capacity'       => $this->capacity,
                'frontBaseCount' => $this->frontBaseCount,
                'intro'          => $this->intro,
                'liveEnabled'    => $this->liveEnabled,
                'liveRoomId'     => $this->liveRoomId,
                'replayEnabled'  => $this->replayEnabled,
                'replayUrl'      => $this->replayUrl,
            ),
            $this->currentUserId(),
        );
    }

    private function service(): ActivityEditService
    {
        return new ActivityEditService(DI()->activityRepository);
    }
}
