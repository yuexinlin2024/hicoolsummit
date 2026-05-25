<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Exhibitor\ExhibitorAdminRepository;

use function PhalApi\DI;

/**
 * 展商域【后台运营】数据访问（NotORM / MySQL）
 *
 * {@see ExhibitorAdminRepository} 的生产实现，沿用 {@see ExhibitorModel} / {@see TicketAdminModel} 既有范式：
 *  - 经 `DI()->notorm->exhibitor` / `->exhibitor_application` / `->exhibitor_activity` / `->exhibitor_sync_log` 访问表
 *    （表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界完成 JSON 列编解码（写时 encode 数组列、读时 decode 为 PHP 数组），使业务 / 展示层始终拿数组；
 *  - 用显式 where（不依赖全局 key=id 配置，同 ExhibitorModel）。
 *
 * 与 C 端读写仓储 {@see ExhibitorModel} 读 / 写同一批表、职责不同（后台全量 + 审核 / 同步 / 绑定），各自独立。
 * NotORM 连接延时加载（bootstrap 闭包），构造期不触碰 DB；DB 行为靠 php -l + 运行时 smoke 验，不写单元测试。
 */
final class ExhibitorAdminModel implements ExhibitorAdminRepository
{
    /** 展商主体的 JSON 列。 */
    private const EXHIBITOR_JSON_COLUMNS = array(
        'name',
        'intro',
        'venue_name',
        'contact_name',
        'qr_code',
        'benefit_list',
        'setup_guide_doc',
    );

    /** 展商活动的 JSON 列。 */
    private const ACTIVITY_JSON_COLUMNS = array('title', 'summary', 'gallery_images', 'location');

    // ───────────────────────── 展商主体 ─────────────────────────

    public function listExhibitors(): array
    {
        $result = DI()->notorm->exhibitor
            ->order('sort_order')
            ->order('exhibitor_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::EXHIBITOR_JSON_COLUMNS);
        }

        return $rows;
    }

    public function findExhibitor(int $exhibitorId): ?array
    {
        if ($exhibitorId <= 0) {
            return null;
        }

        $row = DI()->notorm->exhibitor
            ->where('exhibitor_id', $exhibitorId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::EXHIBITOR_JSON_COLUMNS);
    }

    public function findBySourceId(string $sourceExhibitorId): ?array
    {
        $sourceId = trim($sourceExhibitorId);
        if ($sourceId === '') {
            return null;
        }

        $row = DI()->notorm->exhibitor
            ->where('source_exhibitor_id', $sourceId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::EXHIBITOR_JSON_COLUMNS);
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

    public function createExhibitor(array $attributes): int
    {
        $insert = $this->encodeJsonColumns($attributes, self::EXHIBITOR_JSON_COLUMNS);
        $result = DI()->notorm->exhibitor->insert($insert);
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['exhibitor_id'] ?? 0);
    }

    public function updateExhibitor(int $exhibitorId, array $attributes): void
    {
        if ($exhibitorId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->exhibitor
            ->where('exhibitor_id', $exhibitorId)
            ->update($this->encodeJsonColumns($attributes, self::EXHIBITOR_JSON_COLUMNS));
    }

    public function setBoundUser(int $exhibitorId, ?int $userId): void
    {
        if ($exhibitorId <= 0) {
            return;
        }

        DI()->notorm->exhibitor
            ->where('exhibitor_id', $exhibitorId)
            ->update(array('bound_user_id' => ($userId !== null && $userId > 0) ? $userId : null));
    }

    // ───────────────────────── 成为展商申请 ─────────────────────────

    public function listApplications(): array
    {
        $result = DI()->notorm->exhibitor_application
            ->order('created_at DESC')
            ->order('application_id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    public function findApplication(int $applicationId): ?array
    {
        if ($applicationId <= 0) {
            return null;
        }

        $row = DI()->notorm->exhibitor_application
            ->where('application_id', $applicationId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function updateApplication(int $applicationId, array $attributes): void
    {
        if ($applicationId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->exhibitor_application
            ->where('application_id', $applicationId)
            ->update($attributes);
    }

    // ───────────────────────── 展商活动 ─────────────────────────

    public function listActivities(): array
    {
        $result = DI()->notorm->exhibitor_activity
            ->order('created_at DESC')
            ->order('exhibitor_activity_id DESC');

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

    public function updateActivity(int $activityId, array $attributes): void
    {
        if ($activityId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->exhibitor_activity
            ->where('exhibitor_activity_id', $activityId)
            ->update($attributes);
    }

    // ───────────────────────── 同步日志 ─────────────────────────

    public function recordSyncLog(array $attributes): int
    {
        $result = DI()->notorm->exhibitor_sync_log->insert($attributes);
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['sync_log_id'] ?? 0);
    }

    public function listSyncLogs(): array
    {
        $result = DI()->notorm->exhibitor_sync_log
            ->order('created_at DESC')
            ->order('sync_log_id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    // ───────────────────────── JSON 列编解码 ─────────────────────────

    /**
     * 写入前：把指定列中的数组值编码为 JSON 字符串，其余原样保留。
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
     * 把指定 JSON 列解码为 PHP 数组（同 ExhibitorModel 口径）。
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
