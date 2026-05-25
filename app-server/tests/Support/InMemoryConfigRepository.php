<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Config\ConfigRepository;

/**
 * 配置域仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Config\ConfigService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\ConfigModel} 对齐：snake_case 列名、name 为已解码 PHP {zh,en} 数组。
 *  - listStages() / listAgendaCategories() 返回【全量】（含停用），按 sort_order、主键升序（后台管理口径）；
 *  - 引用计数（countActivitiesByStage / countAgendasByCategory）由 seed 的引用记录派生，供删除前校验。
 */
final class InMemoryConfigRepository implements ConfigRepository
{
    /** @var array<int, array<string, mixed>> 分舞台行 */
    private array $stages = array();

    /** @var array<int, array<string, mixed>> 议程分类行 */
    private array $categories = array();

    /** @var int[] 引用各分舞台的活动（每个元素是一条活动引用的 stage_id） */
    private array $activityStageRefs = array();

    /** @var int[] 引用各议程分类的议程（每个元素是一条议程引用的 category_id） */
    private array $agendaCategoryRefs = array();

    // ───────────────────────── 分舞台 ─────────────────────────

    public function listStages(): array
    {
        $rows = $this->stages;
        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['stage_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['stage_id'] ?? 0));
        });

        return array_values($rows);
    }

    public function findStage(int $stageId): ?array
    {
        if ($stageId <= 0) {
            return null;
        }
        foreach ($this->stages as $row) {
            if ((int) ($row['stage_id'] ?? 0) === $stageId) {
                return $row;
            }
        }

        return null;
    }

    public function createStage(array $attributes): int
    {
        $newId = $this->nextId($this->stages, 'stage_id');
        $this->stages[] = array_merge($attributes, array('stage_id' => $newId));

        return $newId;
    }

    public function updateStage(int $stageId, array $attributes): void
    {
        if ($stageId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->stages as $i => $row) {
            if ((int) ($row['stage_id'] ?? 0) === $stageId) {
                $this->stages[$i] = array_merge($row, $attributes, array('stage_id' => $stageId));

                return;
            }
        }
    }

    public function deleteStage(int $stageId): void
    {
        if ($stageId <= 0) {
            return;
        }
        $this->stages = array_values(array_filter(
            $this->stages,
            static fn (array $row): bool => (int) ($row['stage_id'] ?? 0) !== $stageId,
        ));
    }

    public function countActivitiesByStage(int $stageId): int
    {
        if ($stageId <= 0) {
            return 0;
        }

        return count(array_filter(
            $this->activityStageRefs,
            static fn (int $ref): bool => $ref === $stageId,
        ));
    }

    // ───────────────────────── 议程分类 ─────────────────────────

    public function listAgendaCategories(): array
    {
        $rows = $this->categories;
        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['category_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['category_id'] ?? 0));
        });

        return array_values($rows);
    }

    public function findAgendaCategory(int $categoryId): ?array
    {
        if ($categoryId <= 0) {
            return null;
        }
        foreach ($this->categories as $row) {
            if ((int) ($row['category_id'] ?? 0) === $categoryId) {
                return $row;
            }
        }

        return null;
    }

    public function createAgendaCategory(array $attributes): int
    {
        $newId = $this->nextId($this->categories, 'category_id');
        $this->categories[] = array_merge($attributes, array('category_id' => $newId));

        return $newId;
    }

    public function updateAgendaCategory(int $categoryId, array $attributes): void
    {
        if ($categoryId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->categories as $i => $row) {
            if ((int) ($row['category_id'] ?? 0) === $categoryId) {
                $this->categories[$i] = array_merge($row, $attributes, array('category_id' => $categoryId));

                return;
            }
        }
    }

    public function deleteAgendaCategory(int $categoryId): void
    {
        if ($categoryId <= 0) {
            return;
        }
        $this->categories = array_values(array_filter(
            $this->categories,
            static fn (array $row): bool => (int) ($row['category_id'] ?? 0) !== $categoryId,
        ));
    }

    public function countAgendasByCategory(int $categoryId): int
    {
        if ($categoryId <= 0) {
            return 0;
        }

        return count(array_filter(
            $this->agendaCategoryRefs,
            static fn (int $ref): bool => $ref === $categoryId,
        ));
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * 注入一行分舞台（name 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedStage(array $row): void
    {
        $this->stages[] = $row;
    }

    /**
     * 注入一行议程分类（name 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedAgendaCategory(array $row): void
    {
        $this->categories[] = $row;
    }

    /** 注入一条引用该分舞台的活动（供删除前引用计数）。 */
    public function seedActivityReferencingStage(int $stageId): void
    {
        if ($stageId > 0) {
            $this->activityStageRefs[] = $stageId;
        }
    }

    /** 注入一条引用该议程分类的议程（供删除前引用计数）。 */
    public function seedAgendaReferencingCategory(int $categoryId): void
    {
        if ($categoryId > 0) {
            $this->agendaCategoryRefs[] = $categoryId;
        }
    }

    /** 当前分舞台总数（断言增删落库）。 */
    public function stageCount(): int
    {
        return count($this->stages);
    }

    /** 当前议程分类总数（断言增删落库）。 */
    public function categoryCount(): int
    {
        return count($this->categories);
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
}
