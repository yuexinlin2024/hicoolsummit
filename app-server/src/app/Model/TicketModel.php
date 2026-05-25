<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Ticket\TicketRepository;

use function PhalApi\DI;

/**
 * 票务域数据访问（NotORM / MySQL · hc_user_ticket_relation 等）
 *
 * {@see TicketRepository} 的生产实现：经 `DI()->notorm->user_ticket_relation` 访问持票关系表
 * （前缀由 config/dbs.php 注入，默认 hc_）。延时加载，构造期不触碰 DB；与既有 Model 同口径
 * （真实实现靠 php -l + 运行时 smoke，DB 行为不写单元测试，业务规则在 Domain 层以内存替身覆盖）。
 *
 * US-032 购票校验 + US-038 票种配置 / 第三方映射兜底 + US-039 我的门票实例查询
 * + US-040 集章记录（hc_stamp_record）/ 礼品兑换核验发放（hc_gift_redeem）。
 */
final class TicketModel implements TicketRepository
{
    public function hasBoundTicket(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $row = DI()->notorm->user_ticket_relation
            ->where('user_id', $userId)
            ->where('bind_status', 'bound')
            ->fetch();

        return $row !== false && $row !== null;
    }

    public function listEnabledTicketTypes(): array
    {
        $result = DI()->notorm->ticket_type
            ->where('enabled', 1)
            ->order('sort_order')
            ->order('ticket_type_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(
                iterator_to_array($row),
                array('name', 'description', 'benefit', 'theme_colors'),
            );
        }

        return $rows;
    }

    public function findTicketTypeBySupplierCode(string $supplierCode): ?array
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return null;
        }

        $row = DI()->notorm->ticket_type
            ->where('supplier_ticket_code', $code)
            ->order('ticket_type_id')
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(
            iterator_to_array($row),
            array('name', 'description', 'benefit', 'theme_colors'),
        );
    }

    public function listUserTickets(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        // 1) 取本人【绑定中】的持票关系 → 收集门票实例 id。
        $instanceIds = array();
        $relations   = DI()->notorm->user_ticket_relation
            ->where('user_id', $userId)
            ->where('bind_status', 'bound');
        foreach ($relations as $relation) {
            $instanceIds[] = (int) $relation['ticket_instance_id'];
        }
        if ($instanceIds === array()) {
            return array();
        }

        // 2) 批量取门票实例（IN 查询）→ 收集票种 id。
        $instanceRows = array();
        $typeIds      = array();
        $instances    = DI()->notorm->ticket_instance->where('ticket_instance_id', $instanceIds);
        foreach ($instances as $instance) {
            $row            = iterator_to_array($instance);
            $instanceRows[] = $row;
            $typeIds[(int) ($row['ticket_type_id'] ?? 0)] = true;
        }
        if ($instanceRows === array()) {
            return array();
        }

        // 3) 批量取关联票种（JSON 列解码），按票种 id 建索引。
        $types = array();
        $ids   = array_values(array_filter(array_keys($typeIds), static fn (int $id): bool => $id > 0));
        if ($ids !== array()) {
            $typeRows = DI()->notorm->ticket_type->where('ticket_type_id', $ids);
            foreach ($typeRows as $typeRow) {
                $decoded = $this->decodeJsonColumns(
                    iterator_to_array($typeRow),
                    array('name', 'description', 'benefit', 'theme_colors'),
                );
                $types[(int) ($decoded['ticket_type_id'] ?? 0)] = $decoded;
            }
        }

        // 4) 组装：门票实例行 + 嵌套关联票种（缺失为空数组，上层 presenter 降级）。
        $rows = array();
        foreach ($instanceRows as $row) {
            $row['ticket_type'] = $types[(int) ($row['ticket_type_id'] ?? 0)] ?? array();
            $rows[]             = $row;
        }

        return $rows;
    }

    public function listStampRecords(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $result = DI()->notorm->stamp_record
            ->where('user_id', $userId)
            ->order('stamped_at');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), array('booth_name'));
        }

        return $rows;
    }

    public function addStampRecord(int $userId, string $boothId, array $boothName): bool
    {
        $id = trim($boothId);
        if ($userId <= 0 || $id === '') {
            return false;
        }

        // 每展台仅一次（hc_stamp_record uniq(user_id, booth_id)）：已存在则不重复写入。
        $existing = DI()->notorm->stamp_record
            ->where('user_id', $userId)
            ->where('booth_id', $id)
            ->fetch();
        if ($existing !== false && $existing !== null) {
            return false;
        }

        DI()->notorm->stamp_record->insert(array(
            'user_id'    => $userId,
            'booth_id'   => $id,
            'booth_name' => json_encode($boothName, JSON_UNESCAPED_UNICODE),
        ));

        return true;
    }

    public function findGiftRedeem(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->gift_redeem->where('user_id', $userId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function createGiftRedeem(int $userId, string $redeemCode, string $redeemQr, int $collected, int $total): array
    {
        DI()->notorm->gift_redeem->insert(array(
            'user_id'         => $userId,
            'redeem_code'     => $redeemCode,
            'redeem_qr'       => $redeemQr,
            'collected_count' => $collected,
            'total_count'     => $total,
            'status'          => 'generated',
            'delivered'       => 0,
        ));

        // 按 user_id（UNIQUE）回查，拿到自增 redeem_id 与默认时间戳（同 UserModel create 口径）。
        $row = $this->findGiftRedeem($userId);
        if ($row !== null) {
            return $row;
        }

        // 回查兜底（理论上不达）：返回已写入属性以保证调用方拿到一致形态。
        return array(
            'user_id'         => $userId,
            'redeem_code'     => $redeemCode,
            'redeem_qr'       => $redeemQr,
            'collected_count' => $collected,
            'total_count'     => $total,
            'status'          => 'generated',
            'delivered'       => 0,
        );
    }

    public function findGiftRedeemByCode(string $redeemCode): ?array
    {
        $code = trim($redeemCode);
        if ($code === '') {
            return null;
        }

        $row = DI()->notorm->gift_redeem->where('redeem_code', $code)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function markGiftDelivered(int $redeemId, int $staffUserId): bool
    {
        if ($redeemId <= 0) {
            return false;
        }

        // 仅 delivered=0 时置位：已发放（WHERE 不命中）→ 受影响 0 → false（DB 层防重）。
        $affected = DI()->notorm->gift_redeem
            ->where('redeem_id', $redeemId)
            ->where('delivered', 0)
            ->update(array(
                'delivered'    => 1,
                'status'       => 'delivered',
                'delivered_at' => date('Y-m-d H:i:s'),
                'delivered_by' => $staffUserId > 0 ? $staffUserId : null,
            ));

        return $affected !== false && (int) $affected >= 1;
    }

    public function findUserBrief(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->user->where('user_id', $userId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    /**
     * 把指定 JSON 列解码为 PHP 数组，使上层始终拿到数组形态（同 ActivityModel / UserModel 口径）。
     *
     * @param array<string, mixed> $row
     * @param string[]             $columns
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row, array $columns): array
    {
        foreach ($columns as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
