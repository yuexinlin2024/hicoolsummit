<?php

declare(strict_types=1);

namespace App\Domain\Notice;

use App\Common\I18n\Lang;

/**
 * 通知行 → 前端通知契约序列化器（纯静态）
 *
 * 把 hc_notice 行降维为前端 `types/notice.ts` 的 `Notice`：
 *  - 可翻译展示字段（title/content/actionLabel/sender/related 各项/tip）保留 {zh,en}
 *    （前端 pickText 客户端取值，判断「不降维」锚点同既有：前端 types 字段为 LangText → 保留 {zh,en}）；
 *  - type 归一到 §3.9.3 八类（未知回退 system）；read 由 is_read（1/0）派生布尔；
 *  - createdAt 归一为分钟精度 'Y-m-d H:i'（对齐前端 mock 列表相对时间格式）；
 *  - 可选字段空值【不输出该键】（link/actionLabel/tone/icon/sender/related/tip，对齐前端 `?:` 与
 *    「缺失即按 type 默认 / 隐藏」约定）。
 */
final class NoticePresenter
{
    /** 通知类型白名单（§3.9.3 区分颜色与跳转）；未知回退 system。 */
    private const TYPES = array(
        'agenda', 'signup', 'live', 'ticket', 'invite', 'connect', 'card_request', 'system',
    );

    /**
     * @param array<string, mixed> $row hc_notice 行（JSON 列已解码为数组）
     * @return array<string, mixed> 前端 Notice 契约（camelCase）
     */
    public static function toApi(array $row): array
    {
        $api = array(
            'id'        => (string) ($row['notice_id'] ?? ''),
            'type'      => self::normalizeType($row['type'] ?? 'system'),
            'title'     => Lang::normalize($row['title'] ?? null),
            'content'   => Lang::normalize($row['content'] ?? null),
            'read'      => (int) ($row['is_read'] ?? 0) === 1,
            'createdAt' => self::minute((string) ($row['created_at'] ?? '')),
        );

        $link = trim((string) ($row['link'] ?? ''));
        if ($link !== '') {
            $api['link'] = $link;
        }

        self::putLang($api, 'actionLabel', $row['action_label'] ?? null);

        $tone = trim((string) ($row['tone'] ?? ''));
        if ($tone !== '') {
            $api['tone'] = $tone;
        }

        $icon = trim((string) ($row['icon'] ?? ''));
        if ($icon !== '') {
            $api['icon'] = $icon;
        }

        self::putLang($api, 'sender', $row['sender'] ?? null);

        $related = self::buildRelated($row['related'] ?? null);
        if ($related !== array()) {
            $api['related'] = $related;
        }

        self::putLang($api, 'tip', $row['tip'] ?? null);

        return $api;
    }

    /** 归一通知类型到白名单，未知回退 system。 */
    private static function normalizeType(mixed $type): string
    {
        $value = trim((string) $type);

        return in_array($value, self::TYPES, true) ? $value : 'system';
    }

    /**
     * 详情「关联信息」grid（target/object/status 各 {zh,en}）；仅保留确有内容的子键，全空返回空数组。
     *
     * @param mixed $value related JSON（数组 / JSON 字符串 / null）
     * @return array<string, array{zh: string, en: string}>
     */
    private static function buildRelated(mixed $value): array
    {
        $value = self::asArray($value);

        $out = array();
        foreach (array('target', 'object', 'status') as $key) {
            if (!array_key_exists($key, $value)) {
                continue;
            }
            $lang = Lang::normalize($value[$key]);
            if ($lang['zh'] !== '' || $lang['en'] !== '') {
                $out[$key] = $lang;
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

    /** 归一为数组：JSON 字符串解码、数组原样、其余空数组（防御历史/裸行）。 */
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
