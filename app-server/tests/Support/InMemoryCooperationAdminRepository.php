<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Cooperation\CooperationAdminRepository;

/**
 * 合作域【后台运营】仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Cooperation\CooperationAdminService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\CooperationAdminModel} 对齐：snake_case 列名、JSON 列为已解码 PHP 数组。
 * 复刻生产的筛选 / 排序口径：
 *  - listApplications()：类型 / 状态 / 跟进人精确匹配；姓名 / 手机 / 公司大小写不敏感子串匹配；
 *    提交时间区间（dateTo 仅日期补当日 23:59:59）；按 created_at、application_id 倒序；
 *  - listFollowLogs()  ：按 log_id 升序（时间线顺序）；
 *  - listAllEntries()  ：含隐藏项，按 sort_order、entry_id 升序；saveEntry 按 entry_key upsert。
 */
final class InMemoryCooperationAdminRepository implements CooperationAdminRepository
{
    /** @var array<int, array<string, mixed>> 申请行 */
    private array $applications = array();

    /** @var array<int, array<string, mixed>> 跟进记录 / 操作日志行 */
    private array $followLogs = array();

    /** @var array<int, array<string, mixed>> 入口配置行 */
    private array $entries = array();

    private int $logAutoId = 0;

    private int $entryAutoId = 900;

    // ───────────────────────── 申请处理池 ─────────────────────────

    public function listApplications(array $filters): array
    {
        $type     = trim((string) ($filters['applicationType'] ?? ''));
        $status   = trim((string) ($filters['status'] ?? ''));
        $assignee = (int) ($filters['assigneeUserId'] ?? 0);
        $name     = trim((string) ($filters['name'] ?? ''));
        $mobile   = trim((string) ($filters['mobile'] ?? ''));
        $company  = trim((string) ($filters['company'] ?? ''));
        $dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
        $dateTo   = trim((string) ($filters['dateTo'] ?? ''));
        $dateTo   = $dateTo !== '' && strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;

        $rows = array_filter($this->applications, static function (array $row) use (
            $type,
            $status,
            $assignee,
            $name,
            $mobile,
            $company,
            $dateFrom,
            $dateTo,
        ): bool {
            if ($type !== '' && (string) ($row['application_type'] ?? '') !== $type) {
                return false;
            }
            if ($status !== '' && (string) ($row['audit_status'] ?? '') !== $status) {
                return false;
            }
            if ($assignee > 0 && (int) ($row['assignee_user_id'] ?? 0) !== $assignee) {
                return false;
            }
            if ($name !== '' && !self::contains((string) ($row['contact_name'] ?? ''), $name)) {
                return false;
            }
            if ($mobile !== '' && !self::contains((string) ($row['contact_mobile'] ?? ''), $mobile)) {
                return false;
            }
            if ($company !== '' && !self::contains((string) ($row['contact_company'] ?? ''), $company)) {
                return false;
            }
            $createdAt = (string) ($row['created_at'] ?? '');
            if ($dateFrom !== '' && strcmp($createdAt, $dateFrom) < 0) {
                return false;
            }
            if ($dateTo !== '' && strcmp($createdAt, $dateTo) > 0) {
                return false;
            }

            return true;
        });

        usort($rows, static function (array $a, array $b): int {
            $byDate = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            if ($byDate !== 0) {
                return $byDate;
            }

            return (int) ($b['application_id'] ?? 0) <=> (int) ($a['application_id'] ?? 0);
        });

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

    // ───────────────────────── 跟进记录 / 操作日志 ─────────────────────────

    public function appendFollowLog(array $entry): void
    {
        $this->followLogs[] = array_merge(array('log_id' => ++$this->logAutoId), $entry);
    }

    public function listFollowLogs(int $applicationId): array
    {
        if ($applicationId <= 0) {
            return array();
        }
        $rows = array_filter(
            $this->followLogs,
            static fn (array $row): bool => (int) ($row['application_id'] ?? 0) === $applicationId,
        );
        usort($rows, static fn (array $a, array $b): int => (int) ($a['log_id'] ?? 0) <=> (int) ($b['log_id'] ?? 0));

        return array_values($rows);
    }

    // ───────────────────────── 入口配置 ─────────────────────────

    public function listAllEntries(): array
    {
        $rows = $this->entries;
        usort($rows, static function (array $a, array $b): int {
            return ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0))
                ?: ((int) ($a['entry_id'] ?? 0)) <=> ((int) ($b['entry_id'] ?? 0));
        });

        return array_values($rows);
    }

    public function findEntryByKey(string $entryKey): ?array
    {
        $key = trim($entryKey);
        if ($key === '') {
            return null;
        }
        foreach ($this->entries as $row) {
            if ((string) ($row['entry_key'] ?? '') === $key) {
                return $row;
            }
        }

        return null;
    }

    public function saveEntry(string $entryKey, array $attributes): int
    {
        $key = trim($entryKey);
        if ($key === '') {
            return 0;
        }
        foreach ($this->entries as $i => $row) {
            if ((string) ($row['entry_key'] ?? '') === $key) {
                $merged              = array_merge($row, $attributes, array('entry_key' => $key));
                $this->entries[$i]   = $merged;

                return (int) ($row['entry_id'] ?? 0);
            }
        }

        $newId           = ++$this->entryAutoId;
        $this->entries[] = array_merge($attributes, array('entry_id' => $newId, 'entry_key' => $key));

        return $newId;
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * 注入一条申请行（snake_case；content_payload 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedApplication(array $row): void
    {
        $this->applications[] = $row;
    }

    /**
     * 注入一条入口配置行（JSON 列为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedEntry(array $row): void
    {
        if (!array_key_exists('entry_id', $row)) {
            $row['entry_id'] = ++$this->entryAutoId;
        }
        $this->entries[] = $row;
    }

    /** 当前某申请的行（断言写入结果）。 */
    public function application(int $applicationId): ?array
    {
        return $this->findApplication($applicationId);
    }

    /**
     * 全部跟进记录 / 操作日志（按写入顺序，断言日志追加）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function logs(): array
    {
        return $this->followLogs;
    }

    /** 最近一条日志（无则 null）。 */
    public function lastLog(): ?array
    {
        if ($this->followLogs === array()) {
            return null;
        }

        return $this->followLogs[count($this->followLogs) - 1];
    }

    /** 入口配置总数（断言新增）。 */
    public function entryCount(): int
    {
        return count($this->entries);
    }

    /** 大小写不敏感子串匹配（镜像 MySQL utf8mb4 默认排序规则的 LIKE）。 */
    private static function contains(string $haystack, string $needle): bool
    {
        return mb_stripos($haystack, $needle) !== false;
    }
}
