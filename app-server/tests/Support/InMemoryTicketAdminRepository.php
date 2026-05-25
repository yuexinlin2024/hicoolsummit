<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Ticket\TicketAdminRepository;

/**
 * 票务域【后台管理】仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Ticket\TicketAdminService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\TicketAdminModel} 对齐：snake_case 列名、JSON 列为已解码 PHP 数组。
 *  - listTicketTypes() 返回【全量】（含停用），按 sort_order、ticket_type_id 升序（后台管理口径）；
 *  - 供应商映射按 supplier_ticket_code 唯一 upsert；listSupplierExceptions 仅返回 status=exception，
 *    按 hit_count 降序、last_seen_at 降序、map_id 升序。
 */
final class InMemoryTicketAdminRepository implements TicketAdminRepository
{
    /** @var array<int, array<string, mixed>> 票种行 */
    private array $ticketTypes = array();

    /** @var array<int, array<string, mixed>> 供应商映射行（含异常） */
    private array $supplierMaps = array();

    /** 异常记录的确定性时间游标（每次 +1 秒，保证 last_seen_at 严格递增可断言排序）。 */
    private int $clock = 0;

    // ───────────────────────── 票种 ─────────────────────────

    public function listTicketTypes(): array
    {
        $rows = $this->ticketTypes;
        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['ticket_type_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['ticket_type_id'] ?? 0));
        });

        return array_values($rows);
    }

    public function findTicketType(int $ticketTypeId): ?array
    {
        if ($ticketTypeId <= 0) {
            return null;
        }
        foreach ($this->ticketTypes as $row) {
            if ((int) ($row['ticket_type_id'] ?? 0) === $ticketTypeId) {
                return $row;
            }
        }

        return null;
    }

    public function createTicketType(array $attributes): int
    {
        $newId               = $this->nextId($this->ticketTypes, 'ticket_type_id');
        $this->ticketTypes[] = array_merge($attributes, array('ticket_type_id' => $newId));

        return $newId;
    }

    public function updateTicketType(int $ticketTypeId, array $attributes): void
    {
        if ($ticketTypeId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->ticketTypes as $i => $row) {
            if ((int) ($row['ticket_type_id'] ?? 0) === $ticketTypeId) {
                $this->ticketTypes[$i] = array_merge($row, $attributes, array('ticket_type_id' => $ticketTypeId));

                return;
            }
        }
    }

    // ───────────────────────── 供应商映射 / 异常映射 ─────────────────────────

    public function listSupplierMaps(): array
    {
        $rows = $this->supplierMaps;
        usort($rows, static fn (array $a, array $b): int => (int) ($a['map_id'] ?? 0) <=> (int) ($b['map_id'] ?? 0));

        return array_values($rows);
    }

    public function listSupplierExceptions(): array
    {
        $rows = array_filter(
            $this->supplierMaps,
            static fn (array $row): bool => ($row['status'] ?? '') === 'exception',
        );
        usort($rows, static function (array $a, array $b): int {
            // hit_count 降序 → last_seen_at 降序 → map_id 升序。
            $byHit = (int) ($b['hit_count'] ?? 0) <=> (int) ($a['hit_count'] ?? 0);
            if ($byHit !== 0) {
                return $byHit;
            }
            $bySeen = strcmp((string) ($b['last_seen_at'] ?? ''), (string) ($a['last_seen_at'] ?? ''));
            if ($bySeen !== 0) {
                return $bySeen;
            }

            return (int) ($a['map_id'] ?? 0) <=> (int) ($b['map_id'] ?? 0);
        });

        return array_values($rows);
    }

    public function findSupplierMapByCode(string $supplierCode): ?array
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return null;
        }
        foreach ($this->supplierMaps as $row) {
            if ((string) ($row['supplier_ticket_code'] ?? '') === $code) {
                return $row;
            }
        }

        return null;
    }

    public function saveSupplierMap(string $supplierCode, int $ticketTypeId, ?string $remark): int
    {
        $code = trim($supplierCode);
        if ($code === '' || $ticketTypeId <= 0) {
            return 0;
        }

        foreach ($this->supplierMaps as $i => $row) {
            if ((string) ($row['supplier_ticket_code'] ?? '') === $code) {
                $this->supplierMaps[$i]['ticket_type_id'] = $ticketTypeId;
                $this->supplierMaps[$i]['status']         = 'mapped';
                if ($remark !== null) {
                    $this->supplierMaps[$i]['remark'] = $remark;
                }

                return (int) ($row['map_id'] ?? 0);
            }
        }

        $newId                = $this->nextId($this->supplierMaps, 'map_id');
        $this->supplierMaps[] = array(
            'map_id'               => $newId,
            'supplier_ticket_code' => $code,
            'ticket_type_id'       => $ticketTypeId,
            'status'               => 'mapped',
            'hit_count'            => 0,
            'remark'               => $remark,
            'last_seen_at'         => null,
        );

        return $newId;
    }

    public function recordSupplierException(string $supplierCode): void
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return;
        }

        $now = $this->tick();
        foreach ($this->supplierMaps as $i => $row) {
            if ((string) ($row['supplier_ticket_code'] ?? '') === $code) {
                $this->supplierMaps[$i]['hit_count']    = (int) ($row['hit_count'] ?? 0) + 1;
                $this->supplierMaps[$i]['last_seen_at'] = $now;

                return;
            }
        }

        $newId                = $this->nextId($this->supplierMaps, 'map_id');
        $this->supplierMaps[] = array(
            'map_id'               => $newId,
            'supplier_ticket_code' => $code,
            'ticket_type_id'       => null,
            'status'               => 'exception',
            'hit_count'            => 1,
            'remark'               => null,
            'last_seen_at'         => $now,
        );
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * 注入一行票种（JSON 列为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedTicketType(array $row): void
    {
        $this->ticketTypes[] = $row;
    }

    /** 当前票种总数（断言新增落库）。 */
    public function ticketTypeCount(): int
    {
        return count($this->ticketTypes);
    }

    /** 当前供应商映射记录总数（断言写入）。 */
    public function supplierMapCount(): int
    {
        return count($this->supplierMaps);
    }

    /**
     * 下一个自增 id：现有行中该列最大值 + 1（无行从 1 起），模拟 DB AUTO_INCREMENT。
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function nextId(array $rows, string $idKey): int
    {
        $max = 0;
        foreach ($rows as $row) {
            $value = (int) ($row[$idKey] ?? 0);
            if ($value > $max) {
                $max = $value;
            }
        }

        return $max + 1;
    }

    /** 确定性时间游标（每次 +1 秒），保证异常记录 last_seen_at 严格递增、排序可断言。 */
    private function tick(): string
    {
        $this->clock += 1;

        return date('Y-m-d H:i:s', 1_700_000_000 + $this->clock);
    }
}
