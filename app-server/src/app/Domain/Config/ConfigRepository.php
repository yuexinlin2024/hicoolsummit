<?php

declare(strict_types=1);

namespace App\Domain\Config;

/**
 * 配置域仓储契约（hc_stage / hc_agenda_category 的【后台管理 CRUD】 · US-105）
 *
 * 与 {@see \App\Domain\Activity\ActivityRepository} 分工：
 *  - ActivityRepository（C 端读）只读【已启用】分舞台 / 议程分类（listEnabledStages / listAgendaCategories，
 *    供 app/ 日程 US-033、议程编辑 US-079 的筛选标签），按 enabled=1 过滤；
 *  - ConfigRepository（后台写）提供【全量】列表（含停用项，供运营管理）与增删改、删除前引用计数，
 *    供 admin 分舞台 / 议程分类管理（US-086）。两者读同一批表、职责不同，互不影响。
 *
 * 行形态约定（与活动域对称）：契约层只承诺关联数组、列名 snake_case、JSON 列（name）已解码为 PHP {zh,en} 数组；
 * 写入「行属性」时可翻译字段以【PHP {zh,en} 数组】传入、其余标量原样，JSON 编解码只在实现
 * （{@see \App\Model\ConfigModel}）边界完成。业务/服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 */
interface ConfigRepository
{
    // ───────────────────────── 分舞台（hc_stage） ─────────────────────────

    /**
     * 全部分舞台（含停用，按 sort_order、stage_id 升序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 分舞台行（name 已解码为 {zh,en} 数组）
     */
    public function listStages(): array;

    /**
     * 单个分舞台行（供更新 / 删除前存在性校验）。
     *
     * @param int $stageId 分舞台 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回分舞台行（name 已解码为数组），否则 null
     */
    public function findStage(int $stageId): ?array;

    /**
     * 新增分舞台，返回新 stage_id。
     *
     * @param array<string, mixed> $attributes 列属性（snake_case；name 为 {zh,en} 数组）
     * @return int 新分舞台 id
     */
    public function createStage(array $attributes): int;

    /**
     * 更新分舞台（仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $stageId    分舞台 id
     * @param array<string, mixed> $attributes 列属性（snake_case；name 为 {zh,en} 数组）
     */
    public function updateStage(int $stageId, array $attributes): void;

    /**
     * 删除分舞台。非正 id 不操作。删除前引用校验由服务层经 {@see countActivitiesByStage} 完成。
     *
     * @param int $stageId 分舞台 id
     */
    public function deleteStage(int $stageId): void;

    /**
     * 引用该分舞台的活动数（hc_activity.stage_id 命中），供删除前校验「是否被活动引用」。
     *
     * @param int $stageId 分舞台 id（非正值返回 0）
     * @return int 引用活动数（>0 表示被引用、不可删除）
     */
    public function countActivitiesByStage(int $stageId): int;

    // ───────────────────────── 议程分类（hc_agenda_category） ─────────────────────────

    /**
     * 全部议程分类（含停用，按 sort_order、category_id 升序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 议程分类行（name 已解码为 {zh,en} 数组）
     */
    public function listAgendaCategories(): array;

    /**
     * 单个议程分类行（供更新 / 删除前存在性校验）。
     *
     * @param int $categoryId 议程分类 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回议程分类行（name 已解码为数组），否则 null
     */
    public function findAgendaCategory(int $categoryId): ?array;

    /**
     * 新增议程分类，返回新 category_id。
     *
     * @param array<string, mixed> $attributes 列属性（snake_case；name 为 {zh,en} 数组）
     * @return int 新议程分类 id
     */
    public function createAgendaCategory(array $attributes): int;

    /**
     * 更新议程分类（仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $categoryId 议程分类 id
     * @param array<string, mixed> $attributes 列属性（snake_case；name 为 {zh,en} 数组）
     */
    public function updateAgendaCategory(int $categoryId, array $attributes): void;

    /**
     * 删除议程分类。非正 id 不操作。删除前引用校验由服务层经 {@see countAgendasByCategory} 完成。
     *
     * @param int $categoryId 议程分类 id
     */
    public function deleteAgendaCategory(int $categoryId): void;

    /**
     * 引用该议程分类的议程数（hc_agenda.category_id 命中），供删除前校验「是否被议程引用」。
     *
     * @param int $categoryId 议程分类 id（非正值返回 0）
     * @return int 引用议程数（>0 表示被引用、不可删除）
     */
    public function countAgendasByCategory(int $categoryId): int;
}
