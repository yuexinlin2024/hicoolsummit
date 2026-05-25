<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Config\ConfigRepository;

use function PhalApi\DI;

/**
 * 配置域数据访问（NotORM / MySQL · hc_stage / hc_agenda_category 后台管理 CRUD · US-105）
 *
 * {@see ConfigRepository} 的生产实现（与 C 端 {@see ActivityModel} 读同一批表、职责不同）：
 *  - 经 `DI()->notorm->stage` / `->agenda_category` 访问字典表（前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 列表【不过滤 enabled】（后台管理含停用项），按 sort_order、主键升序；
 *  - 删除前引用计数经 `->activity`（stage_id）/ `->agenda`（category_id）count；
 *  - 在边界完成 name 列 JSON 编解码，使业务/展示层始终拿到 PHP {zh,en} 数组（同 ActivityModel 口径）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class ConfigModel implements ConfigRepository
{
    // ───────────────────────── 分舞台 ─────────────────────────

    public function listStages(): array
    {
        $result = DI()->notorm->stage
            ->order('sort_order')
            ->order('stage_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeName(iterator_to_array($row));
        }

        return $rows;
    }

    public function findStage(int $stageId): ?array
    {
        if ($stageId <= 0) {
            return null;
        }

        $row = DI()->notorm->stage->where('stage_id', $stageId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeName(iterator_to_array($row));
    }

    public function createStage(array $attributes): int
    {
        $result = DI()->notorm->stage->insert($this->encodeName($attributes));
        if ($result === false) {
            return 0;
        }

        // NotORM insert 返回行对象，主键列（dbs key=id）被置为 lastInsertId（即新自增 id，与列名无关，同 ActivityModel）。
        return (int) ($result['id'] ?? $result['stage_id'] ?? 0);
    }

    public function updateStage(int $stageId, array $attributes): void
    {
        if ($stageId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->stage
            ->where('stage_id', $stageId)
            ->update($this->encodeName($attributes));
    }

    public function deleteStage(int $stageId): void
    {
        if ($stageId <= 0) {
            return;
        }

        DI()->notorm->stage->where('stage_id', $stageId)->delete();
    }

    public function countActivitiesByStage(int $stageId): int
    {
        if ($stageId <= 0) {
            return 0;
        }

        return (int) DI()->notorm->activity->where('stage_id', $stageId)->count('*');
    }

    // ───────────────────────── 议程分类 ─────────────────────────

    public function listAgendaCategories(): array
    {
        $result = DI()->notorm->agenda_category
            ->order('sort_order')
            ->order('category_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeName(iterator_to_array($row));
        }

        return $rows;
    }

    public function findAgendaCategory(int $categoryId): ?array
    {
        if ($categoryId <= 0) {
            return null;
        }

        $row = DI()->notorm->agenda_category->where('category_id', $categoryId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeName(iterator_to_array($row));
    }

    public function createAgendaCategory(array $attributes): int
    {
        $result = DI()->notorm->agenda_category->insert($this->encodeName($attributes));
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['category_id'] ?? 0);
    }

    public function updateAgendaCategory(int $categoryId, array $attributes): void
    {
        if ($categoryId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->agenda_category
            ->where('category_id', $categoryId)
            ->update($this->encodeName($attributes));
    }

    public function deleteAgendaCategory(int $categoryId): void
    {
        if ($categoryId <= 0) {
            return;
        }

        DI()->notorm->agenda_category->where('category_id', $categoryId)->delete();
    }

    public function countAgendasByCategory(int $categoryId): int
    {
        if ($categoryId <= 0) {
            return 0;
        }

        return (int) DI()->notorm->agenda->where('category_id', $categoryId)->count('*');
    }

    // ───────────────────────── JSON 边界编解码（name {zh,en}） ─────────────────────────

    /**
     * 写入前：name 列若为数组则编码为 JSON 字符串，其余原样（JSON 编解码只在本 Model 边界完成）。
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function encodeName(array $attributes): array
    {
        if (array_key_exists('name', $attributes) && is_array($attributes['name'])) {
            $attributes['name'] = json_encode($attributes['name'], JSON_UNESCAPED_UNICODE);
        }

        return $attributes;
    }

    /**
     * 读取后：name 列解码为 PHP 数组（{zh,en}），使上层始终拿到数组形态（同 ActivityModel 口径）。
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeName(array $row): array
    {
        if (array_key_exists('name', $row) && is_string($row['name'])) {
            $decoded = json_decode($row['name'], true);
            $row['name'] = is_array($decoded) ? $decoded : array();
        } elseif (array_key_exists('name', $row) && !is_array($row['name'])) {
            $row['name'] = array();
        }

        return $row;
    }
}
