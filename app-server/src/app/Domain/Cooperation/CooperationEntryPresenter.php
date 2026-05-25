<?php

declare(strict_types=1);

namespace App\Domain\Cooperation;

use App\Common\I18n\Lang;

/**
 * 合作入口配置序列化（DB 行 → 前端契约 · US-064 AC#4）
 *
 * 纯静态，前端 `types/cooperation.ts` 的 `CooperationEntry` 契约对位（camelCase）：
 *  - type(entry_key) / title / desc?(subtitle) / helpText?(help_text) / icon? / link / visible / sortOrder。
 *
 * ⚠️【多语言不降维】入口标题/副标题/帮助文案在前端契约里是 `LangText`（{zh,en}），由前端 pickText
 *    客户端取值——故本 presenter【保留 {zh,en} 对象】，不过 Lang::serializeRow 降维（判断锚点同既有：
 *    前端 types 字段是 string 降维 / LangText 保留）。
 *
 * 可选字段（desc/helpText/icon）值为空时【不输出该键】（对齐契约可选语义与 mock「desc 缺省」边界）。
 * helpText 为 AC#4 明列的「帮助文案」返回项，前端 CooperationEntry 以可选 `helpText?` 承载（超集）。
 */
final class CooperationEntryPresenter
{
    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 入口配置行 → 前端 CooperationEntry 契约。
     *
     * @param array<string, mixed> $row hc_cooperation_entry_config 行（JSON 列已解码为数组）
     * @return array<string, mixed> 前端 CooperationEntry 契约
     */
    public static function toApi(array $row): array
    {
        $entry = array(
            'type'      => trim((string) ($row['entry_key'] ?? '')),
            'title'     => Lang::normalize($row['title'] ?? null),
            'link'      => trim((string) ($row['link'] ?? '')),
            'visible'   => (bool) (int) ($row['visible'] ?? 0),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
        );

        self::putLang($entry, 'desc', $row['subtitle'] ?? null);
        self::putLang($entry, 'helpText', $row['help_text'] ?? null);

        $icon = trim((string) ($row['icon'] ?? ''));
        if ($icon !== '') {
            $entry['icon'] = $icon;
        }

        return $entry;
    }

    /**
     * 把可翻译字段写入目标数组：归一为 {zh,en}，全空则不写入该键（可选 LangText 字段统一口径）。
     *
     * @param array<string, mixed> $target
     * @param mixed                $value
     */
    private static function putLang(array &$target, string $key, mixed $value): void
    {
        $lang = Lang::normalize($value);
        if ($lang['zh'] !== '' || $lang['en'] !== '') {
            $target[$key] = $lang;
        }
    }
}
