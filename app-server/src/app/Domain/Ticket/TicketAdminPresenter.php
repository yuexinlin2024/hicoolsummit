<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

use App\Common\I18n\Lang;

/**
 * 票务域【后台管理】序列化（DB 行 → 前端 admin 配置契约 · US-106）
 *
 * 纯静态。后台同时编辑中英文，故【可翻译字段不降维】：name/description/benefit 保留 {zh,en} 对象
 * （与 C 端 {@see TicketTypePresenter} 多语言不降维口径一致，但本 presenter 面向【编辑表单】，
 *  对可选字段【始终输出键】（缺失给空串 / 空对象），便于 admin 表单双向绑定——区别于 C 端
 *  「未配则省略键由前端回退默认」的展示口径）。
 *
 *  - {@see ticketType}  → 后台票种配置契约（含 code 编码、supplierTicketCode 必填标识、票面主色/渐变/文字/角标色、
 *    默认角色映射、价格、启停、排序）；
 *  - {@see supplierMap} → 供应商映射 / 异常映射记录契约（供 US-087 查看映射与待补异常）。
 */
final class TicketAdminPresenter
{
    /**
     * 票种行 → 后台票种配置契约。
     *
     * @param array<string, mixed> $row hc_ticket_type 行（name/description/benefit/theme_colors 已解码为数组）
     * @return array<string, mixed>
     */
    public static function ticketType(array $row): array
    {
        $price = self::priceString($row['price'] ?? null);

        return array(
            'id'                 => (string) ($row['ticket_type_id'] ?? ''),
            'code'               => trim((string) ($row['code'] ?? '')),
            'supplierTicketCode' => trim((string) ($row['supplier_ticket_code'] ?? '')),
            'name'               => Lang::normalize($row['name'] ?? null),
            'description'        => Lang::normalize($row['description'] ?? null),
            'benefit'            => self::benefitText($row['benefit'] ?? null),
            'defaultRoleCode'    => trim((string) ($row['default_role_code'] ?? '')),
            'themeColors'        => self::themeColors($row['theme_colors'] ?? null),
            'price'              => $price,
            'isFree'             => $price === '',
            'sortOrder'          => (int) ($row['sort_order'] ?? 0),
            'enabled'            => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 供应商映射记录行 → 后台映射契约。
     *
     * @param array<string, mixed> $row hc_ticket_supplier_map 行
     * @return array{id: string, supplierTicketCode: string, ticketTypeId: string, status: string, hitCount: int, remark: string, lastSeenAt: string}
     */
    public static function supplierMap(array $row): array
    {
        $ticketTypeId = (int) ($row['ticket_type_id'] ?? 0);

        return array(
            'id'                 => (string) ($row['map_id'] ?? ''),
            'supplierTicketCode' => trim((string) ($row['supplier_ticket_code'] ?? '')),
            'ticketTypeId'       => $ticketTypeId > 0 ? (string) $ticketTypeId : '',
            'status'             => trim((string) ($row['status'] ?? '')),
            'hitCount'           => (int) ($row['hit_count'] ?? 0),
            'remark'             => trim((string) ($row['remark'] ?? '')),
            'lastSeenAt'         => trim((string) ($row['last_seen_at'] ?? '')),
        );
    }

    /**
     * 票面主题色 → 后台编辑契约（始终输出全部字段，缺失给空串便于表单绑定）。
     *
     * 形态 = C 端 {@see TicketThemeResolver}（primary/gradient/textColor）+ 后台超集 badgeColor（角标色）。
     * 渐变以 [from,to] 两元素数组表达（任一缺失给空串，保持二元结构便于前端取色）。
     *
     * @param mixed $themeColors hc_ticket_type.theme_colors（已解码数组 / JSON 字符串 / null）
     * @return array{primary: string, gradient: array{0: string, 1: string}, textColor: string, badgeColor: string}
     */
    private static function themeColors(mixed $themeColors): array
    {
        if (is_string($themeColors)) {
            $decoded     = json_decode($themeColors, true);
            $themeColors = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($themeColors)) {
            $themeColors = array();
        }

        $gradient = $themeColors['gradient'] ?? null;
        $from     = is_array($gradient) ? self::trimString($gradient[0] ?? null) : '';
        $to       = is_array($gradient) ? self::trimString($gradient[1] ?? null) : '';

        return array(
            'primary'    => self::trimString($themeColors['primary'] ?? null),
            'gradient'   => array($from, $to),
            'textColor'  => self::trimString($themeColors['textColor'] ?? null),
            'badgeColor' => self::trimString($themeColors['badgeColor'] ?? null),
        );
    }

    /**
     * 权益归一为单个 {zh,en}（后台按单条权益文本编辑）：
     *  - 单 {zh,en} 对象 → 直接 normalize；
     *  - 列表 [{zh,en}, ...] → 取首个非空项（兼容 US-038 写入的列表形态，编辑时降为单条）；
     *  - 空 / 非数组 → 空 {zh,en}。
     *
     * @param mixed $benefit hc_ticket_type.benefit（已解码数组 / JSON 字符串 / null）
     * @return array{zh: string, en: string}
     */
    private static function benefitText(mixed $benefit): array
    {
        if (is_string($benefit)) {
            $decoded = json_decode($benefit, true);
            $benefit = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($benefit) || $benefit === array()) {
            return array('zh' => '', 'en' => '');
        }

        // 单 {zh,en} 对象。
        if (array_key_exists('zh', $benefit) || array_key_exists('en', $benefit)) {
            return Lang::normalize($benefit);
        }

        // 列表：取首个非空项。
        foreach ($benefit as $item) {
            $normalized = Lang::normalize($item);
            if ($normalized['zh'] !== '' || $normalized['en'] !== '') {
                return $normalized;
            }
        }

        return array('zh' => '', 'en' => '');
    }

    /**
     * 价格归一为不含币种符号的金额串（999.00 → '999'，1299.50 → '1299.5'）；空 / 非数值 / ≤0 → ''（免费）。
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

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * 归一为去空白字符串：标量 → trim 后字符串，其余 → ''。
     *
     * @param mixed $value
     */
    private static function trimString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
