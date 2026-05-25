<?php

declare(strict_types=1);

namespace App\Domain\Invite;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\Util\AccountFormat;

/**
 * 邀请域【后台运营】服务（内部员工账号关联写 + 邀请记录全量查询 / 导出 · US-110 / admin US-095/096）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see InviteAdminRepository}，便于以内存替身单测）。覆盖：
 *  - listStaffRelations() / saveStaffRelation()：内部员工账号关联【全量读 + 增改写】
 *    （姓名/部门/工号/手机/user_id/状态/备注；手机号过渡键唯一、user_id 回写唯一，AC#1）；
 *  - listInviteRecords()  ：邀请记录【跨用户全量 + 多维筛选】读（不受单邀请人限制，AC#2）；
 *  - exportInviteRecords()：按筛选导出（返回 columns + rows + total，格式无关，覆盖 Open Questions §6，AC#3）。
 *
 * 写操作的【后台运营角色鉴权】是接口层关注点（{@see \App\Api\Admin\Invite} 经 AdminAccessGuard 校验），
 * 本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException} 携明确错误码
 * （必填 / 格式非法 / 手机号或 user_id 唯一冲突 422，资源不存在 404）。
 */
final class InviteAdminService
{
    /** 备注长度上限（对齐 hc_staff_account_relation.remark VARCHAR(512)）。 */
    private const MAX_REMARK = 512;

    public function __construct(
        private readonly InviteAdminRepository $repository,
    ) {
    }

    // ───────────────────────── 内部员工账号关联 ─────────────────────────

    /**
     * 内部员工账号关联列表（按筛选，已序列化为后台契约；含禁用项）。
     *
     * @param array<string, mixed> $filters 见 {@see InviteAdminRepository::listStaffRelations}
     * @return array<int, array<string, mixed>>
     */
    public function listStaffRelations(array $filters = array()): array
    {
        $rows = $this->repository->listStaffRelations($this->normalizeStaffFilters($filters));

        return InviteAdminPresenter::staffRelationList($rows);
    }

    /**
     * 单条内部员工账号关联详情（供编辑表单预填）。
     *
     * @return array<string, mixed>
     * @throws BizException 关联不存在（404）
     */
    public function getStaffRelation(string $relationId): array
    {
        $id  = $this->requireId($relationId, '关联记录不存在');
        $row = $this->repository->findStaffRelation($id);
        if ($row === null) {
            throw new BizException('关联记录不存在', Code::NOT_FOUND);
        }

        return InviteAdminPresenter::staffRelation($row);
    }

    /**
     * 保存内部员工账号关联（空 id → 新增 / 非空 id → 更新）。
     *
     * 校验：姓名必填、手机号必填且格式合法；手机号过渡键【唯一】、user_id 回写【唯一】（更新时排除自身）。
     *
     * @param string               $relationId 关联 id（空串 → 新增）
     * @param array<string, mixed> $input      表单入参（staffName/department/staffNo/mobile/userId/status/remark）
     * @return array{id: string}
     * @throws BizException 姓名 / 手机号为空或格式非法 / 唯一冲突（422）；更新目标不存在（404）
     */
    public function saveStaffRelation(string $relationId, array $input): array
    {
        $staffName = trim((string) ($input['staffName'] ?? ''));
        if ($staffName === '') {
            throw new BizException('请填写员工姓名', Code::BIZ_ERROR);
        }

        $mobile = trim((string) ($input['mobile'] ?? ''));
        if ($mobile === '') {
            throw new BizException('请填写绑定手机号', Code::BIZ_ERROR);
        }
        if (!AccountFormat::isMobile($mobile)) {
            throw new BizException('手机号格式不正确', Code::BIZ_ERROR);
        }

        $userId = $this->parseId((string) ($input['userId'] ?? '')) ?? 0;
        $id     = $this->parseId($relationId);

        // 唯一性校验：手机号过渡键 + user_id 回写键，更新时排除自身。
        $byMobile = $this->repository->findStaffRelationByMobile($mobile);
        if ($byMobile !== null && (int) ($byMobile['id'] ?? 0) !== ($id ?? 0)) {
            throw new BizException('该手机号已关联其他员工', Code::BIZ_ERROR);
        }
        if ($userId > 0) {
            $byUser = $this->repository->findStaffRelationByUserId($userId);
            if ($byUser !== null && (int) ($byUser['id'] ?? 0) !== ($id ?? 0)) {
                throw new BizException('该账号已关联其他员工', Code::BIZ_ERROR);
            }
        }

        $attributes = array(
            'staff_name' => $staffName,
            'department' => $this->stringOrNull($input['department'] ?? ''),
            'staff_no'   => $this->stringOrNull($input['staffNo'] ?? ''),
            'mobile'     => $mobile,
            'user_id'    => $userId > 0 ? $userId : null,
            'status'     => $this->normalizeStatus($input['status'] ?? 1),
            'remark'     => $this->clampRemark($input['remark'] ?? ''),
        );

        if ($id === null) {
            $newId = $this->repository->createStaffRelation($attributes);

            return array('id' => (string) $newId);
        }

        if ($this->repository->findStaffRelation($id) === null) {
            throw new BizException('关联记录不存在', Code::NOT_FOUND);
        }
        $this->repository->updateStaffRelation($id, $attributes);

        return array('id' => (string) $id);
    }

