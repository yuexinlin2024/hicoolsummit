<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Exhibitor\ExhibitorRepository;

use function PhalApi\DI;

/**
 * 展商主体数据访问（NotORM / MySQL · hc_exhibitor / hc_product 表）
 *
 * {@see ExhibitorRepository} 的生产实现，沿用 {@see UserModel} / {@see ActivityModel} 既有范式：
 *  - 经 `DI()->notorm->exhibitor` / `->product` 访问对应表（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界完成 JSON 列（name/intro/venue_name/contact_name/qr_code/benefit_list/setup_guide_doc）解码，
 *    使业务/展示层始终拿到 PHP 数组（同 ActivityModel decodeJsonColumns 口径）；
 *  - 用显式 where（不依赖全局 key=id 配置，同 UserModel）。
 *
 * 前台可见 = audit_status='approved' AND publish_status=1（两字段独立，审核通过后仍可手动下架）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class ExhibitorModel implements ExhibitorRepository
{
    /** 展商主体的 JSON 列（解码为 PHP 数组后交上层）。 */
    private const EXHIBITOR_JSON_COLUMNS = array(
        'name',
        'intro',
        'venue_name',
        'contact_name',
        'qr_code',
        'benefit_list',
        'setup_guide_doc',
    );

    /** 展品的 JSON 列。 */
    private const PRODUCT_JSON_COLUMNS = array('name', 'description');

    /** 展商活动的 JSON 列（解码为 PHP 数组 / {zh,en} 后交上层）。 */
    private const ACTIVITY_JSON_COLUMNS = array('title', 'summary', 'gallery_images', 'location');

    public function exists(int $exhibitorId): bool
    {
        if ($exhibitorId <= 0) {
            return false;
        }

        $row = DI()->notorm->exhibitor
            ->select('exhibitor_id')
            ->where('exhibitor_id', $exhibitorId)
            ->fetch();

        return !($row === false || $row === null);
    }

    public function listVisible(): array
    {
        $result = DI()->notorm->exhibitor
            ->where('audit_status', 'approved')
            ->where('publish_status', 1)
            ->order('sort_order')
            ->order('exhibitor_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::EXHIBITOR_JSON_COLUMNS);
        }

        return $rows;
    }

    public function findVisible(int $exhibitorId): ?array
    {
        if ($exhibitorId <= 0) {
            return null;
        }

        $row = DI()->notorm->exhibitor
            ->where('exhibitor_id', $exhibitorId)
            ->where('audit_status', 'approved')
            ->where('publish_status', 1)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::EXHIBITOR_JSON_COLUMNS);
    }

    public function listProducts(int $exhibitorId): array
    {
        if ($exhibitorId <= 0) {
            return array();
        }

        $result = DI()->notorm->product
            ->where('exhibitor_id', $exhibitorId)
            ->order('sort_order')
            ->order('product_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::PRODUCT_JSON_COLUMNS);
        }

        return $rows;
    }

    public function listVisibleActivities(?int $exhibitorId = null): array
    {
        $result = DI()->notorm->exhibitor_activity
            ->where('audit_status', 'approved')
            ->where('enabled', 1);
        if ($exhibitorId !== null && $exhibitorId > 0) {
            $result = $result->where('exhibitor_id', $exhibitorId);
        }
        $result = $result->order('sort_order')->order('exhibitor_activity_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::ACTIVITY_JSON_COLUMNS);
        }

        return $rows;
    }

    public function listActivitiesByExhibitor(int $exhibitorId): array
    {
        if ($exhibitorId <= 0) {
            return array();
        }

        $result = DI()->notorm->exhibitor_activity
            ->where('exhibitor_id', $exhibitorId)
            ->order('sort_order')
            ->order('exhibitor_activity_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::ACTIVITY_JSON_COLUMNS);
        }

        return $rows;
    }

    public function findActivity(int $activityId): ?array
    {
        if ($activityId <= 0) {
            return null;
        }

        $row = DI()->notorm->exhibitor_activity
            ->where('exhibitor_activity_id', $activityId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::ACTIVITY_JSON_COLUMNS);
    }

    public function findByBoundUser(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->exhibitor
            ->where('bound_user_id', $userId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::EXHIBITOR_JSON_COLUMNS);
    }

    public function exhibitorNames(array $exhibitorIds): array
    {
        $ids = array();
        foreach ($exhibitorIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === array()) {
            return array();
        }

        $result = DI()->notorm->exhibitor
            ->select('exhibitor_id, name')
            ->where('exhibitor_id', array_values($ids));

        $map = array();
        foreach ($result as $row) {
            $arr = iterator_to_array($row);
            $exhibitorId = (int) ($arr['exhibitor_id'] ?? 0);
            $name = $arr['name'] ?? null;
            if (is_string($name)) {
                $decoded = json_decode($name, true);
                $name = is_array($decoded) ? $decoded : array();
            }
            $map[$exhibitorId] = is_array($name) ? $name : array();
        }

        return $map;
    }

    public function createActivity(array $attributes): array
    {
        $insert = $this->encodeJsonColumns($attributes, self::ACTIVITY_JSON_COLUMNS);
        $result = DI()->notorm->exhibitor_activity->insert($insert);
        if ($result === false) {
            return $this->decodeJsonColumns($insert, self::ACTIVITY_JSON_COLUMNS);
        }

        // NotORM insert 返回行对象，主键列（dbs key=id）被置为 lastInsertId（即新自增 id，与列名无关）。
        $newId = (int) ($result['id'] ?? $result['exhibitor_activity_id'] ?? 0);
        $row = $newId > 0 ? $this->findActivity($newId) : null;

        return $row ?? $this->decodeJsonColumns($insert, self::ACTIVITY_JSON_COLUMNS);
    }

    public function updateActivity(int $activityId, array $attributes): ?array
    {
        if ($activityId <= 0) {
            return null;
        }
        if ($attributes !== array()) {
            DI()->notorm->exhibitor_activity
                ->where('exhibitor_activity_id', $activityId)
                ->update($this->encodeJsonColumns($attributes, self::ACTIVITY_JSON_COLUMNS));
        }

        // 统一回查完整行（NotORM update 返回受影响行数，值未变化时为 0，仍需返回当前行）。
        return $this->findActivity($activityId);
    }

    public function deleteActivity(int $activityId): bool
    {
        if ($activityId <= 0) {
            return false;
        }

        $affected = DI()->notorm->exhibitor_activity
            ->where('exhibitor_activity_id', $activityId)
            ->delete();

        return (int) $affected > 0;
    }

    /**
     * 写入前：把指定列中的数组值编码为 JSON 字符串（多语言 {zh,en} / 列表），其余原样保留。
     *
     * @param array<string, mixed> $attributes
     * @param string[]             $columns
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
     * 把指定 JSON 列解码为 PHP 数组（{zh,en} / 列表），使上层始终拿到数组形态（同 ActivityModel 口径）。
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
