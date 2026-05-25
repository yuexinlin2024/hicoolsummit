<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Domain\Admin\AdminMenu;
use App\Domain\Invite\InviteAdminService;

use function PhalApi\DI;

/**
 * 后台观众邀请管理接口（内部员工账号关联写 + 邀请记录全量查询 / 导出 · US-110 / admin US-095/096）
 *
 * service=App.Admin_Invite.staffRelations    → ::staffRelations    （GET  /admin/invite/staff-relations）
 * service=App.Admin_Invite.staffRelation     → ::staffRelation     （GET  /admin/invite/staff-relation）
 * service=App.Admin_Invite.saveStaffRelation → ::saveStaffRelation （POST /admin/invite/staff-relation/save）
 * service=App.Admin_Invite.records           → ::records           （GET  /admin/invite/records）
 * service=App.Admin_Invite.export            → ::export            （GET  /admin/invite/records/export）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）；后台 RBAC 经 {@see BaseAdminApi::adminGuard()}
 * 按【观众邀请菜单（{@see AdminMenu::INVITE}）的 view/relate/export 按钮】校验：
 *   读（关联列表 / 详情 / 邀请记录全量）→ view、员工账号关联写 → relate、邀请记录导出 → export；越权抛 401/403。
 * 业务规则（必填 / 格式 / 唯一性）下沉纯类 {@see InviteAdminService}，本接口仅负责传输层 + 鉴权。
 *
 * ⚠️ 与 C 端邀请接口（{@see \App\Api\Invite\Invite}，service=App.Invite_Invite.*）命名空间不同（Admin vs Invite），
 * 无路由冲突；C 端为本人操作（loginRequired），后台为运营管理（adminGuard）。
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Invite extends BaseAdminApi
{
    public function getRules(): array
    {
        $recordFilterRules = array(
            'successFrom'     => array('name' => 'successFrom', 'type' => 'string', 'default' => ''),
            'successTo'       => array('name' => 'successTo', 'type' => 'string', 'default' => ''),
            'dateFrom'        => array('name' => 'dateFrom', 'type' => 'string', 'default' => ''),
            'dateTo'          => array('name' => 'dateTo', 'type' => 'string', 'default' => ''),
            'inviterUserId'   => array('name' => 'inviterUserId', 'type' => 'string', 'default' => ''),
            'isInternalStaff' => array('name' => 'isInternalStaff', 'type' => 'string', 'default' => ''),
            'staffName'       => array('name' => 'staffName', 'type' => 'string', 'default' => ''),
            'department'      => array('name' => 'department', 'type' => 'string', 'default' => ''),
            'pageType'        => array('name' => 'pageType', 'type' => 'string', 'default' => ''),
            'lang'            => array('name' => 'lang', 'type' => 'string', 'default' => ''),
            'visitStatus'     => array('name' => 'visitStatus', 'type' => 'string', 'default' => ''),
        );

        return array(
            'staffRelations' => array(
                'name'       => array('name' => 'name', 'type' => 'string', 'default' => ''),
                'department' => array('name' => 'department', 'type' => 'string', 'default' => ''),
                'mobile'     => array('name' => 'mobile', 'type' => 'string', 'default' => ''),
                'status'     => array('name' => 'status', 'type' => 'string', 'default' => ''),
            ),
            'staffRelation'     => array('id' => array('name' => 'id', 'type' => 'string', 'default' => '')),
            'saveStaffRelation' => array(
                'id'         => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'staffName'  => array('name' => 'staffName', 'type' => 'string', 'default' => ''),
                'department' => array('name' => 'department', 'type' => 'string', 'default' => ''),
                'staffNo'    => array('name' => 'staffNo', 'type' => 'string', 'default' => ''),
                'mobile'     => array('name' => 'mobile', 'type' => 'string', 'default' => ''),
                'userId'     => array('name' => 'userId', 'type' => 'string', 'default' => ''),
                'status'     => array('name' => 'status', 'type' => 'string', 'default' => '1'),
                'remark'     => array('name' => 'remark', 'type' => 'string', 'default' => ''),
            ),
            'records' => $recordFilterRules,
            'export'  => $recordFilterRules,
        );
    }

    // ───────────────────────── 内部员工账号关联 ─────────────────────────

    /**
     * 内部员工账号关联列表（按筛选，含禁用项）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function staffRelations(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::INVITE, AdminMenu::VIEW);

        return $this->service()->listStaffRelations(array(
            'name'       => $this->name,
            'department' => $this->department,
            'mobile'     => $this->mobile,
            'status'     => $this->status,
        ));
    }

    /**
     * 单条内部员工账号关联详情（编辑表单预填）。
     *
     * @return array<string, mixed>
     */
    public function staffRelation(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::INVITE, AdminMenu::VIEW);

        return $this->service()->getStaffRelation(trim((string) $this->id));
    }

    /**
     * 保存内部员工账号关联（空 id → 新增 / 非空 id → 更新）。
     *
     * @return array{id: string}
     */
    public function saveStaffRelation(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::INVITE, AdminMenu::RELATE);

        return $this->service()->saveStaffRelation(trim((string) $this->id), array(
            'staffName'  => $this->staffName,
            'department' => $this->department,
            'staffNo'    => $this->staffNo,
            'mobile'     => $this->mobile,
            'userId'     => $this->userId,
            'status'     => $this->status,
            'remark'     => $this->remark,
        ));
    }

    // ───────────────────────── 邀请记录全量查询 / 导出 ─────────────────────────

    /**
     * 邀请记录全量列表（按筛选，不受单邀请人限制）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function records(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::INVITE, AdminMenu::VIEW);

        return $this->service()->listInviteRecords($this->recordFilters());
    }

    /**
     * 按筛选导出邀请记录（返回 columns + rows + total，格式无关）。
     *
     * @return array{columns: array<int, array{key: string, label: array{zh: string, en: string}}>, rows: array<int, array<string, mixed>>, total: int}
     */
    public function export(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::INVITE, AdminMenu::EXPORT);

        return $this->service()->exportInviteRecords($this->recordFilters());
    }

    /**
     * 邀请记录筛选入参（records / export 共用）。
     *
     * @return array<string, mixed>
     */
    private function recordFilters(): array
    {
        return array(
            'successFrom'     => $this->successFrom,
            'successTo'       => $this->successTo,
            'dateFrom'        => $this->dateFrom,
            'dateTo'          => $this->dateTo,
            'inviterUserId'   => $this->inviterUserId,
            'isInternalStaff' => $this->isInternalStaff,
            'staffName'       => $this->staffName,
            'department'      => $this->department,
            'pageType'        => $this->pageType,
            'lang'            => $this->lang,
            'visitStatus'     => $this->visitStatus,
        );
    }

    private function service(): InviteAdminService
    {
        return new InviteAdminService(DI()->inviteAdminRepository);
    }
}
