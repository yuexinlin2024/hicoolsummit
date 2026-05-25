<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Domain\Admin\AdminMenu;
use App\Domain\Notice\NotificationService;
use App\Domain\Social\SocialAdminService;

use function PhalApi\DI;

/**
 * 后台商务连接管理接口（交流意向处理池 + 联系能力统一配置 · US-109 / admin US-093）
 *
 * service=App.Admin_Social.intentions        → ::intentions        （GET  /admin/social/intentions）
 * service=App.Admin_Social.intention         → ::intention         （GET  /admin/social/intention）
 * service=App.Admin_Social.process           → ::process           （POST /admin/social/process）
 * service=App.Admin_Social.assign            → ::assign            （POST /admin/social/assign）
 * service=App.Admin_Social.contactConfig     → ::contactConfig     （GET  /admin/social/contact-config）
 * service=App.Admin_Social.saveContactConfig → ::saveContactConfig （POST /admin/social/contact-config/save）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）；后台 RBAC 经 {@see BaseAdminApi::adminGuard()}
 * 按【商务连接菜单（{@see AdminMenu::SOCIAL}）的 view/handle/save 按钮】校验：
 *   读 → view、交流意向处理（转达/完成/关闭/分配）→ handle、联系能力配置写 → save；越权抛 401/403。
 * 业务规则（决策状态机 / 必填 / 通知触发）下沉纯类 {@see SocialAdminService}，本接口仅负责传输层 + 鉴权。
 * 处理人 user_id 取当前登录运营（{@see \App\Common\BaseApi::currentUserId()}），不经请求传入。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Social extends BaseAdminApi
{
    public function getRules(): array
    {
        return array(
            'intentions' => array(
                'targetType'     => array('name' => 'targetType', 'type' => 'string', 'default' => ''),
                'targetId'       => array('name' => 'targetId', 'type' => 'string', 'default' => ''),
                'intentionType'  => array('name' => 'intentionType', 'type' => 'string', 'default' => ''),
                'status'         => array('name' => 'status', 'type' => 'string', 'default' => ''),
                'name'           => array('name' => 'name', 'type' => 'string', 'default' => ''),
                'company'        => array('name' => 'company', 'type' => 'string', 'default' => ''),
                'assigneeUserId' => array('name' => 'assigneeUserId', 'type' => 'string', 'default' => ''),
                'dateFrom'       => array('name' => 'dateFrom', 'type' => 'string', 'default' => ''),
                'dateTo'         => array('name' => 'dateTo', 'type' => 'string', 'default' => ''),
            ),
            'intention' => array('id' => array('name' => 'id', 'type' => 'string', 'default' => '')),
            'process'   => array(
                'id'       => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'decision' => array('name' => 'decision', 'type' => 'string', 'default' => ''),
                'remark'   => array('name' => 'remark', 'type' => 'string', 'default' => ''),
                'reason'   => array('name' => 'reason', 'type' => 'string', 'default' => ''),
            ),
            'assign' => array(
                'id'             => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'assigneeUserId' => array('name' => 'assigneeUserId', 'type' => 'string', 'default' => ''),
            ),
            'contactConfig' => array('userId' => array('name' => 'userId', 'type' => 'string', 'default' => '')),
            'saveContactConfig' => array(
                'userId'             => array('name' => 'userId', 'type' => 'string', 'default' => ''),
                'publicEmail'        => array('name' => 'publicEmail', 'type' => 'string', 'default' => ''),
                'allowMessage'       => array('name' => 'allowMessage', 'type' => 'boolean', 'default' => true),
                'publishStatus'      => array('name' => 'publishStatus', 'type' => 'boolean', 'default' => false),
                'identityTags'       => array('name' => 'identityTags', 'type' => 'array', 'default' => array()),
                'affiliatedEntity'   => array('name' => 'affiliatedEntity', 'type' => 'string', 'default' => ''),
                'relatedExhibitorId' => array('name' => 'relatedExhibitorId', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    // ───────────────────────── 交流意向处理池 ─────────────────────────

    /**
     * 交流意向列表（按筛选）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function intentions(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::SOCIAL, AdminMenu::VIEW);

        return $this->service()->listIntentions(array(
            'targetType'     => $this->targetType,
            'targetId'       => $this->targetId,
            'intentionType'  => $this->intentionType,
            'status'         => $this->status,
            'name'           => $this->name,
            'company'        => $this->company,
            'assigneeUserId' => $this->assigneeUserId,
            'dateFrom'       => $this->dateFrom,
            'dateTo'         => $this->dateTo,
        ));
    }

    /**
     * 单条交流意向详情。
     *
     * @return array<string, mixed>
     */
    public function intention(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::SOCIAL, AdminMenu::VIEW);

        return $this->service()->getIntention(trim((string) $this->id));
    }

    /**
     * 处理写（转达 / 完成 / 关闭），转达触发通知。
     *
     * @return array{id: string, status: string}
     */
    public function process(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::SOCIAL, AdminMenu::HANDLE);

        return $this->service()->process(
            trim((string) $this->id),
            (string) $this->decision,
            (string) $this->remark,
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
        $this->adminGuard()->requireAction(AdminMenu::SOCIAL, AdminMenu::HANDLE);

        return $this->service()->assign(
            trim((string) $this->id),
            trim((string) $this->assigneeUserId),
            $this->currentUserId(),
        );
    }

    // ───────────────────────── 联系能力统一配置 ─────────────────────────

    /**
     * 读取某用户当前联系能力配置（供表单回填）。
     *
     * @return array<string, mixed>
     */
    public function contactConfig(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::SOCIAL, AdminMenu::VIEW);

        return $this->service()->getContactConfig(trim((string) $this->userId));
    }

    /**
     * 联系能力统一配置写（按 user_id upsert）。
     *
     * @return array<string, mixed>
     */
    public function saveContactConfig(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::SOCIAL, AdminMenu::SAVE);

        return $this->service()->saveContactConfig(trim((string) $this->userId), array(
            'publicEmail'        => $this->publicEmail,
            'allowMessage'       => $this->allowMessage,
            'publishStatus'      => $this->publishStatus,
            'identityTags'       => is_array($this->identityTags) ? $this->identityTags : array(),
            'affiliatedEntity'   => $this->affiliatedEntity,
            'relatedExhibitorId' => $this->relatedExhibitorId,
        ));
    }

    private function service(): SocialAdminService
    {
        return new SocialAdminService(
            DI()->socialAdminRepository,
            new NotificationService(DI()->noticeRepository, DI()->notificationPushSender),
        );
    }
}
