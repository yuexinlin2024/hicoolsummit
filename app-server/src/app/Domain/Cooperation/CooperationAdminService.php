<?php

declare(strict_types=1);

namespace App\Domain\Cooperation;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;
use Closure;

/**
 * 合作域【后台运营】服务（合作申请处理 + 入口配置写 · US-108 / admin US-092）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see CooperationAdminRepository}，便于以内存替身单测）。覆盖：
 *  - listApplications() / getApplication()：处理池列表（按类型/时间/姓名/手机/公司/状态/跟进人筛选）与详情
 *    （详情含跟进记录 / 操作日志时间线，AC#1）；
 *  - audit()    ：审核状态写（待处理/跟进中/已通过/未通过/已关闭），回写处理人/处理时间，记操作日志（AC#2）；
 *  - assign()   ：分配跟进人，记操作日志（AC#2）；
 *  - follow()   ：记录备注 / 跟进记录，可选标记为「联系」以刷新首次 / 最近联系时间，记操作日志（AC#2）；
 *  - listEntries() / saveEntry()：合作入口页 4 入口配置的全量读 + upsert 写（显隐/排序/跳转/图标/zh-en 文案，AC#4）。
 *
 * 写操作的【后台运营角色鉴权】是接口层关注点（{@see \App\Api\Admin\Cooperation} 经 AdminAccessGuard 校验），
 * 本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException} 携明确错误码
 * （必填 / 决策非法 / 类型非法 422、资源不存在 404）。
 *
 * 注入时钟（Closure，默认 time()）以保测试确定性（同 {@see \App\Domain\Auth\VerificationCodeService} 口径）：
 * 首次 / 最近联系时间、处理时间均由本服务计算 'Y-m-d H:i:s' 写入（DATETIME 列非自动）。
 */
final class CooperationAdminService
{
    /** 合法申请类型（对齐前端 ApplicationType + hc_cooperation_application.application_type）。 */
    private const APPLICATION_TYPES = array('become_exhibitor', 'roadshow', 'product', 'sponsor');

    /** 审核 / 跟进状态字典（AC#2）。 */
    private const STATUSES = array('pending', 'following', 'approved', 'rejected', 'closed');

    /** 审核决策 → 目标状态（与 ExhibitorAdminService::APPLICATION_DECISIONS 口径一致）。 */
    private const DECISIONS = array(
        'follow'  => 'following',
        'approve' => 'approved',
        'reject'  => 'rejected',
        'close'   => 'closed',
    );

    /** 跟进备注 / 联系记录长度上限（对齐 hc_cooperation_follow_log.remark / hc_cooperation_application.follow_remark）。 */
    private const MAX_REMARK = 1000;

    /** @var Closure(): int 当前时间戳提供者（默认 time()，可注入保测试确定性）。 */
    private Closure $clock;

