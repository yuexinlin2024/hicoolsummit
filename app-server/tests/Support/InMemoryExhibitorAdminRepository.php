<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Exhibitor\ExhibitorAdminRepository;

/**
 * 展商域【后台运营】仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Exhibitor\ExhibitorAdminService} 与
 * {@see \App\Domain\Exhibitor\ExhibitorSyncService} 的业务分支。行形态与生产实现
 * {@see \App\Model\ExhibitorAdminModel} 对齐：snake_case 列名、JSON 列为已解码 PHP 数组。
 */
class InMemoryExhibitorAdminRepository implements ExhibitorAdminRepository
{
    /** @var array<int, array<string, mixed>> 展商主体行 */
    private array $exhibitors = array();

    /** @var array<int, array<string, mixed>> 成为展商申请行 */
    private array $applications = array();

    /** @var array<int, array<string, mixed>> 展商活动行 */
    private array $activities = array();

    /** @var array<int, array<string, mixed>> 同步日志行 */
    private array $syncLogs = array();

    // ───────────────────────── 展商主体 ─────────────────────────

    public function listExhibitors(): array
    {
        $rows = $this->exhibitors;
        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['exhibitor_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['exhibitor_id'] ?? 0));
        });

        return array_values($rows);
    }

    public function findExhibitor(int $exhibitorId): ?array
    {
        if ($exhibitorId <= 0) {
            return null;
        }
        foreach ($this->exhibitors as $row) {
            if ((int) ($row['exhibitor_id'] ?? 0) === $exhibitorId) {
                return $row;
            }
        }

        return null;
    }

    public function findBySourceId(string $sourceExhibitorId): ?array
    {
        $sourceId = trim($sourceExhibitorId);
        if ($sourceId === '') {
            return null;
        }
        foreach ($this->exhibitors as $row) {
            if ((string) ($row['source_exhibitor_id'] ?? '') === $sourceId) {
                return $row;
            }
        }

        return null;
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

    public function createExhibitor(array $attributes): int
    {
        $newId              = $this->nextId($this->exhibitors, 'exhibitor_id');
        $this->exhibitors[] = array_merge(
            array('bound_user_id' => null, 'publish_status' => 0, 'featured' => 0, 'sort_order' => 0),
            $attributes,
            array('exhibitor_id' => $newId),
        );

        return $newId;
    }

    public function updateExhibitor(int $exhibitorId, array $attributes): void
    {
        if ($exhibitorId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->exhibitors as $i => $row) {
            if ((int) ($row['exhibitor_id'] ?? 0) === $exhibitorId) {
                $this->exhibitors[$i] = array_merge($row, $attributes, array('exhibitor_id' => $exhibitorId));

                return;
            }
        }
    }

    public function setBoundUser(int $exhibitorId, ?int $userId): void
    {
        if ($exhibitorId <= 0) {
            return;
        }
        foreach ($this->exhibitors as $i => $row) {
            if ((int) ($row['exhibitor_id'] ?? 0) === $exhibitorId) {
                $this->exhibitors[$i]['bound_user_id'] = ($userId !== null && $userId > 0) ? $userId : null;

                return;
            }
        }
    }

    // ───────────────────────── 申请 ─────────────────────────

    public function listApplications(): array
    {
        $rows = $this->applications;
        usort($rows, static fn (array $a, array $b): int => (int) ($b['application_id'] ?? 0) <=> (int) ($a['application_id'] ?? 0));

        return array_values($rows);
    }

    public function findApplication(int $applicationId): ?array
    {
        if ($applicationId <= 0) {
            return null;
        }
        foreach ($this->applications as $row) {
            if ((int) ($row['application_id'] ?? 0) === $applicationId) {
                return $row;
            }
        }

        return null;
    }

    public function updateApplication(int $applicationId, array $attributes): void
    {
        if ($applicationId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->applications as $i => $row) {
            if ((int) ($row['application_id'] ?? 0) === $applicationId) {
                $this->applications[$i] = array_merge($row, $attributes, array('application_id' => $applicationId));

                return;
            }
        }
    }

    // ───────────────────────── 展商活动 ─────────────────────────

    public function listActivities(): array
    {
        $rows = $this->activities;
        usort($rows, static fn (array $a, array $b): int => (int) ($b['exhibitor_activity_id'] ?? 0) <=> (int) ($a['exhibitor_activity_id'] ?? 0));

        return array_values($rows);
    }

    public function findActivity(int $activityId): ?array
    {
        if ($activityId <= 0) {
            return null;
        }
        foreach ($this->activities as $row) {
            if ((int) ($row['exhibitor_activity_id'] ?? 0) === $activityId) {
                return $row;
            }
        }

        return null;
    }

    public function updateActivity(int $activityId, array $attributes): void
    {
        if ($activityId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->activities as $i => $row) {
            if ((int) ($row['exhibitor_activity_id'] ?? 0) === $activityId) {
                $this->activities[$i] = array_merge($row, $attributes, array('exhibitor_activity_id' => $activityId));

                return;
            }
        }
    }

    // ───────────────────────── 同步日志 ─────────────────────────

    public function recordSyncLog(array $attributes): int
    {
        $newId            = $this->nextId($this->syncLogs, 'sync_log_id');
        $this->syncLogs[] = array_merge($attributes, array('sync_log_id' => $newId));

        return $newId;
    }

    public function listSyncLogs(): array
    {
        $rows = $this->syncLogs;
        usort($rows, static fn (array $a, array $b): int => (int) ($b['sync_log_id'] ?? 0) <=> (int) ($a['sync_log_id'] ?? 0));

        return array_values($rows);
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /** @param array<string, mixed> $row */
    public function seedExhibitor(array $row): void
    {
        $this->exhibitors[] = $row;
    }

    /** @param array<string, mixed> $row */
    public function seedApplication(array $row): void
    {
        $this->applications[] = $row;
    }

    /** @param array<string, mixed> $row */
    public function seedActivity(array $row): void
    {
        $this->activities[] = $row;
    }

    public function exhibitorCount(): int
    {
        return count($this->exhibitors);
    }

    public function syncLogCount(): int
    {
        return count($this->syncLogs);
    }

    /** 最近一条同步日志（按记录顺序）。 @return array<string, mixed>|null */
    public function lastSyncLog(): ?array
    {
        $last = end($this->syncLogs);

        return $last === false ? null : $last;
    }

    /**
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
