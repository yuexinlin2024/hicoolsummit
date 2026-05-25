<?php

declare(strict_types=1);

namespace App\Api\Exhibitor;

use App\Common\BaseApi;
use App\Domain\Exhibitor\ExhibitorService;

use function PhalApi\DI;

/**
 * 展商现场活动管理接口（受限 · 展商账号 · US-059）
 *
 * service=App.Exhibitor_ExhibitorActivity.myList → 前端 service：GET  /exhibitor/my-activities
 * service=App.Exhibitor_ExhibitorActivity.detail → 前端 service：GET  /exhibitor/activity/detail
 * service=App.Exhibitor_ExhibitorActivity.create → 前端 service：POST /exhibitor/activity/create
 * service=App.Exhibitor_ExhibitorActivity.update → 前端 service：POST /exhibitor/activity/update
 * service=App.Exhibitor_ExhibitorActivity.toggle → 前端 service：POST /exhibitor/activity/toggle
 * service=App.Exhibitor_ExhibitorActivity.delete → 前端 service：POST /exhibitor/activity/delete
 *
 * 受限接口（loginRequired()=true）：未登录由鉴权中间件返回 401；各动作再经
 * {@see \App\Common\Auth\PermissionGuard::requireExhibitorManage()} 校验【展商权限 + 已绑定展商主体】
 * （角色不足 / 未绑定主体返回 403）。一账号至多绑定一展商主体，管理操作不跨主体（FR-24，AC#2）。
 *
 * 业务规则下沉纯类 {@see ExhibitorService}：归属校验、状态派生（pending/open/closed/rejected）、
 * 新建/编辑进审核、仅已审核可启停、仅待审核/驳回可删除。本接口仅负责传输层（取参 + 绑定态注入）。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径，不在本 story 收口范围。
 */
class ExhibitorActivity extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        $activityInput = array(
            'title'     => array('name' => 'title', 'type' => 'string', 'require' => true),
            'summary'   => array('name' => 'summary', 'type' => 'string', 'default' => ''),
            'cover'     => array('name' => 'cover', 'type' => 'string', 'default' => ''),
            'startTime' => array('name' => 'startTime', 'type' => 'string', 'require' => true),
            'endTime'   => array('name' => 'endTime', 'type' => 'string', 'require' => true),
            'enabled'   => array('name' => 'enabled', 'type' => 'boolean', 'default' => false),
        );

        return array(
            'myList' => array(),
            'detail' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'require' => true),
            ),
            'create' => $activityInput,
            'update' => array_merge(
                array('id' => array('name' => 'id', 'type' => 'string', 'require' => true)),
                $activityInput,
            ),
            'toggle' => array(
                'id'   => array('name' => 'id', 'type' => 'string', 'require' => true),
                'open' => array('name' => 'open', 'type' => 'boolean', 'require' => true),
            ),
            'delete' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'require' => true),
            ),
        );
    }

    /**
     * 当前展商名下【全部状态】现场活动列表（前端 ExhibitorActivity[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function myList(): array
    {
        $service = $this->service();
        $exhibitor = $this->requireManagedExhibitor($service);

        return $service->myActivities($exhibitor);
    }

    /**
     * 当前展商名下单条活动（编辑回填）；不存在或不属于本主体 → 404。
     *
     * @return array<string, mixed>
     */
    public function detail(): array
    {
        $service = $this->service();
        $exhibitor = $this->requireManagedExhibitor($service);

        return $service->myActivity($exhibitor, (int) trim((string) $this->id));
    }

    /**
     * 新建现场活动（进待审核）。归属当前展商主体，客户端不传 exhibitorId，不可转移。
     *
     * @return array<string, mixed>
     */
    public function create(): array
    {
        $service = $this->service();
        $exhibitor = $this->requireManagedExhibitor($service);

        return $service->createActivity($exhibitor, $this->currentUserId(), $this->activityInput());
    }

    /**
     * 编辑现场活动（保存后重新进入审核）；仅本主体活动。
     *
     * @return array<string, mixed>
     */
    public function update(): array
    {
        $service = $this->service();
        $exhibitor = $this->requireManagedExhibitor($service);

        return $service->updateActivity($exhibitor, (int) trim((string) $this->id), $this->activityInput());
    }

    /**
     * 启停现场活动（仅已通过审核的活动可启停 open ↔ closed）。
     *
     * @return array{status: string}
     */
    public function toggle(): array
    {
        $service = $this->service();
        $exhibitor = $this->requireManagedExhibitor($service);

        return $service->toggleActivity($exhibitor, (int) trim((string) $this->id), (bool) $this->open);
    }

    /**
     * 删除现场活动（仅待审核 / 审核驳回可删除）。
     *
     * @return array{success: bool}
     */
    public function delete(): array
    {
        $service = $this->service();
        $exhibitor = $this->requireManagedExhibitor($service);

        return $service->deleteActivity($exhibitor, (int) trim((string) $this->id));
    }

    /**
     * 解析当前用户绑定的展商主体并校验展商管理权限。
     *
     * 未登录 401（鉴权中间件已拦）/ 角色不足 403 / 未绑定主体 403（requireExhibitorManage）。
     * 校验通过后必为已绑定主体的展商行。
     *
     * @return array<string, mixed>
     */
    private function requireManagedExhibitor(ExhibitorService $service): array
    {
        $exhibitor = $service->boundExhibitor($this->currentUserId());
        $this->access($exhibitor !== null)->requireExhibitorManage();

        // requireExhibitorManage 通过即已绑定主体；?? array() 仅为满足返回类型（理论不达）。
        return $exhibitor ?? array();
    }

    /**
     * 组装前端 ExhibitorActivityInput（含现场图片数组，单独从请求读取）。
     *
     * @return array<string, mixed>
     */
    private function activityInput(): array
    {
        $images = DI()->request->get('images', array());

        return array(
            'title'     => (string) $this->title,
            'summary'   => (string) $this->summary,
            'cover'     => (string) $this->cover,
            'startTime' => (string) $this->startTime,
            'endTime'   => (string) $this->endTime,
            'enabled'   => (bool) $this->enabled,
            'images'    => is_array($images) ? $images : array(),
        );
    }

    private function service(): ExhibitorService
    {
        return new ExhibitorService(DI()->exhibitorRepository, DI()->favoriteRepository);
    }
}
