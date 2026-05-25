<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 展商域【后台运营】服务（US-107 / admin US-088~091）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see ExhibitorAdminRepository}，便于以内存替身单测）。覆盖：
 *  - 展商主体写：列表 / 详情 / create+update（审核状态 + 发布开关 + 推荐位 + 排序 + 多语言 + 导航补充 +
 *    官网 / 视频 / 二维码 / 联系方式 + 权益文案列表 + 布展须知文档 + 展位信息）；
 *  - 账号绑定：bind / unbind「用户账号 ↔ 展商主体」唯一绑定（一账号一主体，不跨主体 / 不转移，FR-24）；
 *  - 成为展商申请审核：状态流转 + 驳回原因；通过且指定展商主体时建立账号绑定；
 *  - 展商活动审核：待审核 / 已开启 / 已关闭 / 审核驳回 状态流转（audit_status + enabled）。
 *
 * 老展商一键同步在独立纯类 {@see ExhibitorSyncService}（注入适配器 + 本仓储），本服务不内联同步。
 *
 * 写操作的【后台运营角色鉴权】是接口层关注点（{@see \App\Api\Admin\Exhibitor} 经 AdminAccessGuard 校验），
 * 本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException} 携明确错误码
 * （必填 / 状态非法 / 绑定冲突 422、资源不存在 404）。
 */
final class ExhibitorAdminService
{
    /** 合法展商分类（前端 ExhibitorCategory）。 */
    private const CATEGORIES = array('startup', 'investor', 'leading', 'government', 'university');

    /** 展商主体审核状态。 */
    private const EXHIBITOR_AUDIT = array('pending', 'approved', 'rejected');

    /** 展商活动审核状态。 */
    private const ACTIVITY_AUDIT = array('pending', 'approved', 'rejected');

    /** 申请审核决策 → 申请状态。 */
    private const APPLICATION_DECISIONS = array(
        'approve' => 'approved',
        'reject'  => 'rejected',
        'follow'  => 'following',
        'close'   => 'closed',
    );

    public function __construct(
        private readonly ExhibitorAdminRepository $repository,
    ) {
    }

    // ───────────────────────── 展商主体 ─────────────────────────

    /**
     * 全部展商主体（含未审核 / 未发布，已序列化为后台编辑契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listExhibitors(): array
    {
        $list = array();
        foreach ($this->repository->listExhibitors() as $row) {
            $list[] = ExhibitorAdminPresenter::exhibitor($row);
        }

        return $list;
    }

    /**
     * 单个展商主体详情（后台编辑契约）。
     *
     * @return array<string, mixed>
     * @throws BizException 展商不存在（404）
     */
    public function getExhibitor(string $exhibitorId): array
    {
        $id  = $this->requireId($exhibitorId, '展商不存在');
        $row = $this->repository->findExhibitor($id);
        if ($row === null) {
            throw new BizException('展商不存在', Code::NOT_FOUND);
        }

        return ExhibitorAdminPresenter::exhibitor($row);
    }

    /**
     * 保存展商主体（create / update）。绑定关系不在此处写（经 {@see self::bindUser}）。
     *
     * @param string               $exhibitorId 展商 id（空 → 新增）
     * @param array<string, mixed> $input       后台表单入参（见 {@see buildAttributes}）
     * @return array{id: string}
     * @throws BizException 名称(zh) 为空 / 分类非法 / 审核状态非法（422）；指定 id 不存在（404）
     */
    public function saveExhibitor(string $exhibitorId, array $input): array
    {
        $attributes = $this->buildAttributes($input);

        $id = $this->parseId($exhibitorId);
        if ($id === null) {
            $id = $this->repository->createExhibitor($attributes);
        } else {
            $this->requireExhibitor($id);
            $this->repository->updateExhibitor($id, $attributes);
        }

        return array('id' => (string) $id);
    }

    // ───────────────────────── 账号绑定 ─────────────────────────

