<?php

declare(strict_types=1);

namespace App\Domain\Invite;

/**
 * 邀请域【后台运营】序列化（DB 行 → 前端 admin 契约 · US-110 / admin US-095/096）
 *
 * 纯静态。面向后台管理列表 / 编辑表单与导出，对【可选字段始终输出键】（缺失给空串），便于 admin 表单双向绑定
 * 与导出列对齐（同 {@see \App\Domain\Cooperation\CooperationAdminPresenter} 口径，区别于 C 端
 * {@see InvitePresenter}「未配则省略键由前端回退默认」的展示口径）。
 *
 *  - {@see staffRelation} ：内部员工账号关联编辑契约（姓名/部门/工号/手机/user_id/状态/备注）；
 *  - {@see inviteRecord}  ：邀请记录全量查询契约（含归因快照 / 被邀请状态 / 成功时间，始终输出键）；
 *  - {@see exportColumns}：导出列定义（key + {zh,en} 标签，覆盖 Open Questions §6「字段范围」，
 *    格式（CSV/Excel）由前端按 columns + rows 生成，后端保持格式无关）。
 */
final class InviteAdminPresenter
{
    /** 合法被邀请状态（对齐 C 端 InviteStatus），未知值兜底 not_visited。 */
    private const STATUSES = array('not_visited', 'visited', 'registered');

    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 批量序列化内部员工账号关联行。
     *
     * @param array<int, mixed> $rows hc_staff_account_relation 行列表
     * @return array<int, array<string, mixed>>
     */
    public static function staffRelationList(array $rows): array
    {
        $list = array();
        foreach ($rows as $row) {
            if (is_array($row)) {
                $list[] = self::staffRelation($row);
            }
        }

        return $list;
    }

    /**
     * 内部员工账号关联行 → 后台编辑契约（始终输出键）。
     *
     * @param array<string, mixed> $row hc_staff_account_relation 行
     * @return array<string, mixed>
     */
    public static function staffRelation(array $row): array
    {
        return array(
            'id'         => (string) ($row['id'] ?? ''),
            'staffName'  => self::str($row['staff_name'] ?? null),
            'department' => self::str($row['department'] ?? null),
            'staffNo'    => self::str($row['staff_no'] ?? null),
            'mobile'     => self::str($row['mobile'] ?? null),
            'userId'     => self::idStr($row['user_id'] ?? null),
            'status'     => (int) ($row['status'] ?? 1),
            'remark'     => self::str($row['remark'] ?? null),
            'createdAt'  => self::str($row['created_at'] ?? null),
            'updatedAt'  => self::str($row['updated_at'] ?? null),
        );
    }

    /**
     * 批量序列化邀请记录行（全量查询 / 导出）。
     *
     * @param array<int, mixed> $rows hc_invite_record 行列表
     * @return array<int, array<string, mixed>>
     */
    public static function inviteRecordList(array $rows): array
    {
        $list = array();
        foreach ($rows as $row) {
            if (is_array($row)) {
                $list[] = self::inviteRecord($row);
            }
        }

        return $list;
    }

    /**
     * 邀请记录行 → 后台全量查询契约（含归因快照，始终输出键，区别于 C 端 InvitePresenter 省略键）。
     *
     * @param array<string, mixed> $row hc_invite_record 行
     * @return array<string, mixed>
     */
    public static function inviteRecord(array $row): array
    {
        return array(
            'id'              => (string) ($row['id'] ?? ''),
            'inviteCode'      => self::str($row['invite_code'] ?? null),
            'inviterUserId'   => self::idStr($row['inviter_user_id'] ?? null),
            'isInternalStaff' => (bool) ((int) ($row['is_internal_staff'] ?? 0)),
            'staffName'       => self::str($row['staff_name'] ?? null),
            'department'      => self::str($row['staff_department'] ?? null),
            'pageType'        => self::str($row['page_type'] ?? null),
            'lang'            => self::str($row['lang'] ?? null) !== '' ? self::str($row['lang'] ?? null) : 'zh',
            'targetPage'      => self::str($row['target_page'] ?? null),
            'status'          => self::normalizeStatus($row['visit_status'] ?? ''),
            'succeededAt'     => self::str($row['success_at'] ?? null),
            'createdAt'       => self::str($row['created_at'] ?? null),
        );
    }

    /**
     * 邀请记录导出列定义（key 与 {@see inviteRecord} 输出键对齐；{zh,en} 标签）。
     *
     * 覆盖 Open Questions §6「邀请记录导出字段范围」；导出格式（CSV/Excel）未决 → 后端返回 columns + rows
     * 由前端按需生成文件，保持格式无关。
     *
     * @return array<int, array{key: string, label: array{zh: string, en: string}}>
     */
    public static function exportColumns(): array
    {
        return array(
            array('key' => 'inviteCode',      'label' => array('zh' => '邀请码', 'en' => 'Invite Code')),
            array('key' => 'inviterUserId',   'label' => array('zh' => '邀请人账号', 'en' => 'Inviter')),
            array('key' => 'isInternalStaff', 'label' => array('zh' => '是否内部员工', 'en' => 'Internal Staff')),
            array('key' => 'staffName',       'label' => array('zh' => '员工姓名', 'en' => 'Staff Name')),
            array('key' => 'department',      'label' => array('zh' => '部门', 'en' => 'Department')),
            array('key' => 'pageType',        'label' => array('zh' => '页面类型', 'en' => 'Page Type')),
            array('key' => 'lang',            'label' => array('zh' => '语种', 'en' => 'Language')),
            array('key' => 'targetPage',      'label' => array('zh' => '跳转页面', 'en' => 'Target Page')),
            array('key' => 'status',          'label' => array('zh' => '被邀请状态', 'en' => 'Invite Status')),
            array('key' => 'createdAt',       'label' => array('zh' => '发起时间', 'en' => 'Created At')),
            array('key' => 'succeededAt',     'label' => array('zh' => '成功时间', 'en' => 'Succeeded At')),
        );
    }

    /** 归一被邀请状态：合法集合内原样返回，否则兜底 not_visited。 */
    private static function normalizeStatus(mixed $value): string
    {
        $status = is_string($value) ? trim($value) : '';

        return in_array($status, self::STATUSES, true) ? $status : 'not_visited';
    }

    /** 标量归一为去空白字符串：标量 → trim 后字符串，其余（null/数组）→ ''。 */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** id 归一为字符串：正整数 → 字符串，0 / null / 非法 → ''（前端据空判未回写 user_id / 游客）。 */
    private static function idStr(mixed $value): string
    {
        $id = (int) $value;

        return $id > 0 ? (string) $id : '';
    }
}
