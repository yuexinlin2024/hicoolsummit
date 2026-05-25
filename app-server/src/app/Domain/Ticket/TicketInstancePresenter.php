<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 门票实例序列化（DB 行 → 前端契约 · US-039）
 *
 * 纯静态，前端 `app/types/ticket.ts` 的 `TicketInstance` 契约对位（camelCase）。
 * 入参为 {@see TicketRepository::listUserTickets} 的一行（门票实例列 + 嵌套 `ticket_type`）。
 *
 * 字段对位：
 *  - id          ← ticket_no（票号，逐张实例标识）；
 *  - ticketType  ← 嵌套票种行经 {@see TicketTypePresenter}（名称/权益/主题色保留 {zh,en}）；
 *  - holderName  ← holder_name；
 *  - date        ← start_at/end_at 有效期经 {@see TicketDateFormatter}，缺失回退事件级日期；
 *  - location    ← 事件级地点（{@see DefaultTicketPurchaseInfo::eventLocation}，实例无独立地点列）；
 *  - qrContent   ← qr_code，缺失回退票号（保证票面二维码可渲染）；
 *  - status      ← DB status 映射前端枚举（void → refunded）。
 *
 * ⚠️【不输出 canUpgradeVip】US-039 AC 仅要求「票号/二维码/有效期/持票人/关联票种」，且 schema 无 VIP 升级标志列，
 *    故不臆造该可选字段（前端 my-ticket 以 v-if 兜底其缺省，VIP 升级入口属 US-041 前端范畴）。
 */
final class TicketInstancePresenter
{
    /** DB 门票状态 → 前端 TicketInstanceStatus（valid|used|expired|refunded）。 */
    private const STATUS_MAP = array(
        'valid'    => 'valid',
        'used'     => 'used',
        'expired'  => 'expired',
        'void'     => 'refunded',  // schema 用 void，前端契约用 refunded（退票/作废）。
        'refunded' => 'refunded',
    );

    /**
     * 门票实例行 → 前端 TicketInstance 契约。
     *
     * @param array<string, mixed> $row 门票实例行（含嵌套 ticket_type；start_at/end_at 为 DATETIME 串）
     * @return array<string, mixed> 前端 TicketInstance 契约
     */
    public static function toApi(array $row): array
    {
        $ticketNo  = (string) ($row['ticket_no'] ?? '');
        $qrCode    = trim((string) ($row['qr_code'] ?? ''));
        $typeRow   = is_array($row['ticket_type'] ?? null) ? $row['ticket_type'] : array();
        $startAt   = self::nullableString($row['start_at'] ?? null);
        $endAt     = self::nullableString($row['end_at'] ?? null);

        return array(
            'id'         => $ticketNo,
            'ticketType' => TicketTypePresenter::toApi($typeRow),
            'holderName' => (string) ($row['holder_name'] ?? ''),
            'date'       => TicketDateFormatter::range($startAt, $endAt) ?? DefaultTicketPurchaseInfo::eventDate(),
            'location'   => DefaultTicketPurchaseInfo::eventLocation(),
            'qrContent'  => $qrCode !== '' ? $qrCode : $ticketNo,
            'status'     => self::status((string) ($row['status'] ?? '')),
        );
    }

    /**
     * DB 门票状态归一为前端枚举；未知 / 空值保守回退 'valid'（票面不至于无状态）。
     */
    private static function status(string $dbStatus): string
    {
        return self::STATUS_MAP[trim($dbStatus)] ?? 'valid';
    }

    /**
     * 把可能为 null 的列值归一为 ?string（非字符串非空则转串，空 / null → null）。
     */
    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $string = trim((string) $value);

        return $string !== '' ? $string : null;
    }
}
