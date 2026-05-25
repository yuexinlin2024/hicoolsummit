<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Admin\AdminMenu;
use App\Domain\Exhibitor\ExhibitorAdminService;
use App\Domain\Exhibitor\ExhibitorSyncService;

use function PhalApi\DI;

/**
 * 后台展商管理接口（展商主体 / 申请审核 / 账号绑定 / 活动审核 / 一键同步 · US-107 / admin US-088~091）
 *
 * service=App.Admin_Exhibitor.list             → ::list             （GET  /admin/exhibitors）
 * service=App.Admin_Exhibitor.detail           → ::detail           （GET  /admin/exhibitor）
 * service=App.Admin_Exhibitor.save             → ::save             （POST /admin/exhibitor/save）
 * service=App.Admin_Exhibitor.bind             → ::bind             （POST /admin/exhibitor/bind）
 * service=App.Admin_Exhibitor.unbind           → ::unbind           （POST /admin/exhibitor/unbind）
 * service=App.Admin_Exhibitor.applications     → ::applications     （GET  /admin/exhibitor/applications）
 * service=App.Admin_Exhibitor.auditApplication → ::auditApplication （POST /admin/exhibitor/application/audit）
 * service=App.Admin_Exhibitor.activities       → ::activities       （GET  /admin/exhibitor/activities）
 * service=App.Admin_Exhibitor.auditActivity    → ::auditActivity    （POST /admin/exhibitor/activity/audit）
 * service=App.Admin_Exhibitor.sync             → ::sync             （POST /admin/exhibitor/sync）
 * service=App.Admin_Exhibitor.syncLogs         → ::syncLogs         （GET  /admin/exhibitor/sync-logs）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）；后台 RBAC 经 {@see BaseAdminApi::adminGuard()}
 * 按【展商管理菜单（{@see AdminMenu::EXHIBITOR}）的 view/audit/sync/bind 按钮】校验：
 *   读 → view、主体编辑 / 申请审核 / 活动审核 → audit、账号绑定 → bind、一键同步 → sync；越权抛 401/403。
 * 业务规则（必填 / 状态机 / 绑定唯一性 / 同步映射）下沉纯类 {@see ExhibitorAdminService} / {@see ExhibitorSyncService}，
 * 本接口仅负责传输层 + 鉴权。复杂入参（qrs / benefits）以 JSON 字符串过边界后解码（同 HomeConfig.save 口径）。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Exhibitor extends BaseAdminApi
{
    public function getRules(): array
    {
        $saveRules = array(
            'id'                => array('name' => 'id', 'type' => 'string', 'default' => ''),
            'sourceExhibitorId' => array('name' => 'sourceExhibitorId', 'type' => 'string', 'default' => ''),
            'nameZh'            => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
            'nameEn'            => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
            'logo'              => array('name' => 'logo', 'type' => 'string', 'default' => ''),
            'introZh'           => array('name' => 'introZh', 'type' => 'string', 'default' => ''),
            'introEn'           => array('name' => 'introEn', 'type' => 'string', 'default' => ''),
            'category'          => array('name' => 'category', 'type' => 'string', 'default' => ''),
            'venueNameZh'       => array('name' => 'venueNameZh', 'type' => 'string', 'default' => ''),
            'venueNameEn'       => array('name' => 'venueNameEn', 'type' => 'string', 'default' => ''),
            'boothNo'           => array('name' => 'boothNo', 'type' => 'string', 'default' => ''),
            'auditStatus'       => array('name' => 'auditStatus', 'type' => 'string', 'default' => ''),
            'publishStatus'     => array('name' => 'publishStatus', 'type' => 'boolean', 'default' => false),
            'featured'          => array('name' => 'featured', 'type' => 'boolean', 'default' => false),
            'sortOrder'         => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
            'video'             => array('name' => 'video', 'type' => 'string', 'default' => ''),
            'videoCover'        => array('name' => 'videoCover', 'type' => 'string', 'default' => ''),
            'website'           => array('name' => 'website', 'type' => 'string', 'default' => ''),
            'email'             => array('name' => 'email', 'type' => 'string', 'default' => ''),
            'contactNameZh'     => array('name' => 'contactNameZh', 'type' => 'string', 'default' => ''),
            'contactNameEn'     => array('name' => 'contactNameEn', 'type' => 'string', 'default' => ''),
            'contactPhone'      => array('name' => 'contactPhone', 'type' => 'string', 'default' => ''),
            'qrsJson'           => array('name' => 'qrsJson', 'type' => 'string', 'default' => ''),
            'benefitsJson'      => array('name' => 'benefitsJson', 'type' => 'string', 'default' => ''),
            'setupGuideDocZh'   => array('name' => 'setupGuideDocZh', 'type' => 'string', 'default' => ''),
            'setupGuideDocEn'   => array('name' => 'setupGuideDocEn', 'type' => 'string', 'default' => ''),
        );

        return array(
            'list'             => array(),
            'detail'           => array('id' => array('name' => 'id', 'type' => 'string', 'default' => '')),
            'save'             => $saveRules,
            'bind'             => array(
                'exhibitorId' => array('name' => 'exhibitorId', 'type' => 'string', 'default' => ''),
                'userId'      => array('name' => 'userId', 'type' => 'string', 'default' => ''),
            ),
            'unbind'           => array('exhibitorId' => array('name' => 'exhibitorId', 'type' => 'string', 'default' => '')),
            'applications'     => array(),
            'auditApplication' => array(
                'id'           => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'decision'     => array('name' => 'decision', 'type' => 'string', 'default' => ''),
                'rejectReason' => array('name' => 'rejectReason', 'type' => 'string', 'default' => ''),
                'exhibitorId'  => array('name' => 'exhibitorId', 'type' => 'string', 'default' => ''),
            ),
            'activities'       => array(),
            'auditActivity'    => array(
                'id'          => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'auditStatus' => array('name' => 'auditStatus', 'type' => 'string', 'default' => ''),
                'enabled'     => array('name' => 'enabled', 'type' => 'boolean', 'default' => false),
            ),
            'sync'             => array('cursor' => array('name' => 'cursor', 'type' => 'string', 'default' => '')),
            'syncLogs'         => array(),
        );
    }

    // ───────────────────────── 展商主体 ─────────────────────────

    /** 全部展商主体（含未审核 / 未发布）。 @return array<int, array<string, mixed>> */
    public function list(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::VIEW);

        return $this->service()->listExhibitors();
    }

    /** 单个展商主体详情。 @return array<string, mixed> */
    public function detail(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::VIEW);

        return $this->service()->getExhibitor(trim((string) $this->id));
    }

    /** 保存展商主体（create / update）。 @return array{id: string} */
    public function save(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::AUDIT);

        return $this->service()->saveExhibitor(trim((string) $this->id), array(
            'sourceExhibitorId' => $this->sourceExhibitorId,
            'nameZh'            => $this->nameZh,
            'nameEn'            => $this->nameEn,
            'logo'              => $this->logo,
            'introZh'           => $this->introZh,
            'introEn'           => $this->introEn,
            'category'          => $this->category,
            'venueNameZh'       => $this->venueNameZh,
            'venueNameEn'       => $this->venueNameEn,
            'boothNo'           => $this->boothNo,
            'auditStatus'       => $this->auditStatus,
            'publishStatus'     => $this->publishStatus,
            'featured'          => $this->featured,
            'sortOrder'         => $this->sortOrder,
            'video'             => $this->video,
            'videoCover'        => $this->videoCover,
            'website'           => $this->website,
            'email'             => $this->email,
            'contactNameZh'     => $this->contactNameZh,
            'contactNameEn'     => $this->contactNameEn,
            'contactPhone'      => $this->contactPhone,
            'qrs'               => $this->decodeJsonArray((string) $this->qrsJson),
            'benefits'          => $this->decodeJsonArray((string) $this->benefitsJson),
            'setupGuideDocZh'   => $this->setupGuideDocZh,
            'setupGuideDocEn'   => $this->setupGuideDocEn,
        ));
    }

    // ───────────────────────── 账号绑定 ─────────────────────────

    /** 绑定用户账号 ↔ 展商主体。 @return array{exhibitorId: string, boundUserId: string} */
    public function bind(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::BIND);

        return $this->service()->bindUser(trim((string) $this->exhibitorId), trim((string) $this->userId));
    }

    /** 解除账号绑定。 @return array{exhibitorId: string, boundUserId: string} */
    public function unbind(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::BIND);

        return $this->service()->unbindUser(trim((string) $this->exhibitorId));
    }

    // ───────────────────────── 申请审核 ─────────────────────────

    /** 全部成为展商申请。 @return array<int, array<string, mixed>> */
    public function applications(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::VIEW);

        return $this->service()->listApplications();
    }

    /** 审核成为展商申请（状态 + 驳回原因 + 通过绑定）。 @return array{id: string, status: string} */
    public function auditApplication(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::AUDIT);

        return $this->service()->auditApplication(
            trim((string) $this->id),
            (string) $this->decision,
            (string) $this->rejectReason,
            trim((string) $this->exhibitorId),
        );
    }

    // ───────────────────────── 活动审核 ─────────────────────────

    /** 全部展商活动（含全状态）。 @return array<int, array<string, mixed>> */
    public function activities(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::VIEW);

        return $this->service()->listActivities();
    }

    /** 审核展商活动（状态流转）。 @return array{id: string, auditStatus: string, enabled: bool} */
    public function auditActivity(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::AUDIT);

        return $this->service()->auditActivity(
            trim((string) $this->id),
            (string) $this->auditStatus,
            (bool) $this->enabled,
        );
    }

    // ───────────────────────── 一键同步 ─────────────────────────

    /** 老展商一键同步（经适配层 + 记录同步日志）。 @return array<string, mixed> */
    public function sync(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::SYNC);

        $cursor = trim((string) $this->cursor);

        return $this->syncService()->sync($cursor !== '' ? $cursor : null);
    }

    /** 同步日志列表。 @return array<int, array<string, mixed>> */
    public function syncLogs(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::EXHIBITOR, AdminMenu::VIEW);

        return $this->service()->listSyncLogs();
    }

    // ───────────────────────── 内部 ─────────────────────────

    private function service(): ExhibitorAdminService
    {
        return new ExhibitorAdminService(DI()->exhibitorAdminRepository);
    }

    private function syncService(): ExhibitorSyncService
    {
        return new ExhibitorSyncService(DI()->exhibitorAdminRepository, DI()->thirdParty->exhibitorSync());
    }

    /**
     * 复杂入参边界解码：JSON 字符串 → list 数组（非合法 JSON 数组 → 400）。
     *
     * @return array<int, mixed>
     * @throws BizException JSON 非法（400）
     */
    private function decodeJsonArray(string $json): array
    {
        $trimmed = trim($json);
        if ($trimmed === '') {
            return array();
        }
        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            throw new BizException('参数格式非法', Code::BAD_REQUEST);
        }

        return $decoded;
    }
}
