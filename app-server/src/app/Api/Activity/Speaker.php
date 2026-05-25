<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\SpeakerManageService;

use function PhalApi\DI;

/**
 * 活动嘉宾管理接口（活动域 · US-074 / 嘉宾列表与编辑页 US-078）
 *
 * service=App.Activity_Speaker.index    → \App\Api\Activity\Speaker::index    （前端 service：GET  /activity/speakers?activityId=）
 * service=App.Activity_Speaker.editable → \App\Api\Activity\Speaker::editable （前端 service：GET  /activity/speaker/editable?id=）
 * service=App.Activity_Speaker.create   → \App\Api\Activity\Speaker::create   （前端 service：POST /activity/speaker/create）
 * service=App.Activity_Speaker.update   → \App\Api\Activity\Speaker::update   （前端 service：POST /activity/speaker/update）
 * service=App.Activity_Speaker.delete   → \App\Api\Activity\Speaker::delete   （前端 service：POST /activity/speaker/delete）
 * service=App.Activity_Speaker.reorder  → \App\Api\Activity\Speaker::reorder  （前端 service：POST /activity/speaker/reorder）
 *
 * 受限接口（loginRequired()=true）：嘉宾管理为活动负责人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 归属校验等业务规则下沉纯类 {@see SpeakerManageService}（活动负责人 hc_activity_owner，非角色），本接口仅负责传输层。
 *
 * index 返回 ManagedSpeaker[]（非负责人 → 空数组门控）；editable 返回 ManagedSpeaker（不存在 404 / 非负责人 403）；
 * create/update 返回 {id}；delete 返回 {deleted}；reorder 返回 {success}。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Speaker extends BaseApi
{
    /** 嘉宾新增/编辑表单键（前端 SpeakerEditInput）。 */
    private const FORM_KEYS = array('avatar', 'name', 'company', 'title', 'phone', 'email', 'topic', 'bio', 'sortWeight');

    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        $form = array(
            'avatar'     => array('name' => 'avatar', 'type' => 'string', 'default' => ''),
            'name'       => array('name' => 'name', 'type' => 'string', 'default' => ''),
            'company'    => array('name' => 'company', 'type' => 'string', 'default' => ''),
            'title'      => array('name' => 'title', 'type' => 'string', 'default' => ''),
            'phone'      => array('name' => 'phone', 'type' => 'string', 'default' => ''),
            'email'      => array('name' => 'email', 'type' => 'string', 'default' => ''),
            'topic'      => array('name' => 'topic', 'type' => 'string', 'default' => ''),
            'bio'        => array('name' => 'bio', 'type' => 'string', 'default' => ''),
            'sortWeight' => array('name' => 'sortWeight', 'type' => 'int', 'default' => 0),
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
            'reorder' => array(
                'activityId' => array('name' => 'activityId', 'type' => 'string', 'default' => ''),
                'orderedIds' => array('name' => 'orderedIds', 'type' => 'array', 'default' => array()),
            ),
        );
    }

    /**
     * 当前活动嘉宾列表（前端 ManagedSpeaker[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function index(): array
    {
        return $this->service()->list(trim((string) $this->activityId), $this->currentUserId());
    }

    /**
     * 可编辑嘉宾回填（前端 ManagedSpeaker）。
     *
     * @return array<string, mixed>
     */
    public function editable(): array
    {
        return $this->service()->editable(trim((string) $this->id), $this->currentUserId());
    }

    /**
     * 新增嘉宾。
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
     * 编辑嘉宾。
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
     * 删除嘉宾。
     *
     * @return array{deleted: bool}
     */
    public function delete(): array
    {
        return $this->service()->delete(trim((string) $this->id), $this->currentUserId());
    }

    /**
     * 嘉宾拖动排序持久化。
     *
     * @return array{success: bool}
     */
    public function reorder(): array
    {
        $ordered = is_array($this->orderedIds) ? $this->orderedIds : array();

        return $this->service()->reorder(
            trim((string) $this->activityId),
            $ordered,
            $this->currentUserId(),
        );
    }

    /**
     * 从请求构建嘉宾表单（前端 SpeakerEditInput）。
     *
     * @return array<string, mixed>
     */
    private function buildForm(): array
    {
        $form = array();
        foreach (self::FORM_KEYS as $key) {
            $form[$key] = $this->$key ?? '';
        }

        return $form;
    }

    private function service(): SpeakerManageService
    {
        return new SpeakerManageService(DI()->activityRepository);
    }
}