    /**
     * 绑定「用户账号 ↔ 展商主体」（一账号一主体，不跨主体 / 不转移）。
     *
     * @return array{exhibitorId: string, boundUserId: string}
     * @throws BizException 展商 / 用户 id 非法（422）；展商不存在（404）；绑定冲突（422）
     */
    public function bindUser(string $exhibitorId, string $userId): array
    {
        $eid = $this->requireId($exhibitorId, '展商不存在');
        $uid = $this->parseId($userId);
        if ($uid === null) {
            throw new BizException('请选择要绑定的用户账号', Code::BIZ_ERROR);
        }

        $this->applyBinding($eid, $uid);

        return array('exhibitorId' => (string) $eid, 'boundUserId' => (string) $uid);
    }

    /**
     * 解除展商主体的账号绑定。
     *
     * @return array{exhibitorId: string, boundUserId: string}
     * @throws BizException 展商 id 非法（422）；展商不存在（404）
     */
    public function unbindUser(string $exhibitorId): array
    {
        $eid = $this->requireId($exhibitorId, '展商不存在');
        $this->requireExhibitor($eid);
        $this->repository->setBoundUser($eid, null);

        return array('exhibitorId' => (string) $eid, 'boundUserId' => '');
    }

    // ───────────────────────── 成为展商申请审核 ─────────────────────────

    /**
     * 全部成为展商申请（已序列化为后台审核契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listApplications(): array
    {
        $list = array();
        foreach ($this->repository->listApplications() as $row) {
            $list[] = ExhibitorAdminPresenter::application($row);
        }

        return $list;
    }

    /**
     * 审核成为展商申请：状态流转 + 驳回原因；通过且指定展商主体时建立账号绑定（AC#2）。
     *
     * @param string $applicationId 申请 id
     * @param string $decision      approve / reject / follow / close
     * @param string $rejectReason  驳回原因（reject 时必填）
     * @param string $exhibitorId   通过时可指定绑定的展商主体 id（空 = 仅改状态不绑定）
     * @return array{id: string, status: string}
     * @throws BizException 申请不存在（404）；决策非法 / 驳回原因为空 / 绑定前置不满足 / 绑定冲突（422）
     */
    public function auditApplication(
        string $applicationId,
        string $decision,
        string $rejectReason = '',
        string $exhibitorId = '',
    ): array {
        $id  = $this->requireId($applicationId, '申请不存在');
        $row = $this->repository->findApplication($id);
        if ($row === null) {
            throw new BizException('申请不存在', Code::NOT_FOUND);
        }

        $decision = trim($decision);
        if (!isset(self::APPLICATION_DECISIONS[$decision])) {
            throw new BizException('审核决策非法', Code::BIZ_ERROR);
        }
        $status = self::APPLICATION_DECISIONS[$decision];

        $attributes = array('audit_status' => $status);

        if ($decision === 'reject') {
            $reason = trim($rejectReason);
            if ($reason === '') {
                throw new BizException('请填写驳回原因', Code::BIZ_ERROR);
            }
            $attributes['reject_reason'] = $reason;
        }

        // 通过且指定展商主体：建立账号绑定（需申请已关联用户账号）。
        $boundExhibitorId = $this->parseId($exhibitorId);
        if ($decision === 'approve' && $boundExhibitorId !== null) {
            $applicantUserId = (int) ($row['applicant_user_id'] ?? 0);
            if ($applicantUserId <= 0) {
                throw new BizException('该申请未关联用户账号，无法绑定展商主体', Code::BIZ_ERROR);
            }
            $this->applyBinding($boundExhibitorId, $applicantUserId);
            $attributes['bound_exhibitor_id'] = $boundExhibitorId;
        }

        $this->repository->updateApplication($id, $attributes);

        return array('id' => (string) $id, 'status' => $status);
    }

    // ───────────────────────── 展商活动审核 ─────────────────────────

