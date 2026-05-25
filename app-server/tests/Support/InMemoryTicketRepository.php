<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Ticket\TicketRepository;

/**
 * 票务域仓储 · 进程内内存实现（测试替身）
 *
 * 供 {@see \App\Domain\Activity\SignupService} 购票校验分支与 {@see \App\Domain\Ticket\TicketCatalogService}
 * 票种配置 / 第三方映射兜底分支单测使用，无需数据库。以「已购票 user_id 集合」建模
 * hc_user_ticket_relation 中 bind_status='bound' 的存在性；以「票种行数组」建模 hc_ticket_type。
 * 行形态与生产实现 {@see \App\Model\TicketModel} 对齐：snake_case 列名、JSON 列
 * （name/description/benefit/theme_colors）为已解码 PHP 数组；过滤 / 排序按生产口径复刻。
 */
final class InMemoryTicketRepository implements TicketRepository
{
    /** @var array<int, true> 已购票（持有绑定中门票）的 user_id 集合 */
    private array $boundUsers = array();

    /** @var array<int, array<string, mixed>> 票种行（JSON 列为已解码数组） */
    private array $ticketTypes = array();

    /** @var array<int, array{userId: int, bindStatus: string, row: array<string, mixed>}> 持票实例（已嵌套 ticket_type） */
    private array $userTickets = array();

    /** @var array<int, array{userId: int, boothId: string, boothName: array<string, mixed>, stampedAt: string}> 集章记录 */
    private array $stampRecords = array();

    /** @var array<int, array<string, mixed>> 礼品兑换记录（一用户一条，含 redeem_id） */
    private array $giftRedeems = array();

    /** @var array<int, array<string, mixed>> 用户展示信息（user_id => 行） */
    private array $userBriefs = array();

    /** 自增 redeem_id 序号 */
    private int $redeemSeq = 0;

    public function hasBoundTicket(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return isset($this->boundUsers[$userId]);
    }

    public function listEnabledTicketTypes(): array
    {
        $rows = array_values(array_filter(
            $this->ticketTypes,
            static fn (array $t): bool => (int) ($t['enabled'] ?? 0) === 1,
        ));

        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['ticket_type_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['ticket_type_id'] ?? 0));
        });