    public function __construct(
        private readonly CooperationAdminRepository $repository,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    // ───────────────────────── 申请处理池：读 ─────────────────────────

    /**
     * 合作申请列表（按筛选，已序列化为后台契约；不含时间线明细）。
     *
     * @param array<string, mixed> $filters 见 {@see CooperationAdminRepository::listApplications}
     * @return array<int, array<string, mixed>>
     */
    public function listApplications(array $filters = array()): array
    {
        $list = array();
        foreach ($this->repository->listApplications($this->normalizeFilters($filters)) as $row) {
            $list[] = CooperationAdminPresenter::application($row);
        }

        return $list;
    }

    /**
     * 单条合作申请详情（含跟进记录 / 操作日志时间线，AC#1）。
     *
     * @return array<string, mixed>
     * @throws BizException 申请不存在（404）
     */
    public function getApplication(string $applicationId): array
    {
        $id  = $this->requireId($applicationId, '申请不存在');
        $row = $this->repository->findApplication($id);
        if ($row === null) {
            throw new BizException('申请不存在', Code::NOT_FOUND);
        }

        $detail              = CooperationAdminPresenter::application($row);
        $detail['followLogs'] = $this->followLogs($id);

        return $detail;
    }

    // ───────────────────────── 申请处理池：写 ─────────────────────────

    /**
     * 审核状态写（待处理/跟进中/已通过/未通过/已关闭），回写处理人 / 处理时间，记操作日志（AC#2）。
     *
     * @param string $applicationId 申请 id
     * @param string $decision      follow / approve / reject / close
     * @param string $reason        驳回 / 关闭原因（reject 时必填，close 时可选）
     * @param int    $operatorUserId 处理人 user_id（后台运营；<=0 视作未知→null）
     * @return array{id: string, status: string}
     * @throws BizException 申请不存在（404）；决策非法 / 驳回原因为空（422）
     */
    public function audit(string $applicationId, string $decision, string $reason, int $operatorUserId): array
    {
        $id  = $this->requireId($applicationId, '申请不存在');
        $row = $this->repository->findApplication($id);
        if ($row === null) {
            throw new BizException('申请不存在', Code::NOT_FOUND);
        }

        $decision = trim($decision);
        if (!isset(self::DECISIONS[$decision])) {
            throw new BizException('审核决策非法', Code::BIZ_ERROR);
        }
        $statusFrom = $this->currentStatus($row);
        $statusTo   = self::DECISIONS[$decision];

        $reason = $this->clampRemark($reason);
        if ($decision === 'reject' && $reason === null) {
            throw new BizException('请填写驳回原因', Code::BIZ_ERROR);
        }

        $now        = $this->now();
        $attributes = array(
            'audit_status' => $statusTo,
            'processed_at' => $now,
            'processed_by' => $operatorUserId > 0 ? $operatorUserId : null,
        );
        // reject / close 写入原因；follow / approve 不清空既有原因（仅在提供时覆盖）。
        if (in_array($decision, array('reject', 'close'), true) && $reason !== null) {
            $attributes['reject_reason'] = $reason;
        }

        $this->repository->updateApplication($id, $attributes);
        $this->log($id, 'audit', $operatorUserId, $reason, $statusFrom, $statusTo);

        return array('id' => (string) $id, 'status' => $statusTo);
    }

    /**
     * 分配跟进人，记操作日志（AC#2）。
     *
     * @param string $applicationId  申请 id
     * @param string $assigneeUserId 跟进人 user_id
     * @param int    $operatorUserId 操作人 user_id
     * @return array{id: string, assigneeUserId: string}
     * @throws BizException 申请不存在（404）；未选择跟进人（422）
     */
    public function assign(string $applicationId, string $assigneeUserId, int $operatorUserId): array
    {
        $id = $this->requireId($applicationId, '申请不存在');
        $this->requireApplication($id);

        $assignee = $this->parseId($assigneeUserId);
        if ($assignee === null) {
            throw new BizException('请选择跟进人', Code::BIZ_ERROR);
        }

        $this->repository->updateApplication($id, array('assignee_user_id' => $assignee));
        $this->log($id, 'assign', $operatorUserId, null, null, null);

        return array('id' => (string) $id, 'assigneeUserId' => (string) $assignee);
    }

    /**
     * 记录备注 / 跟进记录；可选标记为「联系」以刷新首次（仅首次）/ 最近联系时间，记操作日志（AC#2）。
     *
     * @param string $applicationId  申请 id
     * @param string $remark         备注 / 跟进内容（必填）
     * @param bool   $contact        是否标记为一次联系（true → 刷新 last_contact_at，首次回写 first_contact_at）
     * @param int    $operatorUserId 操作人 user_id
     * @return array{id: string}
     * @throws BizException 申请不存在（404）；跟进内容为空（422）
     */
    public function follow(string $applicationId, string $remark, bool $contact, int $operatorUserId): array
    {
        $id  = $this->requireId($applicationId, '申请不存在');
        $row = $this->repository->findApplication($id);
        if ($row === null) {
            throw new BizException('申请不存在', Code::NOT_FOUND);
        }

        $text = $this->clampRemark($remark);
        if ($text === null) {
            throw new BizException('请填写跟进内容', Code::BIZ_ERROR);
        }

        $attributes = array('follow_remark' => $text);
        if ($contact) {
            $now                       = $this->now();
            $attributes['last_contact_at'] = $now;
            // 首次联系时间仅在尚未记录时回写，之后保持不变。
            if (trim((string) ($row['first_contact_at'] ?? '')) === '') {
                $attributes['first_contact_at'] = $now;
            }
        }

        $this->repository->updateApplication($id, $attributes);
        $this->log($id, $contact ? 'contact' : 'remark', $operatorUserId, $text, null, null);

        return array('id' => (string) $id);
    }

    // ───────────────────────── 入口配置 ─────────────────────────

    /**
     * 全部合作入口配置（含隐藏项，已序列化为后台编辑契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listEntries(): array
    {
        $list = array();
        foreach ($this->repository->listAllEntries() as $row) {
            $list[] = CooperationAdminPresenter::entry($row);
        }

        return $list;
    }

    /**
     * 保存合作入口配置（按 entry_key upsert：显隐/排序/跳转/图标/zh-en 文案，AC#4）。
     *
     * @param string               $entryKey 入口键（become_exhibitor/roadshow/product/sponsor）
     * @param array<string, mixed> $input    见 {@see buildEntryAttributes}
     * @return array{id: string, type: string}
     * @throws BizException 入口键非法 / 标题(zh) 为空 / 跳转链接为空（422）
     */
    public function saveEntry(string $entryKey, array $input): array
    {
        $key = trim($entryKey);
        if (!in_array($key, self::APPLICATION_TYPES, true)) {
            throw new BizException('不支持的合作入口类型', Code::BIZ_ERROR);
        }

        $attributes = $this->buildEntryAttributes($input);
        $entryId    = $this->repository->saveEntry($key, $attributes);

        return array('id' => (string) $entryId, 'type' => $key);
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 归一化筛选条件（trim 标量、跟进人解析为 int，缺省视作不过滤）。
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normalizeFilters(array $filters): array
    {
        return array(
            'applicationType' => trim((string) ($filters['applicationType'] ?? '')),
            'status'          => trim((string) ($filters['status'] ?? '')),
            'name'            => trim((string) ($filters['name'] ?? '')),
            'mobile'          => trim((string) ($filters['mobile'] ?? '')),
            'company'         => trim((string) ($filters['company'] ?? '')),
            'assigneeUserId'  => $this->parseId((string) ($filters['assigneeUserId'] ?? '')) ?? 0,
            'dateFrom'        => trim((string) ($filters['dateFrom'] ?? '')),
            'dateTo'          => trim((string) ($filters['dateTo'] ?? '')),
        );
    }

    /**
     * 由后台表单入参构造入口配置列属性（snake_case；多语言列为 PHP {zh,en} 数组或 null）。
     *
     * 入参键：titleZh / titleEn（标题，zh 必填）、subtitleZh / subtitleEn（副标题，前端 desc）、
     *   helpTextZh / helpTextEn（帮助文案）、icon（图标语义名）、link（跳转，必填）、
     *   visible（显隐）、sortOrder（排序）。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws BizException 标题(zh) 为空 / 跳转链接为空（422）
     */
    private function buildEntryAttributes(array $input): array
    {
        $titleZh = trim((string) ($input['titleZh'] ?? ''));
        if ($titleZh === '') {
            throw new BizException('请填写入口标题', Code::BIZ_ERROR);
        }

        $link = trim((string) ($input['link'] ?? ''));
        if ($link === '') {
            throw new BizException('请填写跳转链接', Code::BIZ_ERROR);
        }

        return array(
            'title'      => Lang::make($titleZh, trim((string) ($input['titleEn'] ?? ''))),
            'subtitle'   => $this->langOrNull($input['subtitleZh'] ?? '', $input['subtitleEn'] ?? ''),
            'help_text'  => $this->langOrNull($input['helpTextZh'] ?? '', $input['helpTextEn'] ?? ''),
            'icon'       => $this->stringOrNull($input['icon'] ?? ''),
            'link'       => $link,
            'visible'    => $this->boolInt($input['visible'] ?? true),
            'sort_order' => (int) ($input['sortOrder'] ?? 0),
        );
    }

    /**
     * 追加一条操作日志 / 跟进记录（时间线明细）。
     */
    private function log(int $applicationId, string $action, int $operatorUserId, ?string $remark, ?string $statusFrom, ?string $statusTo): void
    {
        $this->repository->appendFollowLog(array(
            'application_id'   => $applicationId,
            'operator_user_id' => $operatorUserId > 0 ? $operatorUserId : null,
            'action'           => $action,
            'status_from'      => $statusFrom,
            'status_to'        => $statusTo,
            'remark'           => $remark,
        ));
    }

    /**
     * 某申请的时间线（已序列化为后台契约，按时间升序）。
     *
     * @return array<int, array<string, mixed>>
     */
    private function followLogs(int $applicationId): array
    {
        $logs = array();
        foreach ($this->repository->listFollowLogs($applicationId) as $row) {
            $logs[] = CooperationAdminPresenter::followLog($row);
        }

        return $logs;
    }

    /** 当前审核状态（缺省 / 非法回退 pending）。 */
    private function currentStatus(array $row): string
    {
        $status = trim((string) ($row['audit_status'] ?? ''));

        return in_array($status, self::STATUSES, true) ? $status : 'pending';
    }

    /**
     * 校验申请存在，不存在抛 404。
     *
     * @throws BizException
     */
    private function requireApplication(int $applicationId): void
    {
        if ($this->repository->findApplication($applicationId) === null) {
            throw new BizException('申请不存在', Code::NOT_FOUND);
        }
    }

    /** 备注归一：trim + 限长；空 → null。 */
    private function clampRemark(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, self::MAX_REMARK);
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

    /** 当前时间字符串（注入时钟，保测试确定性）。 */
    private function now(): string
    {
        return date('Y-m-d H:i:s', ($this->clock)());
    }
}
