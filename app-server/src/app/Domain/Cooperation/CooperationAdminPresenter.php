<?php

declare(strict_types=1);

namespace App\Domain\Cooperation;

use App\Common\I18n\Lang;

/**
 * 合作域【后台运营】序列化（DB 行 → 前端 admin 契约 · US-108 / admin US-092）
 *
 * 纯静态。面向后台管理列表 / 详情 / 编辑表单，对【可选字段始终输出键】（缺失给空串 / 空 {zh,en}），
 * 便于 admin 表单双向绑定（同 {@see \App\Domain\Ticket\TicketAdminPresenter} 口径，区别于 C 端
 * 「未配则省略键由前端回退默认」的展示口径）。入口配置的可翻译字段【不降维】保留 {zh,en}
 * （title/subtitle/helpText 后台双语编辑）；申请的联系人 / payload 为单语言用户录入，原样透传。
 *
 *  - {@see application} ：合作申请处理契约（类型 / payload / 联系字段 / 状态 / 跟进人 / 处理人 / 联系时间）；
 *  - {@see followLog}   ：跟进记录 / 操作日志时间线项；
 *  - {@see entry}       ：合作入口配置编辑契约（显隐/排序/跳转/图标/zh-en 文案）。
 */
final class CooperationAdminPresenter
{
    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 合作申请行 → 后台处理契约。
     *
     * @param array<string, mixed> $row hc_cooperation_application 行（content_payload 已解码为数组）
     * @return array<string, mixed>
     */
    public static function application(array $row): array
    {
        $payload = $row['content_payload'] ?? null;
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($payload)) {
            $payload = array();
        }

        return array(
            'id'              => (string) ($row['application_id'] ?? ''),
            'applicationType' => trim((string) ($row['application_type'] ?? '')),
            'contentPayload'  => $payload,
            'contactName'     => self::str($row['contact_name'] ?? null),
            'contactMobile'   => self::str($row['contact_mobile'] ?? null),
            'contactEmail'    => self::str($row['contact_email'] ?? null),
            'contactCompany'  => self::str($row['contact_company'] ?? null),
            'submitterUserId' => self::idStr($row['submitter_user_id'] ?? null),
            'status'          => trim((string) ($row['audit_status'] ?? '')),
            'rejectReason'    => self::str($row['reject_reason'] ?? null),
            'followRemark'    => self::str($row['follow_remark'] ?? null),
            'assigneeUserId'  => self::idStr($row['assignee_user_id'] ?? null),
            'firstContactAt'  => self::str($row['first_contact_at'] ?? null),
            'lastContactAt'   => self::str($row['last_contact_at'] ?? null),
            'processedAt'     => self::str($row['processed_at'] ?? null),
            'processedBy'     => self::idStr($row['processed_by'] ?? null),
            'createdAt'       => self::str($row['created_at'] ?? null),
            'updatedAt'       => self::str($row['updated_at'] ?? null),
        );
    }

    /**
     * 跟进记录 / 操作日志行 → 时间线项契约。
     *
     * @param array<string, mixed> $row hc_cooperation_follow_log 行
     * @return array{id: string, applicationId: string, operatorUserId: string, action: string, statusFrom: string, statusTo: string, remark: string, createdAt: string}
     */
    public static function followLog(array $row): array
    {
        return array(
            'id'             => (string) ($row['log_id'] ?? ''),
            'applicationId'  => self::idStr($row['application_id'] ?? null),
            'operatorUserId' => self::idStr($row['operator_user_id'] ?? null),
            'action'         => trim((string) ($row['action'] ?? '')),
            'statusFrom'     => self::str($row['status_from'] ?? null),
            'statusTo'       => self::str($row['status_to'] ?? null),
            'remark'         => self::str($row['remark'] ?? null),
            'createdAt'      => self::str($row['created_at'] ?? null),
        );
    }

    /**
     * 合作入口配置行 → 后台编辑契约（多语言不降维，始终输出键）。
     *
     * @param array<string, mixed> $row hc_cooperation_entry_config 行（JSON 列已解码为数组）
     * @return array<string, mixed>
     */
    public static function entry(array $row): array
    {
        return array(
            'id'        => (string) ($row['entry_id'] ?? ''),
            'type'      => trim((string) ($row['entry_key'] ?? '')),
            'title'     => Lang::normalize($row['title'] ?? null),
            'subtitle'  => Lang::normalize($row['subtitle'] ?? null),
            'helpText'  => Lang::normalize($row['help_text'] ?? null),
            'icon'      => self::str($row['icon'] ?? null),
            'link'      => self::str($row['link'] ?? null),
            'visible'   => (bool) (int) ($row['visible'] ?? 0),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
        );
    }

    /** 标量归一为去空白字符串：标量 → trim 后字符串，其余（null/数组）→ ''。 */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** id 归一为字符串：正整数 → 字符串，0 / null / 非法 → ''（前端据空判未分配 / 游客提交）。 */
    private static function idStr(mixed $value): string
    {
        $id = (int) $value;

        return $id > 0 ? (string) $id : '';
    }
}
