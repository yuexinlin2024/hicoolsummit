<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Venue\VenueRepository;

/**
 * 场馆域仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Venue\VenueService} 的装配分支。
 * list* 方法复刻生产（{@see \App\Model\VenueModel}）的「enabled=1 过滤 + 升序」口径，使 service 单测的
 * 可见过滤/排序/标记归属行为与生产一致（DB 过滤靠真实库 smoke 验）：
 *  - seedMap/seedMarker/seedService 注入 hc_venue_facility 行（按 category 区分，默认 enabled=1）；
 *  - seedDining/seedHotel 注入餐饮/酒店行；
 *  - 餐饮全量返回（按 group_type、sort_order 升序），open 反映 is_open（关闭灰态，AC#2）。
 */
final class InMemoryVenueRepository implements VenueRepository
{
    /** @var array<int, array<string, mixed>> 已注入的场馆设施行（map/marker/service 混存，按 category 过滤）。 */
    private array $facilities = array();

    /** @var array<int, array<string, mixed>> 已注入的餐饮行。 */
    private array $dining = array();

    /** @var array<int, array<string, mixed>> 已注入的酒店行。 */
    private array $hotels = array();

    private int $autoId = 700;

    public function listEnabledMaps(): array
    {
        return $this->enabledFacilities('map');
    }

    public function listEnabledMarkers(): array
    {
        return $this->enabledFacilities('marker');
    }

    public function listEnabledServices(): array
    {
        return $this->enabledFacilities('service');
    }

    public function listDining(): array
    {
        $rows = $this->dining;
        usort(
            $rows,
            static function (array $a, array $b): int {
                return (((string) ($a['group_type'] ?? '')) <=> ((string) ($b['group_type'] ?? '')))
                    ?: (((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)))
                    ?: (((int) ($a['dining_id'] ?? 0)) <=> ((int) ($b['dining_id'] ?? 0)));
            },
        );

        return $rows;
    }

    public function listEnabledHotels(): array
    {
        $rows = array_values(array_filter(
            $this->hotels,
            static fn (array $row): bool => (int) ($row['enabled'] ?? 0) === 1,
        ));

        usort(
            $rows,
            static function (array $a, array $b): int {
                return (((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)))
                    ?: (((int) ($a['hotel_id'] ?? 0)) <=> ((int) ($b['hotel_id'] ?? 0)));
            },
        );

        return $rows;
    }

    /** 测试辅助：注入一张场馆地图行（category=map）。 */
    public function seedMap(array $row): void
    {
        $this->seedFacility('map', $row);
    }

    /** 测试辅助：注入一条地图标记行（category=marker）。 */
    public function seedMarker(array $row): void
    {
        $this->seedFacility('marker', $row);
    }

    /** 测试辅助：注入一条展馆服务行（category=service）。 */
    public function seedService(array $row): void
    {
        $this->seedFacility('service', $row);
    }

    /** 测试辅助：注入一条餐饮行。 */
    public function seedDining(array $row): void
    {
        if (!array_key_exists('dining_id', $row)) {
            $row['dining_id'] = ++$this->autoId;
        }
        if (!array_key_exists('is_open', $row)) {
            $row['is_open'] = 1;
        }
        $this->dining[] = $row;
    }

    /** 测试辅助：注入一条酒店行。 */
    public function seedHotel(array $row): void
    {
        if (!array_key_exists('hotel_id', $row)) {
            $row['hotel_id'] = ++$this->autoId;
        }
        if (!array_key_exists('enabled', $row)) {
            $row['enabled'] = 1;
        }
        $this->hotels[] = $row;
    }

    /**
     * 注入设施行：强制 category、补默认 enabled=1 与自增 facility_id。
     *
     * @param array<string, mixed> $row
     */
    private function seedFacility(string $category, array $row): void
    {
        $row['category'] = $category;
        if (!array_key_exists('facility_id', $row)) {
            $row['facility_id'] = ++$this->autoId;
        }
        if (!array_key_exists('enabled', $row)) {
            $row['enabled'] = 1;
        }
        $this->facilities[] = $row;
    }

    /**
     * 取某类别启用的设施行（enabled=1，按 sort_order、facility_id 升序）。
     *
     * @return array<int, array<string, mixed>>
     */
    private function enabledFacilities(string $category): array
    {
        $rows = array_values(array_filter(
            $this->facilities,
            static fn (array $row): bool =>
                ($row['category'] ?? '') === $category && (int) ($row['enabled'] ?? 0) === 1,
        ));

        usort(
            $rows,
            static function (array $a, array $b): int {
                return (((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)))
                    ?: (((int) ($a['facility_id'] ?? 0)) <=> ((int) ($b['facility_id'] ?? 0)));
            },
        );

        return $rows;
    }
}
