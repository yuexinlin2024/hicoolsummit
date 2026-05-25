<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Venue\VenueAdminRepository;

use function PhalApi\DI;

/**
 * 场馆域【后台运营】数据访问（NotORM / MySQL · hc_venue_facility / hc_venue_dining / hc_venue_hotel 全量读 + 写 · US-111）
 *
 * {@see VenueAdminRepository} 的生产实现（与 C 端只读仓储 {@see VenueModel} 读 / 写同一批表、职责不同，
 * 各自独立 Model + DI 闭包，互不耦合，沿用 US-106 TicketAdminModel vs TicketModel 拆法）：
 *  - `DI()->notorm->venue_facility`：map/marker/service 多态单表，按 category 全量读 + 新增 / 更新 / 删除；
 *  - `DI()->notorm->venue_dining`  ：餐饮全量读 + 新增 / 更新 / 删除；
 *  - `DI()->notorm->venue_hotel`   ：酒店全量读 + 新增 / 更新 / 删除。
 *
 * 在边界完成 JSON 列（facility 的 name/description/meta，dining/hotel 的 name/meta/address）编解码，使业务 /
 * 展示层始终拿 PHP 数组（同 CooperationAdminModel / VenueModel 口径）。NotORM 连接为延时加载（bootstrap 闭包），
 * 未访问数据库不连接；本类不在构造期触碰 DB。DB 行为不写单元测试（靠 php -l + 真实 MySQL 运行时 smoke）。
 *
 * ⚠️【自增主键回取·dbs key=id 不一致坑】dbs.php 全局 `key=id` 与各表真实主键（facility_id/dining_id/hotel_id）
 *    不一致 → insert 返回行主键不可靠。本域表无业务唯一键可回查 → 统一捕获同一 Result 实例后
 *    `insert_id()`（读本连接 lastInsertId，与列名无关，同 NoticeModel 口径）。
 */
final class VenueAdminModel implements VenueAdminRepository
{
    /** 设施（map/marker/service）的 JSON 列（边界编解码）。 */
    private const FACILITY_JSON_COLUMNS = array('name', 'description', 'meta');

    /** 餐饮的 JSON 列。 */
    private const DINING_JSON_COLUMNS = array('name', 'meta');

    /** 酒店的 JSON 列。 */
    private const HOTEL_JSON_COLUMNS = array('name', 'meta', 'address');

    // ───────────────────────── 设施（hc_venue_facility） ─────────────────────────

    public function listFacilities(string $category): array
    {
        $result = DI()->notorm->venue_facility
            ->where('category', $category)
            ->order('sort_order')
            ->order('facility_id');

        return $this->collect($result, self::FACILITY_JSON_COLUMNS);
    }

    public function findFacility(int $facilityId): ?array
    {
        if ($facilityId <= 0) {
            return null;
        }

        $row = DI()->notorm->venue_facility->where('facility_id', $facilityId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::FACILITY_JSON_COLUMNS);
    }

    public function saveFacility(?int $facilityId, array $attributes): int
    {
        return $this->save('venue_facility', 'facility_id', $facilityId, $attributes, self::FACILITY_JSON_COLUMNS);
    }

    public function deleteFacility(int $facilityId): void
    {
        if ($facilityId <= 0) {
            return;
        }
        DI()->notorm->venue_facility->where('facility_id', $facilityId)->delete();
    }

    // ───────────────────────── 餐饮（hc_venue_dining） ─────────────────────────

    public function listDining(): array
    {
        $result = DI()->notorm->venue_dining
            ->order('group_type')
            ->order('sort_order')
            ->order('dining_id');

        return $this->collect($result, self::DINING_JSON_COLUMNS);
    }

    public function findDining(int $diningId): ?array
    {
        if ($diningId <= 0) {
            return null;
        }

        $row = DI()->notorm->venue_dining->where('dining_id', $diningId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::DINING_JSON_COLUMNS);
    }

    public function saveDining(?int $diningId, array $attributes): int
    {
        return $this->save('venue_dining', 'dining_id', $diningId, $attributes, self::DINING_JSON_COLUMNS);
    }

    public function deleteDining(int $diningId): void
    {
        if ($diningId <= 0) {
            return;
        }
        DI()->notorm->venue_dining->where('dining_id', $diningId)->delete();
    }

    // ───────────────────────── 酒店（hc_venue_hotel） ─────────────────────────

    public function listHotels(): array
    {
        $result = DI()->notorm->venue_hotel
            ->order('sort_order')
            ->order('hotel_id');

        return $this->collect($result, self::HOTEL_JSON_COLUMNS);
    }

    public function findHotel(int $hotelId): ?array
    {
        if ($hotelId <= 0) {
            return null;
        }

        $row = DI()->notorm->venue_hotel->where('hotel_id', $hotelId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::HOTEL_JSON_COLUMNS);
    }

    public function saveHotel(?int $hotelId, array $attributes): int
    {
        return $this->save('venue_hotel', 'hotel_id', $hotelId, $attributes, self::HOTEL_JSON_COLUMNS);
    }

    public function deleteHotel(int $hotelId): void
    {
        if ($hotelId <= 0) {
            return;
        }
        DI()->notorm->venue_hotel->where('hotel_id', $hotelId)->delete();
    }

    // ───────────────────────── 通用读 / 写 ─────────────────────────

    /**
     * 新增（id 为 null / <=0）/ 更新（id>0）一行，返回主键。
     *
     * 更新时不覆盖主键列（剔除同名键以防误写）；新增后用同一 Result 的 insert_id() 取自增主键。
     *
     * @param string               $table      NotORM 表名（无前缀）
     * @param string               $pk         主键列名
     * @param int|null             $id         主键（null / <=0 新增）
     * @param array<string, mixed> $attributes 列属性（snake_case；JSON 列为 PHP 数组）
     * @param array<int, string>   $jsonColumns JSON 列名
     * @return int 主键（新增失败返回 0）
     */
    private function save(string $table, string $pk, ?int $id, array $attributes, array $jsonColumns): int
    {
        $payload = $this->encodeJsonColumns($attributes, $jsonColumns);
        unset($payload[$pk]);

        if ($id !== null && $id > 0) {
            unset($payload['category']);
            DI()->notorm->$table->where($pk, $id)->update($payload);

            return $id;
        }

        $result = DI()->notorm->$table;
        $row    = $result->insert($payload);
        if ($row === false) {
            return 0;
        }

        return (int) $result->insert_id();
    }

    /**
     * 遍历 NotORM 结果集，逐行 iterator_to_array + JSON 列解码。
     *
     * @param iterable<mixed>    $result
     * @param array<int, string> $jsonColumns
     * @return array<int, array<string, mixed>>
     */
    private function collect(iterable $result, array $jsonColumns): array
    {
        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), $jsonColumns);
        }

        return $rows;
    }

    /**
     * 写入前：指定 JSON 列若为数组则编码为 JSON 字符串（中文不转义），null 保持 null（写 SQL NULL）。
     *
     * @param array<string, mixed> $attributes
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function encodeJsonColumns(array $attributes, array $columns): array
    {
        foreach ($columns as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /**
     * 读取后：指定 JSON 列解码为 PHP 数组，使上层始终拿数组形态（同 VenueModel 口径）。
     *
     * @param array<string, mixed> $row
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row, array $columns): array
    {
        foreach ($columns as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded      = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