    /**
     * 全部展商活动（含全状态，已序列化为后台审核契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listActivities(): array
    {
        $list = array();
        foreach ($this->repository->listActivities() as $row) {
            $list[] = ExhibitorAdminPresenter::activity($row);
        }

        return $list;
    }

    /**
     * 审核展商活动：状态流转（待审核 / 已开启 / 已关闭 / 审核驳回）。
     *
     * 前台候选 = audit_status=approved AND enabled=1（US-059 过滤）；故审核通过 + 开启才进前台。
     *
     * @param string $activityId  展商活动 id
     * @param string $auditStatus pending / approved / rejected
     * @param bool   $enabled     发布开关（仅审核通过时有意义；驳回 / 待审核时强制关闭）
     * @return array{id: string, auditStatus: string, enabled: bool}
     * @throws BizException 活动不存在（404）；审核状态非法（422）
     */
    public function auditActivity(string $activityId, string $auditStatus, bool $enabled): array
    {
        $id = $this->requireId($activityId, '展商活动不存在');
        $this->requireActivity($id);

        $auditStatus = trim($auditStatus);
        if (!in_array($auditStatus, self::ACTIVITY_AUDIT, true)) {
            throw new BizException('审核状态非法', Code::BIZ_ERROR);
        }

        // 仅审核通过的活动可被开启；未通过 / 驳回强制关闭（前台不可见）。
        $effectiveEnabled = ($auditStatus === 'approved' && $enabled) ? 1 : 0;

        $this->repository->updateActivity($id, array(
            'audit_status' => $auditStatus,
            'enabled'      => $effectiveEnabled,
        ));

        return array(
            'id'          => (string) $id,
            'auditStatus' => $auditStatus,
            'enabled'     => $effectiveEnabled === 1,
        );
    }

    // ───────────────────────── 同步日志 ─────────────────────────

    /**
     * 同步日志列表（已序列化）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSyncLogs(): array
    {
        $list = array();
        foreach ($this->repository->listSyncLogs() as $row) {
            $list[] = ExhibitorAdminPresenter::syncLog($row);
        }

        return $list;
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 由后台表单入参构造展商主体列属性（snake_case；多语言列为 PHP {zh,en} 数组）。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws BizException 名称(zh) 为空 / 分类非法 / 审核状态非法（422）
     */
    private function buildAttributes(array $input): array
    {
        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写展商名称', Code::BIZ_ERROR);
        }

        $category = trim((string) ($input['category'] ?? ''));
        if ($category !== '' && !in_array($category, self::CATEGORIES, true)) {
            throw new BizException('展商分类非法', Code::BIZ_ERROR);
        }

        $auditStatus = trim((string) ($input['auditStatus'] ?? ''));
        if ($auditStatus === '') {
            $auditStatus = 'pending';
        } elseif (!in_array($auditStatus, self::EXHIBITOR_AUDIT, true)) {
            throw new BizException('审核状态非法', Code::BIZ_ERROR);
        }

        $source = trim((string) ($input['sourceExhibitorId'] ?? ''));

