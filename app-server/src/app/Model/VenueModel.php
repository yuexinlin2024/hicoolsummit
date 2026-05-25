<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Venue\VenueRepository;

use function PhalApi\DI;

/**
 * 场馆域数据访问（NotORM / MySQL · hc_venue_facility / hc_venue_dining / hc_venue_hotel 只读）
 *
 * {@see VenueRepository} 的生产实现，沿用 {@see CooperationModel} / {@see ExhibitorModel} 既有范式：
 *  - 经 `DI()->notorm->venue_facility` / `->venue_dining` / `->venue_hotel` 访问对应表
 *    （表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界解码 JSON 列后交上层（facility 的 name/description/meta、dining/hotel 的 name/meta/address）；
 *    facility 的 meta 是结构化对象、dining/hotel 的 meta 是 {zh,en} 文本，解码口径一致（json_decode 为数组）；
 *  - 用显式 where + order（不依赖全局 key=id 配置，同 CooperationModel）。
 *
 * 可见性/排序在查询层完成（map/marker/service/hotel 过滤 enabled=1；dining 全量、营业状态交前端灰态渲染）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class VenueModel implements VenueRepository
{
    /** 场馆设施（map/marker/service）的 JSON 列（name 多语言、description 多语言、meta 结构化对象）。 */
    private const FACILITY_JSON_COLUMNS = array('name', 'description', 'meta');

    /** 餐饮的 JSON 列（name/meta 多语言 {zh,en}）。 */
    private const DINING_JSON_COLUMNS = array('name', 'meta');

    /** 酒店的 JSON 列（name/meta/address 多语言 {zh,en}）。 */
    private const HOTEL_JSON_COLUMNS = array('name', 'meta', 'address');

    public function listEnabledMaps(): array
    {
        return $this->listEnabledFacilities('map');
    }

    public function listEnabledMarkers(): array
    {
        return $this->listEnabledFacilities('marker');
    }

    public function listEnabledServices(): array
    {
        return $this->listEnabledFacilities('service');
    }

    public function listDining(): array
    {
        $result = DI()->notorm->venue_dining
            ->order('group_type')
            ->order('sort_order')
            ->order('dining_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::DINING_JSON_COLUMNS);
        }

        return $rows;
    }

    public function listEnabledHotels(): array
    {
        $result = DI()->notorm->venue_hotel
            ->where('enabled', 1)
            ->order('sort_order')
            ->order('hotel_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::HOTEL_JSON_COLUMNS);
        }

        return $rows;
    }

    /**
     * 按类别读启用的场馆设施行（category + enabled=1，按 sort_order、facility_id 升序）。
     *
     * @return array<int, array<string, mixed>>
     */
    private function listEnabledFacilities(string $category): array
    {
        $result = DI()->notorm->venue_facility
            ->where('category', $category)
            ->where('enabled', 1)
            ->order('sort_order')
            ->order('facility_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::FACILITY_JSON_COLUMNS);
        }

        return $rows;
    }

    /**
     * 把指定 JSON 列解码为 PHP 数组，使上层始终拿到数组形态（同 CooperationModel / ExhibitorModel 口径）。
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
                $decoded = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
