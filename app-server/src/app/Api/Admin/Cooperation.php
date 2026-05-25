<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Domain\Admin\AdminMenu;
use App\Domain\Cooperation\CooperationAdminService;

use function PhalApi\DI;

/**
 * 后台合作申请管理接口（处理池 + 审核 / 分配 / 跟进 + 入口配置 · US-108 / admin US-092）
 *
 * service=App.Admin_Cooperation.applications → ::applications （GET  /admin/cooperation/applications）
 * service=App.Admin_Cooperation.application  → ::application  （GET  /admin/cooperation/application）
 * service=App.Admin_Cooperation.audit        → ::audit        （POST /admin/cooperation/audit）
 * service=App.Admin_Cooperation.assign       → ::assign       （POST /admin/cooperation/assign）
 * service=App.Admin_Cooperation.follow       → ::follow       （POST /admin/cooperation/follow）
 * service=App.Admin_Cooperation.entries      → ::entries      （GET  /admin/cooperation/entries）
 * service=App.Admin_Cooperation.saveEntry    → ::saveEntry    （POST /admin/cooperation/entry/save）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）；后台 RBAC 经 {@see BaseAdminApi::adminGuard()}
 * 按【合作申请菜单（{@see AdminMenu::COOPERATION}）的 view/audit/assign/save 按钮】校验：
 *   读 → view、审核状态写 / 记录跟进 → audit、分配跟进人 → assign、入口配置写 → save；越权抛 401/403。
 * 业务规则（决策状态机 / 必填 / 类型合法性）下沉纯类 {@see CooperationAdminService}，本接口仅负责传输层 + 鉴权。
 * 处理人 user_id 取当前登录运营（{@see \App\Common\BaseApi::currentUserId()}），不经请求传入。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Cooperation extends BaseAdminApi
{
    public function getRules(): array
    {
        $entrySaveRules = array(
            'type'        => array('name' => 'type', 'type' => 'string', 'default' => ''),
            'titleZh'     => array('name' => 'titleZh', 'type' => 'string', 'default' => ''),
            'titleEn'     => array('name' => 'titleEn', 'type' => 'string', 'default' => ''),
            'subtitleZh'  => array('name' => 'subtitleZh', 'type' => 'string', 'default' => ''),
            'subtitleEn'  => array('name' => 'subtitleEn', 'type' => 'string', 'default' => ''),
            'helpTextZh'  => array('name' => 'helpTextZh', 'type' => 'string', 'default' => ''),
            'helpTextEn'  => array('name' => 'helpTextEn', 'type' => 'string', 'default' => ''),
            'icon'        => array('name' => 'icon', 'type' => 'string', 'default' => ''),
            'link'        => array('name' => 'link', 'type' => 'string', 'default' => ''),
            'visible'     => array('name' => 'visible', 'type' => 'boolean', 'default' => true),
            'sortOrder'   => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
        );

        return array(
            'applications' => array(
                'applicationType' => array('name' => 'applicationType', 'type' => 'string', 'default' => ''),
                'status'          => array('name' => 'status', 'type' => 'string', 'default' => ''),
                'name'            => array('name' => 'name', 'type' => 'string', 'default' => ''),
                'mobile'          => array('name' => 'mobile', 'type' => 'string', 'default' => ''),
                'company'         => array('name' => 'company', 'type' => 'string', 'default' => ''),
                'assigneeUserId'  => array('name' => 'assigneeUserId', 'type' => 'string', 'default' => ''),
                'dateFrom'        => array('name' => 'dateFrom', 'type' => 'string', 'default' => ''),
                'dateTo'          => array('name' => 'dateTo', 'type' => 'string', 'default' => ''),
            ),
            'application' => array('id' => array('name' => 'id', 'type' => 'string', 'default' => '')),
            'audit'       => array(
                'id'       => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'decision' => array('name' => 'decision', 'type' => 'string', 'default' => ''),
                'reason'   => array('name' => 'reason', 'type' => 'string', 'default' => ''),
            ),
            'assign' => array(
                'id'             => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'assigneeUserId' => array('name' => 'assigneeUserId', 'type' => 'string', 'default' => ''),
            ),
            'follow' => array(
                'id'      => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'remark'  => array('name' => 'remark', 'type' => 'string', 'default' => ''),
                'contact' => array('name' => 'contact', 'type' => 'boolean', 'default' => false),
            ),
            'entries'   => array(),
            'saveEntry' => $entrySaveRules,
        );
    }

    // ───────────────────────── 申请处理池 ─────────────────────────

    /**
     * 合作申请列表（按筛选）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function applications(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::VIEW);

        return $this->service()->listApplications(array(
            'applicationType' => $this->applicationType,
            'status'          => $this->status,
            'name'            => $this->name,
            'mobile'          => $this->mobile,
            'company'         => $this->company,
            'assigneeUserId'  => $this->assigneeUserId,
            'dateFrom'        => $this->dateFrom,
            'dateTo'          => $this->dateTo,
        ));
    }

    /**
     * 单条合作申请详情（含时间线）。
     *
     * @return array<string, mixed>
     */
    public function application(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::VIEW);

        return $this->service()->getApplication(trim((string) $this->id));
    }

    /**
     * 审核状态写。
     *
     * @return array{id: string, status: string}
     */
    public function audit(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::AUDIT);

        return $this->service()->audit(
            trim((string) $this->id),
            (string) $this->decision,
            (string) $this->reason,
            $this->currentUserId(),
        );
    }

    /**
     * 分配跟进人。
     *
     * @return array{id: string, assigneeUserId: string}
     */
    public function assign(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::ASSIGN);

        return $this->service()->assign(
            trim((string) $this->id),
            trim((string) $this->assigneeUserId),
            $this->currentUserId(),
        );
    }

    /**
     * 记录备注 / 跟进记录（可选标记为联系，刷新首次 / 最近联系时间）。
     *
     * @return array{id: string}
     */
    public function follow(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::AUDIT);

        return $this->service()->follow(
            trim((string) $this->id),
            (string) $this->remark,
            (bool) $this->contact,
            $this->currentUserId(),
        );
    }

    // ───────────────────────── 入口配置 ─────────────────────────

    /**
     * 全部合作入口配置（含隐藏项）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function entries(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::VIEW);

        return $this->service()->listEntries();
    }

    /**
     * 保存合作入口配置（按 type/entry_key upsert）。
     *
     * @return array{id: string, type: string}
     */
    public function saveEntry(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::COOPERATION, AdminMenu::SAVE);

        return $this->service()->saveEntry(trim((string) $this->type), array(
            'titleZh'    => $this->titleZh,
            'titleEn'    => $this->titleEn,
            'subtitleZh' => $this->subtitleZh,
            'subtitleEn' => $this->subtitleEn,
            'helpTextZh' => $this->helpTextZh,
            'helpTextEn' => $this->helpTextEn,
            'icon'       => $this->icon,
            'link'       => $this->link,
            'visible'    => $this->visible,
            'sortOrder'  => $this->sortOrder,
        ));
    }

    private function service(): CooperationAdminService
    {
        return new CooperationAdminService(DI()->cooperationAdminRepository);
    }
}
