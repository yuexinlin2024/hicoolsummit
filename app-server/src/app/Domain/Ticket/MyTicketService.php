<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 我的门票 / 购票状态校验服务（US-039）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - myTickets()      ：按持票关系返回名下【全部门票实例】（多票，按实例逐张不以票种去重），
 *                       排序「进行中/有效优先 → 再按开始时间升序」（AC#1/#2）。
 *  - purchaseStatus() ：购票状态校验（报名链路前置 §3.3），返回 {purchased}（AC#3）。
 *
 * 多语言【不降维】保留 {zh,en}（门票面 name/date/location 等由前端 pickText 客户端取值）。
 * 返回前端 `TicketInstance[]` / `PurchaseStatus` 契约（见 app/types/ticket.ts）。
 */
final class MyTicketService
{
    /** 门票状态排序权重：进行中/有效优先，已用/已过期/已退票/未知依次靠后（AC#2）。 */
    private const STATUS_RANK = array(
        'valid'    => 0,
        'used'     => 1,
        'expired'  => 2,
        'void'     => 3,
        'refunded' => 3,
    );

    /** start_at 缺失时的排序兜底键（排到同状态分组末尾，不影响相对顺序的确定性）。 */
    private const START_FALLBACK = '9999-12-31 23:59:59';

    public function __construct(private readonly TicketRepository $repository)
    {
    }

    /**
     * 我的门票列表（前端 TicketInstance[]）。
     *
     * @param int $userId 当前用户 id（<=0 → 空列表）
     * @return array<int, array<string, mixed>>
     */
    public function myTickets(int $userId): array
    {
        $rows = $this->repository->listUserTickets($userId);

        // 进行中/有效优先（按 DB status 权重），再按开始时间升序——在原始行上排序以保留 start_at。
        usort($rows, static function (array $a, array $b): int {
            $rankA = self::statusRank((string) ($a['status'] ?? ''));
            $rankB = self::statusRank((string) ($b['status'] ?? ''));
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return self::startKey($a) <=> self::startKey($b);
        });

        $tickets = array();
        foreach ($rows as $row) {
            $tickets[] = TicketInstancePresenter::toApi($row);
        }

        return $tickets;
    }

    /**
     * 购票状态校验（报名前置）：是否持有至少一张绑定中的门票（前端 PurchaseStatus）。
     *
     * @param int $userId 当前用户 id（<=0 → purchased=false）
     * @return array{purchased: bool}
     */
    public function purchaseStatus(int $userId): array
    {
        return array('purchased' => $this->repository->hasBoundTicket($userId));
    }

    /** 门票状态 → 排序权重（未知状态排最后）。 */
    private static function statusRank(string $status): int
    {
        return self::STATUS_RANK[trim($status)] ?? 99;
    }

    /**
     * 排序用开始时间键（start_at 缺失 → 兜底键排到分组末尾）。
     *
     * @param array<string, mixed> $row
     */
    private static function startKey(array $row): string
    {
        $start = trim((string) ($row['start_at'] ?? ''));

        return $start !== '' ? $start : self::START_FALLBACK;
    }
}