        return $rows;
    }

    public function findTicketTypeBySupplierCode(string $supplierCode): ?array
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return null;
        }

        foreach ($this->ticketTypes as $row) {
            if ((string) ($row['supplier_ticket_code'] ?? '') === $code) {
                return $row;
            }
        }

        return null;
    }

    public function listUserTickets(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        // 复刻生产口径：仅返回本人 bind_status='bound' 的持票实例（顺序不约束，排序由 service 负责）。
        $rows = array();
        foreach ($this->userTickets as $entry) {
            if ($entry['userId'] === $userId && $entry['bindStatus'] === 'bound') {
                $rows[] = $entry['row'];
            }
        }

        return $rows;
    }

    public function listStampRecords(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $rows = array();
        foreach ($this->stampRecords as $record) {
            if ($record['userId'] === $userId) {
                $rows[] = array(
                    'booth_id'   => $record['boothId'],
                    'booth_name' => $record['boothName'],
                    'stamped_at' => $record['stampedAt'],
                );
            }
        }

        // 复刻生产口径：按 stamped_at 升序。
        usort($rows, static fn (array $a, array $b): int => (string) $a['stamped_at'] <=> (string) $b['stamped_at']);

        return $rows;
    }

    public function addStampRecord(int $userId, string $boothId, array $boothName): bool
    {
        $id = trim($boothId);
        if ($userId <= 0 || $id === '') {
            return false;
        }

        // 每展台仅一次（uniq(user_id, booth_id)）。
        foreach ($this->stampRecords as $record) {
            if ($record['userId'] === $userId && $record['boothId'] === $id) {
                return false;
            }
        }

        $this->stampRecords[] = array(
            'userId'    => $userId,
            'boothId'   => $id,
            'boothName' => $boothName,
            'stampedAt' => '', // 生产由 DB CURRENT_TIMESTAMP 落；替身不约束具体时间（progress 据空值省略 stampedAt）
        );

        return true;
    }

    public function findGiftRedeem(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        foreach ($this->giftRedeems as $redeem) {
            if ((int) ($redeem['user_id'] ?? 0) === $userId) {
                return $redeem;
            }
        }

        return null;
    }

    public function createGiftRedeem(int $userId, string $redeemCode, string $redeemQr, int $collected, int $total): array
    {
        // user_id UNIQUE：已存在则直接返回（防重，复刻生产「先查再建」幂等口径）。
        $existing = $this->findGiftRedeem($userId);
        if ($existing !== null) {
            return $existing;
        }

        $row = array(
            'redeem_id'       => ++$this->redeemSeq,
            'user_id'         => $userId,
            'redeem_code'     => $redeemCode,
            'redeem_qr'       => $redeemQr,
            'collected_count' => $collected,
            'total_count'     => $total,
            'status'          => 'generated',
            'delivered'       => 0,
            'delivered_at'    => null,
            'delivered_by'    => null,
        );
        $this->giftRedeems[] = $row;

        return $row;
    }

    public function findGiftRedeemByCode(string $redeemCode): ?array
    {
        $code = trim($redeemCode);
        if ($code === '') {
            return null;
        }

        foreach ($this->giftRedeems as $redeem) {
            if ((string) ($redeem['redeem_code'] ?? '') === $code) {
                return $redeem;
            }
        }

        return null;
    }

    public function markGiftDelivered(int $redeemId, int $staffUserId): bool
    {
        if ($redeemId <= 0) {
            return false;
        }

        foreach ($this->giftRedeems as $index => $redeem) {
            if ((int) ($redeem['redeem_id'] ?? 0) !== $redeemId) {
                continue;
            }
            if ((int) ($redeem['delivered'] ?? 0) === 1) {
                return false; // 已发放（防重）
            }
            $this->giftRedeems[$index]['delivered']    = 1;
            $this->giftRedeems[$index]['status']       = 'delivered';
            $this->giftRedeems[$index]['delivered_at'] = '2026-08-18 15:30:00';
            $this->giftRedeems[$index]['delivered_by'] = $staffUserId > 0 ? $staffUserId : null;

            return true;
        }

        return false;
    }

    public function findUserBrief(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        return $this->userBriefs[$userId] ?? null;
    }

    /** 测试辅助：标记某用户已购票（持有一张绑定中的门票实例）。 */
    public function seedBoundTicket(int $userId): void
    {
        if ($userId > 0) {
            $this->boundUsers[$userId] = true;
        }
    }

    /**
     * 测试辅助：注入一行票种（name/description/benefit/theme_colors 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedTicketType(array $row): void
    {
        $this->ticketTypes[] = $row;
    }

    /**
     * 测试辅助：为某用户注入一张持票实例（实例行 + 关联票种行，对齐 {@see listUserTickets} 行形态）。
     *
     * @param array<string, mixed> $instanceRow 门票实例列（ticket_no/holder_name/qr_code/start_at/end_at/status …）
     * @param array<string, mixed> $typeRow     关联票种行（已解码数组；缺省空数组模拟脏数据）
     * @param string               $bindStatus  绑定状态（仅 bound 计入「我的门票」）
     */
    public function seedUserTicket(int $userId, array $instanceRow, array $typeRow = array(), string $bindStatus = 'bound'): void
    {
        $row                = $instanceRow;
        $row['ticket_type'] = $typeRow;
        $this->userTickets[] = array(
            'userId'     => $userId,
            'bindStatus' => $bindStatus,
            'row'        => $row,
        );
    }

    /**
     * 测试辅助：为某用户注入一条展台打卡记录（每展台一次，重复 boothId 静默忽略）。
     *
     * @param array<string, mixed> $boothName 展台名称快照（{zh,en} 数组）
     */
    public function seedStampRecord(int $userId, string $boothId, array $boothName = array(), string $stampedAt = ''): void
    {
        $id = trim($boothId);
        if ($userId <= 0 || $id === '') {
            return;
        }
        foreach ($this->stampRecords as $record) {
            if ($record['userId'] === $userId && $record['boothId'] === $id) {
                return;
            }
        }
        $this->stampRecords[] = array(
            'userId'    => $userId,
            'boothId'   => $id,
            'boothName' => $boothName,
            'stampedAt' => $stampedAt,
        );
    }

    /**
     * 测试辅助：注入一条礼品兑换记录（对齐 {@see findGiftRedeem} / {@see findGiftRedeemByCode} 行形态）。
     *
     * @param array<string, mixed> $overrides 覆盖字段（如 delivered/collected_count/total_count/delivered_at）
     */
    public function seedGiftRedeem(int $userId, string $redeemCode, array $overrides = array()): array
    {
        $row = array_merge(array(
            'redeem_id'       => ++$this->redeemSeq,
            'user_id'         => $userId,
            'redeem_code'     => $redeemCode,
            'redeem_qr'       => $redeemCode,
            'collected_count' => 5,
            'total_count'     => 5,
            'status'          => 'generated',
            'delivered'       => 0,
            'delivered_at'    => null,
            'delivered_by'    => null,
        ), $overrides);
        $this->giftRedeems[] = $row;

        return $row;
    }

    /**
     * 测试辅助：注入用户展示信息（findUserBrief 来源：姓名 + 生效角色码）。
     */
    public function seedUserBrief(int $userId, string $realName, string $effectiveRoleCode = 'audience'): void
    {
        if ($userId > 0) {
            $this->userBriefs[$userId] = array(
                'user_id'             => $userId,
                'real_name'           => $realName,
                'effective_role_code' => $effectiveRoleCode,
            );
        }
    }
}