        return array(
            'source_exhibitor_id' => $source !== '' ? $source : null,
            'name'                => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'logo'                => $this->stringOrNull($input['logo'] ?? ''),
            'intro'               => $this->langOrNull($input['introZh'] ?? '', $input['introEn'] ?? ''),
            'category'            => $category !== '' ? $category : null,
            'venue_name'          => $this->langOrNull($input['venueNameZh'] ?? '', $input['venueNameEn'] ?? ''),
            'booth_no'            => $this->stringOrNull($input['boothNo'] ?? ''),
            'audit_status'        => $auditStatus,
            'publish_status'      => $this->boolInt($input['publishStatus'] ?? false),
            'featured'            => $this->boolInt($input['featured'] ?? false),
            'sort_order'          => (int) ($input['sortOrder'] ?? 0),
            'video_url'           => $this->stringOrNull($input['video'] ?? ''),
            'video_cover'         => $this->stringOrNull($input['videoCover'] ?? ''),
            'website'             => $this->stringOrNull($input['website'] ?? ''),
            'public_email'        => $this->stringOrNull($input['email'] ?? ''),
            'contact_name'        => $this->langOrNull($input['contactNameZh'] ?? '', $input['contactNameEn'] ?? ''),
            'contact_phone'       => $this->stringOrNull($input['contactPhone'] ?? ''),
            'qr_code'             => $this->buildQrs($input['qrs'] ?? null),
            'benefit_list'        => $this->buildBenefits($input['benefits'] ?? null),
            'setup_guide_doc'     => $this->langOrNull($input['setupGuideDocZh'] ?? '', $input['setupGuideDocEn'] ?? ''),
        );
    }

    /**
     * 联系信息二维码列表归一：每项 {label:{zh,en}, image?}；label 全空的项丢弃；空列表 → null。
     *
     * @param mixed $qrs
     * @return array<int, array<string, mixed>>|null
     */
    private function buildQrs(mixed $qrs): ?array
    {
        if (!is_array($qrs)) {
            return null;
        }

        $list = array();
        foreach ($qrs as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = Lang::normalize($item['label'] ?? null);
            if ($label['zh'] === '' && $label['en'] === '') {
                continue;
            }
            $qr    = array('label' => $label);
            $image = trim((string) ($item['image'] ?? ''));
            if ($image !== '') {
                $qr['image'] = $image;
            }
            $list[] = $qr;
        }

        return $list === array() ? null : $list;
    }

    /**
     * 权益文案列表归一：逐项归一为 {zh,en}，全空项丢弃；空列表 → null。
     *
     * @param mixed $benefits
     * @return array<int, array{zh: string, en: string}>|null
     */
    private function buildBenefits(mixed $benefits): ?array
    {
        if (!is_array($benefits)) {
            return null;
        }

        $list = array();
        foreach ($benefits as $item) {
            $lang = Lang::normalize($item);
            if ($lang['zh'] === '' && $lang['en'] === '') {
                continue;
            }
            $list[] = $lang;
        }

        return $list === array() ? null : $list;
    }

    /**
     * 绑定唯一约束校验 + 写入（一账号一主体，不跨主体 / 不转移；幂等）。
     *
     * @throws BizException 展商不存在（404）；展商已绑他人 / 账号已绑他主体（422）
     */
    private function applyBinding(int $exhibitorId, int $userId): void
    {
        $exhibitor = $this->repository->findExhibitor($exhibitorId);
        if ($exhibitor === null) {
            throw new BizException('展商不存在', Code::NOT_FOUND);
        }

        $currentBoundUser = (int) ($exhibitor['bound_user_id'] ?? 0);
        if ($currentBoundUser === $userId) {
            return; // 幂等：已绑定到该账号
        }
        if ($currentBoundUser > 0) {
            throw new BizException('该展商已绑定其他账号，不可转移', Code::BIZ_ERROR);
        }

        $userExhibitor = $this->repository->findByBoundUser($userId);
        if ($userExhibitor !== null && (int) ($userExhibitor['exhibitor_id'] ?? 0) !== $exhibitorId) {
            throw new BizException('该账号已绑定其他展商主体，不可跨主体绑定', Code::BIZ_ERROR);
        }

        $this->repository->setBoundUser($exhibitorId, $userId);
    }

    /**
     * 校验展商存在，不存在抛 404。
     *
     * @throws BizException
     */
    private function requireExhibitor(int $exhibitorId): void
    {
        if ($this->repository->findExhibitor($exhibitorId) === null) {
            throw new BizException('展商不存在', Code::NOT_FOUND);
        }
    }

    /**
     * 校验展商活动存在，不存在抛 404。
     *
     * @throws BizException
     */
    private function requireActivity(int $activityId): void
    {
        if ($this->repository->findActivity($activityId) === null) {
            throw new BizException('展商活动不存在', Code::NOT_FOUND);
        }
    }

    /**
     * 解析 id 字符串为正整数；空 / 非纯数字 / 非正 → null。
     */
    private function parseId(string $id): ?int
    {
        $trimmed = trim($id);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }

    /**
     * 解析必填 id，非法直接抛 404（用于「按 id 操作既有资源」场景）。
     *
     * @throws BizException
     */
    private function requireId(string $id, string $notFoundMessage): int
    {
        $value = $this->parseId($id);
        if ($value === null) {
            throw new BizException($notFoundMessage, Code::NOT_FOUND);
        }

        return $value;
    }

    /** 字符串归一：trim 后空串 → null（清空可空列）。 */
    private function stringOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    /**
     * 多语言归一：zh / en 均空 → null（清空可空多语言列），否则 {zh,en}。
     *
     * @return array{zh: string, en: string}|null
     */
    private function langOrNull(mixed $zh, mixed $en): ?array
    {
        $zhText = trim((string) $zh);
        $enText = trim((string) $en);
        if ($zhText === '' && $enText === '') {
            return null;
        }

        return Lang::make($zhText, $enText);
    }

    /** 真值归一为 1/0（接受 bool / 'true' / 1 / '1' 等）。 */
    private function boolInt(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }
}
