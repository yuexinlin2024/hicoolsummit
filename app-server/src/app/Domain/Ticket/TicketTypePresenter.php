<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

use App\Common\I18n\Lang;

/**
 * 票种序列化（DB 行 → 前端契约 · US-038）
 *
 * 纯静态，前端 `app/types/ticket.ts` 的 `TicketType` 契约对位（camelCase）。
 *
 * ⚠️【多语言不降维】票种 name/description/benefits 在前端契约里是 `LangText`（{zh,en}）/ `LangText[]`，
 *    由前端 pickText 客户端取值——故本 presenter【保留 {zh,en} 对象】，不过 Lang::serializeRow 降维
 *    （与首页配置 / 活动域同例外，判断锚点 = 前端 types 字段是 string 降维还是 LangText 保留）。
 *
 * 可选字段（description/themeColors/benefits/price/supplierTicketCode）值为空时【不输出该键】
 * （对齐契约可选语义：未配 themeColors 由前端回退品牌默认主题，见 {@see TicketThemeResolver}）。
 * 免费票（price 为空 / ≤0）置 isFree=true 且不输出 price；defaultRoleCode 缺省回退 audience。
 */
final class TicketTypePresenter
{
    /** 默认角色（票种未配 default_role_code 时回退；注册态 ≥ 观众）。 */
    private const DEFAULT_ROLE = 'audience';

    /**
     * 票种行 → 前端 TicketType 契约。
     *
     * @param array<string, mixed> $row hc_ticket_type 行（name/description/benefit/theme_colors 已解码为数组）
     * @return array<string, mixed> 前端 TicketType 契约
     */
    public static function toApi(array $row): array
    {
        $roleCode = trim((string) ($row['default_role_code'] ?? ''));

        $ticketType = array(
            'id'              => (string) ($row['ticket_type_id'] ?? ''),
            'name'            => Lang::normalize($row['name'] ?? null),
            'defaultRoleCode' => $roleCode !== '' ? $roleCode : self::DEFAULT_ROLE,
        );

        // 说明（AC「说明({zh,en})」）：有值才输出（前端 TicketType 未声明此键，多余字段无害）。
        $description = Lang::normalize($row['description'] ?? null);
        if ($description['zh'] !== '' || $description['en'] !== '') {
            $ticketType['description'] = $description;
        }

        // 权益 LangText[]：有值才输出。
        $benefits = self::benefits($row['benefit'] ?? null);
        if ($benefits !== array()) {
            $ticketType['benefits'] = $benefits;
        }

        // 票面主题色：仅在确有配置时输出（未配置由前端回退品牌默认主题）。
        $themeColors = TicketThemeResolver::resolveColors($row['theme_colors'] ?? null);
        if ($themeColors !== null) {
            $ticketType['themeColors'] = $themeColors;
        }

        // 第三方票种编码：有值才输出（缺失走默认票面兜底并记录异常，见 TicketCatalogService）。
        $supplierCode = trim((string) ($row['supplier_ticket_code'] ?? ''));
        if ($supplierCode !== '') {
            $ticketType['supplierTicketCode'] = $supplierCode;
        }

        // 价格 / 免费：price 为空或 ≤0 视为免费票（不输出 price）。
        $price = self::priceString($row['price'] ?? null);
        if ($price === '') {
            $ticketType['isFree'] = true;
        } else {
            $ticketType['isFree'] = false;
            $ticketType['price']  = $price;
        }

        return $ticketType;
    }

    /**
     * 权益归一为前端 LangText[]：
     *  - 列表（[{zh,en}, ...]）→ 逐项 normalize，过滤全空项；
     *  - 单 {zh,en} 对象 → 包成单元素列表；
     *  - 空 / 非数组 → 空数组。
     *
     * @param mixed $benefit hc_ticket_type.benefit（已解码数组 / JSON 字符串 / null）
     * @return array<int, array{zh: string, en: string}>
     */
    private static function benefits(mixed $benefit): array
    {
        if (is_string($benefit)) {
            $decoded = json_decode($benefit, true);
            $benefit = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($benefit) || $benefit === array()) {
            return array();
        }

        // 单 {zh,en} 对象（含 zh 或 en 键）→ 包成单元素列表。
        if (array_key_exists('zh', $benefit) || array_key_exists('en', $benefit)) {
            $single = Lang::normalize($benefit);

            return ($single['zh'] !== '' || $single['en'] !== '') ? array($single) : array();
        }

        $out = array();
        foreach ($benefit as $item) {
            $normalized = Lang::normalize($item);
            if ($normalized['zh'] !== '' || $normalized['en'] !== '') {
                $out[] = $normalized;
            }
        }

        return $out;
    }

    /**
     * 价格归一为不含币种符号的金额串（如 999.00 → '999'，1299.50 → '1299.5'）；
     * 空 / 非数值 / ≤0 → ''（视为免费票）。
     *
     * @param mixed $price hc_ticket_type.price（DECIMAL 字符串 / 数值 / null）
     */
    private static function priceString(mixed $price): string
    {
        if ($price === null || $price === '' || !is_numeric($price)) {
            return '';
        }
        $value = (float) $price;
        if ($value <= 0.0) {
            return '';
        }

        // 去除多余的尾随 0 与小数点（DECIMAL 默认两位小数）。
        $formatted = number_format($value, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
