<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Venue\VenueAdminRepository;

/**
 * 场馆域【后台运营】仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Venue\VenueAdminService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\VenueAdminModel} 对齐：snake_case 列名、JSON 列为已解码 PHP 数组。
 * 复刻生产的排序口径：
 *  - listFacilities(category)：按 sort_order、facility_id 升序（含停用项）；
 *  - listDining()            ：按 group_type、sort_order、dining_id 升序（含关闭项）；
 *  - listHotels()            ：按 sort_order、hotel_id 升序（含停用项）；
 *  - saveX(null/<=0, attrs)  ：新增（补自增主键）；saveX(id>0, attrs)：合并更新（不覆盖主键）。
 */
final class InMemoryVenueAdminRepository implements VenueAdminRepository
{
    /** @var array<int, array<string, mixed>> 设施行（map/marker/service 混存，按 category 过滤） */
    private array $facilities = array();

    /** @var array<int, array<string, mixed>> 餐饮行 */
    private array $dining = array();

    /** @var array<int, array<string, mixed>> 酒店行 */
    private array $hotels = array();

    private int $facilityAutoId = 1000;

    private int $diningAutoId = 2000;

    private int $hotelAutoId = 3000;

    // ───────────────────────── 设施 ─────────────────────────

    public function listFacilities(string $category): array
    {
        $rows = array_values(array_filter(
            $this->facilities,
            static fn (array $row): bool => (string) ($row['category'] ?? '') === $category,
        ));

        usort($rows, static function (array $a, array $b): int {
            return (((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)))
                ?: (((int) ($a['facility_id'] ?? 0)) <=> ((int) ($b['facility_id'] ?? 0)));
        });

        return $rows;
    }

    public function findFacility(int $facilityId): ?array
    {
        if ($facilityId <= 0) {
            return null;
        }
        foreach ($this->facilities as $row) {
            if ((int) ($row['facility_id'] ?? 0) === $facilityId) {
                return $row;
            }
        }

        return null;
    }

    public function saveFacility(?int $facilityId, array $attributes): int
    {
        if ($facilityId !== null && $facilityId > 0) {
            foreach ($this->facilities as $i => $row) {
                if ((int) ($row['facility_id'] ?? 0) === $facilityId) {
                    $merged = array_merge($row, $attributes, array('facility_id' => $facilityId));
                    unset($merged['category']);
                    $merged['category']    = $row['category'] ?? ($attributes['category'] ?? '');
                    $this->facilities[$i] = $merged;

                    return $facilityId;
                }
            }

            return 0;
        }

        $newId              = ++$this->facilityAutoId;
        $this->facilities[] = array_merge($attributes, array('facility_id' => $newId));

        return $newId;
    }

    public function deleteFacility(int $facilityId): void
    {
        if ($facilityId <= 0) {
            return;
        }
        $this->facilities = array_values(array_filter(
            $this->facilities,
            static fn (array $row): bool => (int) ($row['facility_id'] ?? 0) !== $facilityId,
        ));
    }

    // ───────────────────────── 餐饮 ─────────────────────────

    public function listDining(): array
    {
        $rows = $this->dining;
        usort($rows, static function (array $a, array $b): int {
            return (((string) ($a['group_type'] ?? '')) <=> ((string) ($b['group_type'] ?? '')))
                ?: (((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)))
                ?: (((int) ($a['dining_id'] ?? 0)) <=> ((int) ($b['dining_id'] ?? 0)));
        });

        return $rows;
    }

    public function findDining(int $diningId): ?array
    {
        if ($diningId <= 0) {
            return null;
        }
        foreach ($this->dining as $row) {
            if ((int) ($row['dining_id'] ?? 0) === $diningId) {
                return $row;
            }
        }

        return null;
    }

    public function saveDining(?int $diningId, array $attributes): int
    {
        if ($diningId !== null && $diningId > 0) {
            foreach ($this->dining as $i => $row) {
                if ((int) ($row['dining_id'] ?? 0) === $diningId) {
                    $this->dining[$i] = array_merge($row, $attributes, array('dining_id' => $diningId));

                    return $diningId;
                }
            }

            return 0;
        }

        $newId          = ++$this->diningAutoId;
        $this->dining[] = array_merge($attributes, array('dining_id' => $newId));

        return $newId;
    }

    public function deleteDining(int $diningId): void
    {
        if ($diningId <= 0) {
            return;
        }
        $this->dining = array_values(array_filter(
            $this->dining,
            static fn (array $row): bool => (int) ($row['dining_id'] ?? 0) !== $diningId,
        ));
    }

    // ───────────────────────── 酒店 ─────────────────────────

    public function listHotels(): array
    {
        $rows = $this->hotels;
        usort($rows, static function (array $a, array $b): int {
            return (((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)))
                ?: (((int) ($a['hotel_id'] ?? 0)) <=> ((int) ($b['hotel_id'] ?? 0)));
        });

        return $rows;
    }

    public function findHotel(int $hotelId): ?array
    {
        if ($hotelId <= 0) {
            return null;
        }
        foreach ($this->hotels as $row) {
            if ((int) ($row['hotel_id'] ?? 0) === $hotelId) {
                return $row;
            }
        }

        return null;
    }

    public function saveHotel(?int $hotelId, array $attributes): int
    {
        if ($hotelId !== null && $hotelId > 0) {
            foreach ($this->hotels as $i => $row) {
                if ((int) ($row['hotel_id'] ?? 0) === $hotelId) {
                    $this->hotels[$i] = array_merge($row, $attributes, array('hotel_id' => $hotelId));

                    return $hotelId;
                }
            }

            return 0;
        }

        $newId          = ++$this->hotelAutoId;
        $this->hotels[] = array_merge($attributes, array('hotel_id' => $newId));

        return $newId;
    }

    public function deleteHotel(int $hotelId): void
    {
        if ($hotelId <= 0) {
            return;
        }
        $this->hotels = array_values(array_filter(
            $this->hotels,
            static fn (array $row): bool => (int) ($row['hotel_id'] ?? 0) !== $hotelId,
        ));
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * 注入一条设施行（强制 category，补默认 enabled=1 与自增 facility_id）。
     *
     * @param array<string, mixed> $row
     */
    public function seedFacility(string $category, array $row): void
    {
        $row['category'] = $category;
        if (!array_key_exists('facility_id', $row)) {
            $row['facility_id'] = ++$this->facilityAutoId;
        }
        if (!array_key_exists('enabled', $row)) {
            $row['enabled'] = 1;
        }
        $this->facilities[] = $row;
    }

    /**
     * 注入一条餐饮行。
     *
     * @param array<string, mixed> $row
     */
    public function seedDining(array $row): void
    {
        if (!array_key_exists('dining_id', $row)) {
            $row['dining_id'] = ++$this->diningAutoId;
        }
        $this->dining[] = $row;
    }

    /**
     * 注入一条酒店行。
     *
     * @param array<string, mixed> $row
     */
    public function seedHotel(array $row): void
    {
        if (!array_key_exists('hotel_id', $row)) {
            $row['hotel_id'] = ++$this->hotelAutoId;
        }
        $this->hotels[] = $row;
    }

    /** 设施总数（断言新增 / 删除）。 */
    public function facilityCount(): int
    {
        return count($this->facilities);
    }

    /** 餐饮总数。 */
    public function diningCount(): int
    {
        return count($this->dining);
    }

    /** 酒店总数。 */
    public function hotelCount(): int
    {
        return count($this->hotels);
    }
}
