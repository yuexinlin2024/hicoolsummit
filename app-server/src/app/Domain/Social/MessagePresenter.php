<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\I18n\Lang;

/**
 * 联系记录行 → 前端联系记录契约序列化器（纯静态）
 *
 * 把 hc_message 行降维为前端 `types/social.ts` 的 `MessageRecord`（message-list 列表 + message-detail 详情共用）：
 *  - 可翻译展示字段（fromCompany/summary/fromTitle/source/fullContent/handler）保留 {zh,en}
 *    （前端 pickText 客户端取值，判断「不降维」锚点同既有：前端 types 字段为 LangText → 保留 {zh,en}）；
 *    fromCompany/summary 为契约必填字段 → 恒输出（归一空 {zh,en}）；fromName 为人名（单语言）；
 *  - category 归一到 guest/audience/card_request（未知回退 audience）、status 归一到四态（未知回退 pending）；
 *  - read 由 is_read（1/0）派生布尔；createdAt/resolvedAt 归一为分钟精度 'Y-m-d H:i'；
 *  - contactType（§3.9.1 联系方式类型）/ fromIdentityTags / contact 等可选字段空值【不输出该键】
 *    （对齐前端 `?:` 与「列表用摘要、详情用富字段、缺失即隐藏」约定）。
 *
 * 列表与详情返回同一形态（前端按页面取所需子集，与 mock messageListMock/messageDetailMock 同口径）。
 */
final class MessagePresenter
{
    /** 联系记录分类白名单；未知回退 audience。 */
    private const CATEGORIES = array('guest', 'audience', 'card_request');

    /** 处理状态白名单；未知回退 pending。 */
    private const STATUSES = array('pending', 'following', 'done', 'closed');

    /**
     * @param array<string, mixed> $row hc_message 行（JSON 列已解码为数组）
     * @return array<string, mixed> 前端 MessageRecord 契约（camelCase）
     */
    public static function toApi(array $row): array
    {
        $api = array(
            'id'          => (string) ($row['message_id'] ?? ''),
            'category'    => self::normalize($row['category'] ?? 'audience', self::CATEGORIES, 'audience'),
            'fromName'    => (string) ($row['from_name'] ?? ''),
            'fromCompany' => Lang::normalize($row['from_company'] ?? null),
            'summary'     => Lang::normalize($row['summary'] ?? null),
            'status'      => self::normalize($row['status'] ?? 'pending', self::STATUSES, 'pending'),
            'createdAt'   => self::minute((string) ($row['created_at'] ?? '')),
            'read'        => (int) ($row['is_read'] ?? 0) === 1,
        );

        $contactType = trim((string) ($row['contact_type'] ?? ''));
        if ($contactType !== '') {
            $api['contactType'] = $contactType;
        }

        self::putLang($api, 'fromTitle', $row['from_title'] ?? null);

        $tags = self::stringList($row['from_identity_tags'] ?? array());
        if ($tags !== array()) {
            $api['fromIdentityTags'] = $tags;
        }

        self::putLang($api, 'source', $row['source'] ?? null);
        self::putLang($api, 'fullContent', $row['full_content'] ?? null);

        $contact = self::buildContact($row['contact'] ?? null);
        if ($contact !== array()) {
            $api['contact'] = $contact;
        }

        $exchangeStatus = trim((string) ($row['exchange_status'] ?? ''));
        if ($exchangeStatus !== '') {
            $api['exchangeStatus'] = $exchangeStatus;
        }

        $resolvedAt = trim((string) ($row['resolved_at'] ?? ''));
        if ($resolvedAt !== '') {
            $api['resolvedAt'] = self::minute($resolvedAt);
        }

        self::putLang($api, 'handler', $row['handler'] ?? null);

        return $api;
    }

    /** 归一枚举到白名单，未知回退给定缺省值。 */
    private static function normalize(mixed $value, array $allowed, string $fallback): string
    {
        $value = trim((string) $value);

        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    /**
     * 联系方式：仅保留非空子字段（mobile/email/wechat），全空返回空数组（调用方据此省略 contact）。
     *
     * @param mixed $contact contact JSON（数组 / JSON 字符串 / null）
     * @return array<string, string>
     */
    private static function buildContact(mixed $contact): array
    {
        $contact = self::asArray($contact);

        $out = array();
        foreach (array('mobile', 'email', 'wechat') as $key) {
            if (!array_key_exists($key, $contact)) {
                continue;
            }
            $value = trim((string) $contact[$key]);
            if ($value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * 把一个可翻译字段写入出参：仅当 {zh,en} 至少一项非空才写入（否则省略该键）。
     *
     * @param array<string, mixed> $api
     * @param mixed                $field
     */
    private static function putLang(array &$api, string $key, mixed $field): void
    {
        $lang = Lang::normalize($field);
        if ($lang['zh'] !== '' || $lang['en'] !== '') {
            $api[$key] = $lang;
        }
    }

    /**
     * 归一为字符串数组：接受 PHP 数组（契约形态）或 JSON 字符串（防御历史/裸行），过滤空串。
     *
     * @param mixed $value
     * @return string[]
     */
    private static function stringList(mixed $value): array
    {
        $value = self::asArray($value);

        $list = array();
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $list[] = $item;
            }
        }

        return $list;
    }

    /** 归一为数组：JSON 字符串解码、数组原样、其余空数组。 */
    private static function asArray(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : array();
        }

        return is_array($value) ? $value : array();
    }

    /** 日期时间归一为分钟精度 'Y-m-d H:i'（非标准格式原样返回）。 */
    private static function minute(string $dt): string
    {
        $dt = trim($dt);
        if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2})/', $dt, $m) === 1) {
            return $m[1];
        }

        return $dt;
    }

    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }
}
