<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Invite\InviteAdminRepository;

/**
 * 邀请域【后台运营】仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Invite\InviteAdminService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\InviteAdminModel} 对齐：snake_case 列名（本域无 JSON 列）。
 * 复刻生产的筛选 / 排序口径：
 *  - listStaffRelations()  ：姓名 / 部门 / 手机大小写不敏感子串匹配；状态精确匹配；按 id 升序；
 *  - listAllInviteRecords()：邀请人 / 是否内部员工 / 页面类型 / 语种 / 被邀请状态精确匹配；
 *    员工姓名 / 部门子串匹配；发起 / 成功时间区间（仅日期补当日 23:59:59）；按 created_at、id 倒序。
 */
final class InMemoryInviteAdminRepository implements InviteAdminRepository
{
    /** @var array<int, array<string, mixed>> 内部员工账号关联行 */
    private array $relations = array();

    /** @var array<int, array<string, mixed>> 邀请记录行 */
    private array $records = array();

    private int $relationAutoId = 0;

    // ───────────────────────── 内部员工账号关联 ─────────────────────────

    public function listStaffRelations(array $filters): array
    {
        $name       = trim((string) ($filters['name'] ?? ''));
        $department = trim((string) ($filters['department'] ?? ''));
        $mobile     = trim((string) ($filters['mobile'] ?? ''));
        $status     = trim((string) ($filters['status'] ?? ''));

        $rows = array_filter($this->relations, static function (array $row) use ($name, $department, $mobile, $status): bool {
            if ($name !== '' && !self::contains((string) ($row['staff_name'] ?? ''), $name)) {
                return false;
            }
            if ($department !== '' && !self::contains((string) ($row['department'] ?? ''), $department)) {
                return false;
            }
            if ($mobile !== '' && !self::contains((string) ($row['mobile'] ?? ''), $mobile)) {
                return false;
            }
            if ($status !== '' && (int) ($row['status'] ?? 1) !== (int) $status) {
                return false;
            }

            return true;
        });

        usort($rows, static fn (array $a, array $b): int => (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));

        return array_values($rows);
    }

    public function findStaffRelation(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        foreach ($this->relations as $row) {
            if ((int) ($row['id'] ?? 0) === $id) {
                return $row;
            }
        }

        return null;
    }

    public function findStaffRelationByMobile(string $mobile): ?array
    {
        $value = trim($mobile);
        if ($value === '') {
            return null;
        }
        foreach ($this->relations as $row) {
            if ((string) ($row['mobile'] ?? '') === $value) {
                return $row;
            }
        }

        return null;
    }

    public function findStaffRelationByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        foreach ($this->relations as $row) {
            if ((int) ($row['user_id'] ?? 0) === $userId) {
                return $row;
            }
        }

        return null;
    }

    public function createStaffRelation(array $attributes): int
    {
        $id                = ++$this->relationAutoId;
        $this->relations[] = array_merge($attributes, array('id' => $id));

        return $id;
    }

    public function updateStaffRelation(int $id, array $attributes): void
    {
        if ($id <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->relations as $i => $row) {
            if ((int) ($row['id'] ?? 0) === $id) {
                $this->relations[$i] = array_merge($row, $attributes, array('id' => $id));

                return;
            }
        }
    }

    // ───────────────────────── 邀请记录全量 ─────────────────────────

    public function listAllInviteRecords(array $filters): array
    {
        $inviter     = (int) ($filters['inviterUserId'] ?? 0);
        $isInternal  = trim((string) ($filters['isInternalStaff'] ?? ''));
        $staffName   = trim((string) ($filters['staffName'] ?? ''));
        $department  = trim((string) ($filters['department'] ?? ''));
        $pageType    = trim((string) ($filters['pageType'] ?? ''));
        $lang        = trim((string) ($filters['lang'] ?? ''));
        $visitStatus = trim((string) ($filters['visitStatus'] ?? ''));
        $dateFrom    = trim((string) ($filters['dateFrom'] ?? ''));
        $dateTo      = self::endOfDay(trim((string) ($filters['dateTo'] ?? '')));
        $successFrom = trim((string) ($filters['successFrom'] ?? ''));
        $successTo   = self::endOfDay(trim((string) ($filters['successTo'] ?? '')));

        $rows = array_filter($this->records, static function (array $row) use (
            $inviter,
            $isInternal,
            $staffName,
            $department,
            $pageType,
            $lang,
            $visitStatus,
            $dateFrom,
            $dateTo,
            $successFrom,
            $successTo,
        ): bool {
            if ($inviter > 0 && (int) ($row['inviter_user_id'] ?? 0) !== $inviter) {
                return false;
            }
            if ($isInternal !== '' && (int) ($row['is_internal_staff'] ?? 0) !== (int) $isInternal) {
                return false;
            }
            if ($staffName !== '' && !self::contains((string) ($row['staff_name'] ?? ''), $staffName)) {
                return false;
            }
            if ($department !== '' && !self::contains((string) ($row['staff_department'] ?? ''), $department)) {
                return false;
            }
            if ($pageType !== '' && (string) ($row['page_type'] ?? '') !== $pageType) {
                return false;
            }
            if ($lang !== '' && (string) ($row['lang'] ?? '') !== $lang) {
                return false;
            }
            if ($visitStatus !== '' && (string) ($row['visit_status'] ?? '') !== $visitStatus) {
                return false;
            }
            $createdAt = (string) ($row['created_at'] ?? '');
            if ($dateFrom !== '' && strcmp($createdAt, $dateFrom) < 0) {
                return false;
            }
            if ($dateTo !== '' && strcmp($createdAt, $dateTo) > 0) {
                return false;
            }
            $successAt = (string) ($row['success_at'] ?? '');
            if ($successFrom !== '' && ($successAt === '' || strcmp($successAt, $successFrom) < 0)) {
                return false;
            }
            if ($successTo !== '' && ($successAt === '' || strcmp($successAt, $successTo) > 0)) {
                return false;
            }

            return true;
        });

        usort($rows, static function (array $a, array $b): int {
            $byDate = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            if ($byDate !== 0) {
                return $byDate;
            }

            return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
        });

        return array_values($rows);
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * 注入一条内部员工账号关联行（snake_case）。
     *
     * @param array<string, mixed> $row
     */
    public function seedRelation(array $row): void
    {
        if (!array_key_exists('id', $row)) {
            $row['id'] = ++$this->relationAutoId;
        } else {
            $this->relationAutoId = max($this->relationAutoId, (int) $row['id']);
        }
        $this->relations[] = $row;
    }

    /**
     * 注入一条邀请记录行（snake_case）。
     *
     * @param array<string, mixed> $row
     */
    public function seedRecord(array $row): void
    {
        $this->records[] = $row;
    }

    /** 当前某关联的行（断言写入结果）。 */
    public function relation(int $id): ?array
    {
        return $this->findStaffRelation($id);
    }

    /** 关联总数（断言新增）。 */
    public function relationCount(): int
    {
        return count($this->relations);
    }

    /** 大小写不敏感子串匹配（镜像 MySQL utf8mb4 默认排序规则的 LIKE）。 */
    private static function contains(string $haystack, string $needle): bool
    {
        return mb_stripos($haystack, $needle) !== false;
    }

    /** 时间上界归一：仅日期（10 字符）→ 补当日 23:59:59，否则原样。 */
    private static function endOfDay(string $value): string
    {
        return $value !== '' && strlen($value) === 10 ? $value . ' 23:59:59' : $value;
    }
}
