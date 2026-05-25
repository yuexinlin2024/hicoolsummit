<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Exhibitor\ExhibitorRepository;

/**
 * 展商主体仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖：
 *  - 展商存在性校验（{@see \App\Domain\Social\FavoriteService} 收藏展商，seed() 预置 id）；
 *  - 展商列表 / 详情 / 展品（{@see \App\Domain\Exhibitor\ExhibitorService}，seedExhibitor()/seedProduct() 注入行）。
 *
 * 行形态与生产实现 {@see \App\Model\ExhibitorModel} 对齐：列名 snake_case、JSON 列为 PHP 数组。
 * listVisible()/findVisible() 复刻生产「可见性过滤（approved + publish=1）+ 升序」，使 service 单测
 * 喂受控行即可验证业务过滤（搜索/分类）与详情门控，DB 过滤靠真实库 smoke 验。
 */
final class InMemoryExhibitorRepository implements ExhibitorRepository
{
    /** @var array<int, true> 已存在的展商 id 集合（exists() 用，兼容 US-102 收藏校验）。 */
    private array $ids = array();

    /** @var array<int, array<string, mixed>> 展商行（exhibitor_id => row）。 */
    private array $exhibitors = array();

    /** @var array<int, array<int, array<string, mixed>>> 展品行（exhibitor_id => [row,...]）。 */
    private array $products = array();

    /** @var array<int, array<string, mixed>> 展商活动行（exhibitor_activity_id => row）。 */
    private array $activities = array();

    /** 模拟自增主键（createActivity 用）。 */
    private int $activityAutoId = 0;

    public function exists(int $exhibitorId): bool
    {
        return $exhibitorId > 0 && isset($this->ids[$exhibitorId]);
    }

    public function listVisible(): array
    {
        $rows = array();
        foreach ($this->exhibitors as $row) {
            if (($row['audit_status'] ?? '') === 'approved' && (int) ($row['publish_status'] ?? 0) === 1) {
                $rows[] = $row;
            }
        }

        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['exhibitor_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['exhibitor_id'] ?? 0));
        });

        return $rows;
    }

    public function findVisible(int $exhibitorId): ?array
    {
        if ($exhibitorId <= 0 || !isset($this->exhibitors[$exhibitorId])) {
            return null;
        }
        $row = $this->exhibitors[$exhibitorId];
        if (($row['audit_status'] ?? '') !== 'approved' || (int) ($row['publish_status'] ?? 0) !== 1) {
            return null;
        }

        return $row;
    }

    public function listProducts(int $exhibitorId): array
    {
        if ($exhibitorId <= 0) {
            return array();
        }
        $rows = $this->products[$exhibitorId] ?? array();

        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['product_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['product_id'] ?? 0));
        });

        return $rows;
    }

    public function listVisibleActivities(?int $exhibitorId = null): array
    {
        $rows = array();
        foreach ($this->activities as $row) {
            if (($row['audit_status'] ?? '') !== 'approved' || (int) ($row['enabled'] ?? 0) !== 1) {
                continue;
            }
            if ($exhibitorId !== null && $exhibitorId > 0 && (int) ($row['exhibitor_id'] ?? 0) !== $exhibitorId) {
                continue;
            }
            $rows[] = $row;
        }

        return $this->sortActivities($rows);
    }

    public function listActivitiesByExhibitor(int $exhibitorId): array
    {
        if ($exhibitorId <= 0) {
            return array();
        }

        $rows = array();
        foreach ($this->activities as $row) {
            if ((int) ($row['exhibitor_id'] ?? 0) === $exhibitorId) {
                $rows[] = $row;
            }
        }

        return $this->sortActivities($rows);
    }

    public function findActivity(int $activityId): ?array
    {
        if ($activityId <= 0 || !isset($this->activities[$activityId])) {
            return null;
        }

        return $this->activities[$activityId];
    }

    public function findByBoundUser(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        foreach ($this->exhibitors as $row) {
            if ((int) ($row['bound_user_id'] ?? 0) === $userId) {
                return $row;
            }
        }

        return null;
    }

    public function exhibitorNames(array $exhibitorIds): array
    {
        $map = array();
        foreach ($exhibitorIds as $id) {
            $id = (int) $id;
            if ($id > 0 && isset($this->exhibitors[$id])) {
                $name = $this->exhibitors[$id]['name'] ?? null;
                $map[$id] = is_array($name) ? $name : array();
            }
        }

        return $map;
    }

    public function createActivity(array $attributes): array
    {
        $id = ++$this->activityAutoId;
        $row = array_merge(array(
            'exhibitor_activity_id' => $id,
            'sort_order'            => 0,
        ), $attributes);
        $row['exhibitor_activity_id'] = $id;
        $this->activities[$id] = $row;

        return $row;
    }

    public function updateActivity(int $activityId, array $attributes): ?array
    {
        if ($activityId <= 0 || !isset($this->activities[$activityId])) {
            return null;
        }
        $this->activities[$activityId] = array_merge($this->activities[$activityId], $attributes);
        $this->activities[$activityId]['exhibitor_activity_id'] = $activityId;

        return $this->activities[$activityId];
    }

    public function deleteActivity(int $activityId): bool
    {
        if ($activityId <= 0 || !isset($this->activities[$activityId])) {
            return false;
        }
        unset($this->activities[$activityId]);

        return true;
    }

    /** 测试辅助：预置一个存在的展商 id（仅 exists() 用）。 */
    public function seed(int $exhibitorId): void
    {
        $this->ids[$exhibitorId] = true;
    }

    /**
     * 测试辅助：注入一条展商活动行（JSON 列以 PHP 数组提供）。
     *
     * @param array<string, mixed> $row hc_exhibitor_activity 行
     */
    public function seedActivity(array $row): void
    {
        $id = (int) ($row['exhibitor_activity_id'] ?? 0);
        if ($id <= 0) {
            $id = ++$this->activityAutoId;
            $row['exhibitor_activity_id'] = $id;
        } elseif ($id > $this->activityAutoId) {
            $this->activityAutoId = $id;
        }
        $this->activities[$id] = $row;
    }

    /**
     * 按 sort_order、exhibitor_activity_id 升序排序（复刻生产排序）。
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortActivities(array $rows): array
    {
        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['exhibitor_activity_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['exhibitor_activity_id'] ?? 0));
        });

        return $rows;
    }

    /**
     * 测试辅助：注入一条展商行（JSON 列以 PHP 数组提供）；同时登记到 exists() 集合。
     *
     * @param array<string, mixed> $row hc_exhibitor 行
     */
    public function seedExhibitor(array $row): void
    {
        $id = (int) ($row['exhibitor_id'] ?? 0);
        $this->exhibitors[$id] = $row;
        if ($id > 0) {
            $this->ids[$id] = true;
        }
    }

    /**
     * 测试辅助：为某展商注入一条展品行。
     *
     * @param int                  $exhibitorId 所属展商 id
     * @param array<string, mixed> $row         hc_product 行
     */
    public function seedProduct(int $exhibitorId, array $row): void
    {
        $this->products[$exhibitorId][] = $row;
    }
}
