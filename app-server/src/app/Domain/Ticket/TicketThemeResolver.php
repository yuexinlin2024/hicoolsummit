<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 票面主题色解析（US-038 票面视觉）
 *
 * 纯静态，前端 `app/types/ticket.ts` 的 `TicketThemeColors`（{primary?, gradient?, textColor?}）对位，
 * 与前端 `app/utils/ticketTheme.ts` 的兜底口径一致：
 *  - resolveColors()：把 DB 主题色配置对象归一为 {primary?, gradient?, textColor?}，未配置任一字段 → null
 *    （前端 TicketType.themeColors 为可选，未下发即由前端 resolveTicketTheme 回退品牌默认主题，
 *     故 presenter 仅在「确有配置」时输出 themeColors 键，对齐可选字段缺失边界）；
 *  - defaultColors()：品牌默认票面主题（对齐前端 ticketTheme.ts：primary #4f46e5 / 渐变 #4f46e5→#2563eb / 白字），
 *    供第三方票种编码【未映射】兜底（AC#2「返回默认票面标识」）使用。
 */
final class TicketThemeResolver
{
    /** 默认票面标识（第三方票种编码未映射时返回此标识，AC#2）。 */
    public const DEFAULT_KEY = 'default';

    /** 品牌默认主色（对齐 app/utils/ticketTheme.ts）。 */
    private const DEFAULT_PRIMARY = '#4f46e5';

    /** 品牌默认渐变起色。 */
    private const DEFAULT_GRADIENT_FROM = '#4f46e5';

    /** 品牌默认渐变止色。 */
    private const DEFAULT_GRADIENT_TO = '#2563eb';

    /** 品牌默认票面文字色。 */
    private const DEFAULT_TEXT = '#ffffff';

    /**
     * 归一 DB 主题色配置 → 前端 TicketThemeColors，未配置任一字段返回 null。
     *
     * 入参兼容：已解码数组 / JSON 对象字符串 / null。gradient 仅当为两个非空字符串时输出 [from,to]。
     *
     * @param mixed $themeColors hc_ticket_type.theme_colors（数组 / JSON 字符串 / null）
     * @return array{primary?: string, gradient?: array{0: string, 1: string}, textColor?: string}|null
     */
    public static function resolveColors(mixed $themeColors): ?array
    {
        if (is_string($themeColors)) {
            $decoded = json_decode($themeColors, true);
            $themeColors = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($themeColors)) {
            return null;
        }

        $out = array();

        $primary = self::trimString($themeColors['primary'] ?? null);
        if ($primary !== '') {
            $out['primary'] = $primary;
        }

        $gradient = $themeColors['gradient'] ?? null;
        if (is_array($gradient)) {
            $from = self::trimString($gradient[0] ?? null);
            $to   = self::trimString($gradient[1] ?? null);
            if ($from !== '' && $to !== '') {
                $out['gradient'] = array($from, $to);
            }
        }

        $textColor = self::trimString($themeColors['textColor'] ?? null);
        if ($textColor !== '') {
            $out['textColor'] = $textColor;
        }

        return $out === array() ? null : $out;
    }

    /**
     * 品牌默认票面主题（完整 primary + gradient + textColor）。
     *
     * @return array{primary: string, gradient: array{0: string, 1: string}, textColor: string}
     */
    public static function defaultColors(): array
    {
        return array(
            'primary'   => self::DEFAULT_PRIMARY,
            'gradient'  => array(self::DEFAULT_GRADIENT_FROM, self::DEFAULT_GRADIENT_TO),
            'textColor' => self::DEFAULT_TEXT,
        );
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
