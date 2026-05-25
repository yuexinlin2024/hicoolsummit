<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Ticket\TicketAdminRepository;

use function PhalApi\DI;

/**
 * 票务域【后台管理】数据访问（NotORM / MySQL · hc_ticket_type 写 + hc_ticket_supplier_map · US-106）
 *
 * {@see TicketAdminRepository} 的生产实现（与 C 端读仓储 {@see TicketModel} 读 / 写同一张 hc_ticket_type、
 * 职责不同，各自独立 Model + DI 闭包，互不耦合，沿用 US-105 ConfigModel vs ActivityModel 的拆法）：
 *  - 经 `DI()->notorm->ticket_type` 访问票种表（前缀由 config/dbs.php 注入，默认 hc_）；
 *    列表【不过滤 enabled】（后台管理含停用项），按 sort_order、ticket_type_id 升序；
 *  - 经 `DI()->notorm->ticket_supplier_map` 访问供应商映射 / 异常映射表；
 *  - 在边界完成 JSON 列（name/description/benefit/theme_colors）编解码，使业务 / 展示层始终拿到 PHP 数组。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class TicketAdminModel implements TicketAdminRepository
{
    /** 票种 JSON 列（边界编解码）。 */
    private const JSON_COLUMNS = array('name', 'description', 'benefit', 'theme_colors');

    // ───────────────────────── 票种 ─────────────────────────

    public function listTicketTypes(): array
    {
        $result = DI()->notorm->ticket_type
            ->order('sort_order')
            ->order('ticket_type_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row));
        }

        return $rows;
    }

    public function findTicketType(int $ticketTypeId): ?array
    {
        if ($ticketTypeId <= 0) {
            return null;
        }

        $row = DI()->notorm->ticket_type->where('ticket_type_id', $ticketTypeId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row));
    }

    public function createTicketType(array $attributes): int
    {
        $result = DI()->notorm->ticket_type->insert($this->encodeJsonColumns($attributes));
        if ($result === false) {
            return 0;
        }

        // NotORM insert 返回行对象，主键列（dbs key=id）被置为 lastInsertId（即新自增 id，与列名无关，同 ConfigModel）。
        return (int) ($result['id'] ?? $result['ticket_type_id'] ?? 0);
    }

    public function updateTicketType(int $ticketTypeId, array $attributes): void
    {
        if ($ticketTypeId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->ticket_type
            ->where('ticket_type_id', $ticketTypeId)
            ->update($this->encodeJsonColumns($attributes));
    }

    // ───────────────────────── 供应商映射 / 异常映射 ─────────────────────────

    public function listSupplierMaps(): array
    {
        $result = DI()->notorm->ticket_supplier_map->order('map_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    public function listSupplierExceptions(): array
    {
        $result = DI()->notorm->ticket_supplier_map
            ->where('status', 'exception')
            ->order('hit_count DESC')
            ->order('last_seen_at DESC')
            ->order('map_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    public function findSupplierMapByCode(string $supplierCode): ?array
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return null;
        }

        $row = DI()->notorm->ticket_supplier_map->where('supplier_ticket_code', $code)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function saveSupplierMap(string $supplierCode, int $ticketTypeId, ?string $remark): int
    {
        $code = trim($supplierCode);
        if ($code === '' || $ticketTypeId <= 0) {
            return 0;
        }

        $data = array(
            'ticket_type_id' => $ticketTypeId,
            'status'         => 'mapped',
        );
        if ($remark !== null) {
            $data['remark'] = $remark;
        }

        $existing = DI()->notorm->ticket_supplier_map->where('supplier_ticket_code', $code)->fetch();
        if ($existing !== false && $existing !== null) {
            DI()->notorm->ticket_supplier_map->where('supplier_ticket_code', $code)->update($data);

            return (int) ($existing['map_id'] ?? 0);
        }

        $data['supplier_ticket_code'] = $code;
        $result = DI()->notorm->ticket_supplier_map->insert($data);
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['map_id'] ?? 0);
    }

    public function recordSupplierException(string $supplierCode): void
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return;
        }

        $now      = date('Y-m-d H:i:s');
        $existing = DI()->notorm->ticket_supplier_map->where('supplier_ticket_code', $code)->fetch();
        if ($existing !== false && $existing !== null) {
            // 命中次数自增、刷新最近遇到时间；既有 status / 映射不改写（避免把已映射记录降级为异常）。
            DI()->notorm->ticket_supplier_map
                ->where('supplier_ticket_code', $code)
                ->update(array(
                    'hit_count'    => (int) ($existing['hit_count'] ?? 0) + 1,
                    'last_seen_at' => $now,
                ));

            return;
        }

        DI()->notorm->ticket_supplier_map->insert(array(
            'supplier_ticket_code' => $code,
            'ticket_type_id'       => null,
            'status'               => 'exception',
            'hit_count'            => 1,
            'last_seen_at'         => $now,
        ));
    }

    // ───────────────────────── JSON 边界编解码 ─────────────────────────

    /**
     * 写入前：JSON 列若为数组则编码为 JSON 字符串（中文不转义），其余原样。
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function encodeJsonColumns(array $attributes): array
    {
        foreach (self::JSON_COLUMNS as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /**
     * 读取后：JSON 列解码为 PHP 数组，使上层始终拿到数组形态（同 TicketModel / ActivityModel 口径）。
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row): array
    {
        foreach (self::JSON_COLUMNS as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded     = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
