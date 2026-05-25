<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 社交域【后台运营】序列化（DB 行 → 前端 admin 契约 · US-109 / admin US-093）
 *
 * 纯静态。面向后台处理池列表 / 详情与联系能力配置编辑表单，对【可选字段始终输出键】（缺失给空串 /
 * 空数组），便于 admin 表单双向绑定（同 {@see \App\Domain\Cooperation\CooperationAdminPresenter} 口径，
 * 区别于 C 端「未配则省略键由前端回退默认」的展示口径）。
 *
 * ⚠️ 处理池是后台运营跟进场景：提交人手机 / 邮箱【不脱敏】原样透传（运营需完整联系方式协助对接，
 * 同 CooperationAdminPresenter 的 contactMobile/contactEmail；区别于 C 端名片展示处的 Mask 脱敏）。
 *
 *  - {@see intention} ：交流意向处理契约（目标 / 类型 / 提交人 / 留言 / 状态 / 跟进人 / 转达 / 关闭 / 处理人）；
 *  - {@see card}      ：联系能力配置编辑契约（公开邮箱 / 留言 / 展示名片 / 身份标签 / 所属主体 / 关联展商）。
 */
final class SocialAdminPresenter
{
    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 交流意向行 → 后台处理契约。
     *
     * @param array<string, mixed> $row hc_intention 行
     * @return array<string, mixed>
     */
    public static function intention(array $row): array
    {
        return array(
            'id'               => (string) ($row['intention_id'] ?? ''),
            'targetType'       => trim((string) ($row['target_type'] ?? '')),
            'targetId'         => self::idStr($row['target_id'] ?? null),
            'intentionType'    => trim((string) ($row['intention_type'] ?? '')),
            'submitterUserId'  => self::idStr($row['submitter_user_id'] ?? null),
            'submitterName'    => self::str($row['submitter_name'] ?? null),
            'submitterCompany' => self::str($row['submitter_company'] ?? null),
            'submitterTitle'   => self::str($row['submitter_title'] ?? null),
            'submitterEmail'   => self::str($row['submitter_email'] ?? null),
            'submitterMobile'  => self::str($row['submitter_mobile'] ?? null),
            'message'          => self::str($row['message'] ?? null),
            'purpose'          => self::str($row['purpose'] ?? null),
            'status'           => self::status($row['process_status'] ?? null),
            'assigneeUserId'   => self::idStr($row['assignee_user_id'] ?? null),
            'deliveredAt'      => self::str($row['delivered_at'] ?? null),
            'processRemark'    => self::str($row['process_remark'] ?? null),
            'closeReason'      => self::str($row['close_reason'] ?? null),
            'processedAt'      => self::str($row['processed_at'] ?? null),
            'processedBy'      => self::idStr($row['processed_by'] ?? null),
            'createdAt'        => self::str($row['created_at'] ?? null),
            'updatedAt'        => self::str($row['updated_at'] ?? null),
        );
    }

    /**
     * 名片配置行 → 后台联系能力配置编辑契约（始终输出键，便于表单双向绑定）。
     *
     * @param array<string, mixed> $row hc_audience_card 行（identity_tags 已解码为数组）
     * @return array<string, mixed>
     */
    public static function card(array $row): array
    {
        return array(
            'userId'             => self::idStr($row['user_id'] ?? null),
            'publicEmail'        => self::str($row['public_email'] ?? null),
            'allowMessage'       => self::boolOf($row['allow_message'] ?? 0),
            'allowContact'       => self::boolOf($row['allow_contact'] ?? 0),
            'publishStatus'      => self::boolOf($row['publish_status'] ?? 0),
            'cardStatus'         => trim((string) ($row['card_status'] ?? 'active')),
            'cardVisibilityScope' => trim((string) ($row['card_visibility_scope'] ?? 'public')),
            'identityTags'       => self::stringList($row['identity_tags'] ?? null),
            'affiliatedEntity'   => self::str($row['affiliated_entity'] ?? null),
            'relatedExhibitorId' => self::idStr($row['related_exhibitor_id'] ?? null),
        );
    }

    /** 处理状态归一到白名单（pending/delivered/completed/closed），未知 / 空回退 pending。 */
    private static function status(mixed $value): string
    {
        $status = trim((string) $value);

        return in_array($status, array('pending', 'delivered', 'completed', 'closed'), true) ? $status : 'pending';
    }

    /** 字符串列表归一：数组 → 去空白非空字符串数组（去重保序）；其余 → 空数组。 */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return array();
        }

        $out = array();
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $text = trim((string) $item);
            if ($text !== '' && !in_array($text, $out, true)) {
                $out[] = $text;
            }
        }

        return $out;
    }

    /** 标量归一为去空白字符串：标量 → trim 后字符串，其余（null/数组）→ ''。 */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** TINYINT / 布尔归一为 bool（1/true → true）。 */
    private static function boolOf(mixed $value): bool
    {
        return (bool) (int) $value;
    }

    /** id 归一为字符串：正整数 → 字符串，0 / null / 非法 → ''（前端据空判未分配 / 游客提交）。 */
    private static function idStr(mixed $value): string
    {
        $id = (int) $value;

        return $id > 0 ? (string) $id : '';
    }
}
