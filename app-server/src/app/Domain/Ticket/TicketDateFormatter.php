<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 门票有效期 → 票面日期文案（{zh,en}）格式化（US-039）
 *
 * 门票实例（hc_ticket_instance）以 start_at/end_at DATETIME 存有效期，而前端 `TicketInstance.date`
 * 是 `LangText`（票面展示「日期」，如「2026年8月18-19日」/「Aug 18-19, 2026」）。本纯静态类把
 * 有效期区间归一为中英双语日期串，供 {@see TicketInstancePresenter} 消费：
 *  - 仅 start：单日；
 *  - start..end 同月：折叠为「M月d1-d2日」/「Mon d1-d2, Y」；
 *  - 同年跨月 / 跨年：展开两端。
 * start 缺失（null/空/非法）→ 返回 null，由 presenter 回退事件级日期（{@see DefaultTicketPurchaseInfo::eventDate}）。
 *
 * 仅取日期部分（忽略时分秒）；无副作用、无 I/O，便于单测。
 */
final class TicketDateFormatter
{
    /** 英文月份缩写（索引 1-12）。 */
    private const EN_MONTHS = array(
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
    );

    /**
     * 有效期区间 → 票面日期 {zh,en}；无有效起始时间返回 null（presenter 回退事件级日期）。
     *
     * @return array{zh: string, en: string}|null
     */
    public static function range(?string $startAt, ?string $endAt): ?array
    {
        $start = self::parts($startAt);
        if ($start === null) {
            return null;
        }

        $end = self::parts($endAt);
        // 无结束 / 结束不晚于开始（含同日、脏数据倒挂）→ 单日展示。
        if ($end === null || self::compare($end, $start) <= 0) {
            return self::single($start);
        }

        return self::span($start, $end);
    }

    /**
     * 解析 'YYYY-MM-DD[ HH:MM:SS]' 的日期部分为 [year, month, day]；非法返回 null。
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function parts(?string $datetime): ?array
    {
        if ($datetime === null) {
            return null;
        }
        $value = trim($datetime);
        if ($value === '' || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) !== 1) {
            return null;
        }

        $year  = (int) $m[1];
        $month = (int) $m[2];
        $day   = (int) $m[3];
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        return array($year, $month, $day);
    }

    /**
     * 单日：2026年8月18日 / Aug 18, 2026。
     *
     * @param array{0: int, 1: int, 2: int} $p
     * @return array{zh: string, en: string}
     */
    private static function single(array $p): array
    {
        [$year, $month, $day] = $p;

        return array(
            'zh' => "{$year}年{$month}月{$day}日",
            'en' => self::EN_MONTHS[$month] . " {$day}, {$year}",
        );
    }

    /**
     * 区间（start < end）：同月折叠、同年跨月、跨年三档。
     *
     * @param array{0: int, 1: int, 2: int} $s
     * @param array{0: int, 1: int, 2: int} $e
     * @return array{zh: string, en: string}
     */
    private static function span(array $s, array $e): array
    {
        [$sy, $sm, $sd] = $s;
        [$ey, $em, $ed] = $e;

        if ($sy === $ey && $sm === $em) {
            // 同年同月：2026年8月18-19日 / Aug 18-19, 2026。
            return array(
                'zh' => "{$sy}年{$sm}月{$sd}-{$ed}日",
                'en' => self::EN_MONTHS[$sm] . " {$sd}-{$ed}, {$ey}",
            );
        }

        if ($sy === $ey) {
            // 同年跨月：2026年8月18日-9月1日 / Aug 18 - Sep 1, 2026。
            return array(
                'zh' => "{$sy}年{$sm}月{$sd}日-{$em}月{$ed}日",
                'en' => self::EN_MONTHS[$sm] . " {$sd} - " . self::EN_MONTHS[$em] . " {$ed}, {$ey}",
            );
        }

        // 跨年：2025年12月31日-2026年1月1日 / Dec 31, 2025 - Jan 1, 2026。
        return array(
            'zh' => "{$sy}年{$sm}月{$sd}日-{$ey}年{$em}月{$ed}日",
            'en' => self::EN_MONTHS[$sm] . " {$sd}, {$sy} - " . self::EN_MONTHS[$em] . " {$ed}, {$ey}",
        );
    }

    /**
     * 比较两个 [y,m,d]：a<b 返 -1，a==b 返 0，a>b 返 1。
     *
     * @param array{0: int, 1: int, 2: int} $a
     * @param array{0: int, 1: int, 2: int} $b
     */
    private static function compare(array $a, array $b): int
    {
        return array($a[0], $a[1], $a[2]) <=> array($b[0], $b[1], $b[2]);
    }
}
