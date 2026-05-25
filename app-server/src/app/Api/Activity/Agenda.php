<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\AgendaManageService;

use function PhalApi\DI;

/**
 * 活动议程管理接口（活动域 · US-074 / 议程列表与编辑页 US-079）
 *
 * service=App.Activity_Agenda.index    → \App\Api\Activity\Agenda::index    （前端 service：GET  /activity/agendas?activityId=）
 * service=App.Activity_Agenda.editable → \App\Api\Activity\Agenda::editable （前端 service：GET  /activity/agenda/editable?id=）
 * service=App.Activity_Agenda.create   → \App\Api\Activity\Agenda::create   （前端 service：POST /activity/agenda/create）
 * service=App.Activity_Agenda.update   → \App\Api\Activity\Agenda::update   （前端 service：POST /activity/agenda/update）
 * service=App.Activity_Agenda.delete   → \App\Api\Activity\Agenda::delete   （前端 service：POST /activity/agenda/delete）
 *
 * 受限接口（loginRequired()=true）：议程管理为活动负责人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 归属校验等业务规则下沉纯类 {@see AgendaManageService}（活动负责人 hc_activity_owner，非角色），本接口仅负责传输层。
 *
 * index 返回 ManagedAgenda[]（非负责人 → 空数组门控）；editable 返回 ManagedAgenda（不存在 404 / 非负责人 403）；
 * create/update 返回 {id}；delete 返回 {deleted}。议程无拖动排序（恒按 startTime，区别嘉宾）。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Agenda extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        $form = array(
            'categoryId'  => array('name' => 'categoryId', 'type' => 'string', 'default' => ''),
            'title'       => array('name' => 'title', 'type' => 'string', 'default' => ''),
            'startTime'   => array('name' => 'startTime', 'type' => 'string', 'default' => ''),
            'endTime'     => array('name' => 'endTime', 'type' => 'string', 'default' => ''),
            'speakerIds'  => array('name' => 'speakerIds', 'type' => 'array', 'default' => array()),
            'description' => array('name' => 'description', 'type' => 'string', 'default' => ''),
            'bpUrl'       => array('name' => 'bpUrl', 'type' => 'string', 'default' => ''),
        );

        return array(
            'index' => array(
                'activityId' => array('name' => 'activityId', 'type' => 'string', 'default' => ''),
            ),
            'editable' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'default' => ''),
            ),
            'create' => array_merge(
                array('activityId' => array('name' => 'activityId', 'type' => 'string', 'default' => '')),
                $form,
            ),
            'update' => array_merge(
                array('id' => array('name' => 'id', 'type' => 'string', 'default' => '')),
                $form,
            ),
            'delete' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 当前活动议程列表（前端 ManagedAgenda[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function index(): array
    {
        return $this->service()->list(trim((string) $this->activityId), $this->currentUserId());
    }

    /**
     * 可编辑议程回填（前端 ManagedAgenda）。
     *
     * @return array<string, mixed>
     */
    public function editable(): array
    {
        return $this->service()->editable(trim((string) $this->id), $this->currentUserId());
    }

    /**
     * 新增议程。
     *
     * @return array{id: string}
     */
    public function create(): array
    {
        return $this->service()->create(
            trim((string) $this->activityId),
            $this->buildForm(),
            $this->currentUserId(),
        );
    }

    /**
     * 编辑议程。
     *
     * @return array{id: string}
     */
    public function update(): array
    {
        return $this->service()->update(
            trim((string) $this->id),
            $this->buildForm(),
            $this->currentUserId(),
        );
    }

    /**
     * 删除议程。
     *
     * @return array{deleted: bool}
     */
    public function delete(): array
    {
        return $this->service()->delete(trim((string) $this->id), $this->currentUserId());
    }

    /**
     * 从请求构建议程表单（前端 AgendaEditInput）。
     *
     * @return array<string, mixed>
     */
    private function buildForm(): array
    {
        return array(
            'categoryId'  => $this->categoryId,
            'title'       => $this->title,
            'startTime'   => $this->startTime,
            'endTime'     => $this->endTime,
            'speakerIds'  => is_array($this->speakerIds) ? $this->speakerIds : array(),
            'description' => $this->description,
            'bpUrl'       => $this->bpUrl,
        );
    }

    private function service(): AgendaManageService
    {
        return new AgendaManageService(DI()->activityRepository);
    }
}