    // ───────────────────────── 邀请记录全量查询 / 导出 ─────────────────────────

    /**
     * 邀请记录全量列表（按筛选，已序列化为后台契约；不受单邀请人限制）。
     *
     * @param array<string, mixed> $filters 见 {@see InviteAdminRepository::listAllInviteRecords}
     * @return array<int, array<string, mixed>>
     */
    public function listInviteRecords(array $filters = array()): array
    {
        $rows = $this->repository->listAllInviteRecords($this->normalizeRecordFilters($filters));

        return InviteAdminPresenter::inviteRecordList($rows);
    }

    /**
     * 按筛选导出邀请记录（返回导出列定义 + 记录行 + 总数；格式无关，前端据此生成 CSV/Excel）。
     *
     * @param array<string, mixed> $filters 同 {@see listInviteRecords}
     * @return array{columns: array<int, array{key: string, label: array{zh: string, en: string}}>, rows: array<int, array<string, mixed>>, total: int}
     */
    public function exportInviteRecords(array $filters = array()): array
    {
        $rows    = $this->repository->listAllInviteRecords($this->normalizeRecordFilters($filters));
        $records = InviteAdminPresenter::inviteRecordList($rows);

        return array(
            'columns' => InviteAdminPresenter::exportColumns(),
            'rows'    => $records,
            'total'   => count($records),
        );
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 归一化员工关联筛选条件（trim 标量，缺省视作不过滤）。
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normalizeStaffFilters(array $filters): array
    {
        return array(
            'name'       => trim((string) ($filters['name'] ?? '')),
            'department' => trim((string) ($filters['department'] ?? '')),
            'mobile'     => trim((string) ($filters['mobile'] ?? '')),
            'status'     => trim((string) ($filters['status'] ?? '')),
        );
    }

    /**
     * 归一化邀请记录筛选条件（trim 标量、邀请人解析为 int，缺省视作不过滤）。
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normalizeRecordFilters(array $filters): array
    {
        return array(
            'successFrom'     => trim((string) ($filters['successFrom'] ?? '')),
            'successTo'       => trim((string) ($filters['successTo'] ?? '')),
            'dateFrom'        => trim((string) ($filters['dateFrom'] ?? '')),
            'dateTo'          => trim((string) ($filters['dateTo'] ?? '')),
            'inviterUserId'   => $this->parseId((string) ($filters['inviterUserId'] ?? '')) ?? 0,
            'isInternalStaff' => $this->normalizeTriBool($filters['isInternalStaff'] ?? ''),
            'staffName'       => trim((string) ($filters['staffName'] ?? '')),
            'department'      => trim((string) ($filters['department'] ?? '')),
            'pageType'        => trim((string) ($filters['pageType'] ?? '')),
            'lang'            => trim((string) ($filters['lang'] ?? '')),
            'visitStatus'     => trim((string) ($filters['visitStatus'] ?? '')),
        );
    }

    /** 关联状态归一为 1/0（接受 bool / '1' / 1 等，缺省 1=正常）。 */
    private function normalizeStatus(mixed $value): int
    {
        if ($value === '' || $value === null) {
            return 1;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }

    /**
     * 三态布尔筛选归一：'1'/true → '1'，'0'/false（显式）→ '0'，空 → ''（不过滤）。
     */
    private function normalizeTriBool(mixed $value): string
    {
        if ($value === '' || $value === null) {
            return '';
        }
        if (is_string($value) && trim($value) === '') {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
    }

    /** 字符串归一：trim 后空串 → null（清空可空列）。 */
    private function stringOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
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
}
