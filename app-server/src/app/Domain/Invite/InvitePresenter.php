<?php

declare(strict_types=1);

namespace App\Domain\Invite;

/**
 * 邀请记录行 → 前端 InviteRecord 契约序列化器（纯静态）
 *
 * 把 hc_invite_record 行（snake_case 列名）降维为前端 `types/invite.ts` 的 `InviteRecord`（camelCase），
 * 覆盖 US-045 AC 归因字段：是否内部员工 / 姓名 / 部门 / 页面类型 / 语种 / 跳转页面 / 被邀请状态 / 成功时间：
 *  - visit_status → status（被邀请状态：not_visited/visited/registered，未知值兜底 not_visited）；
 *  - is_internal_staff → isInternalStaff（生成时归因快照，恒输出布尔）；
 *  - 可空字段（remark/staff_name/staff_department/success_at）为空则【省略】键（与前端可选字段契约一致，
 *    内部员工才有 staffName/department，注册成功才有 succeededAt）。
 *
 * 「我的邀请记录」US-045 列表统一经此序列化（与 {@see \App\Domain\User\UserPresenter} 同口径：纯静态、camelCase、
 *  展示出参就绪）；前端 request.ts 不做 snake/camel 转换，故此处必须直出 camelCase。
 */
final class InvitePresenter
{
    /** 合法被邀请状态（对齐前端 InviteStatus），未知值兜底 not_visited。 */
    private const STATUSES = array('not_visited', 'visited', 'registered');

    /**
     * 批量序列化邀请记录行（跳过非数组元素，防御裸结果）。
     *
     * @param array<int, mixed> $rows hc_invite_record 行列表
     * @return array<int, array<string, mixed>> 前端 InviteRecord[]
     */
    public static function toApiList(array $rows): array
    {
        $list = array();
        foreach ($rows as $row) {
            if (is_array($row)) {
                $list[] = self::toApi($row);
            }
        }

        return $list;
    }

    /**
     * 单行序列化。
     *
     * @param array<string, mixed> $row hc_invite_record 行
     * @return array<string, mixed> 前端 InviteRecord 契约
     */
    public static function toApi(array $row): array
    {
        $api = array(
            'id'              => (string) ($row['id'] ?? ''),
            'pageType'        => (string) ($row['page_type'] ?? ''),
            'lang'            => (string) ($row['lang'] ?? 'zh'),
            'targetPage'      => (string) ($row['target_page'] ?? ''),
            'status'          => self::normalizeStatus($row['visit_status'] ?? ''),
            'isInternalStaff' => (bool) ((int) ($row['is_internal_staff'] ?? 0)),
            'createdAt'       => (string) ($row['created_at'] ?? ''),
        );

        $remark = self::nullableText($row['remark'] ?? null);
        if ($remark !== null) {
            $api['remark'] = $remark;
        }

        $staffName = self::nullableText($row['staff_name'] ?? null);
        if ($staffName !== null) {
            $api['staffName'] = $staffName;
        }

        $department = self::nullableText($row['staff_department'] ?? null);
        if ($department !== null) {
            $api['department'] = $department;
        }

        $succeededAt = self::nullableText($row['success_at'] ?? null);
        if ($succeededAt !== null) {
            $api['succeededAt'] = $succeededAt;
        }

        return $api;
    }

    /** 归一被邀请状态：合法集合内原样返回，否则兜底 not_visited。 */
    private static function normalizeStatus(mixed $value): string
    {
        $status = is_string($value) ? trim($value) : '';

        return in_array($status, self::STATUSES, true) ? $status : 'not_visited';
    }

    /** 把可能为空的文本归一为 string|null（空串 / 纯空白视作无值 → 由上层省略键）。 */
    private static function nullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $text : null;
    }

    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }
}
