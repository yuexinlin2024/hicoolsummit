<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\SocialAdminRepository;

/**
 * 社交域【后台运营】仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Social\SocialAdminService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\SocialAdminModel} 对齐：snake_case 列名、JSON 列为已解码 PHP 数组。
 * 复刻生产的筛选 / 排序口径：
 *  - listIntentions()：类型 / 目标 / 状态 / 跟进人精确匹配；提交人 / 公司大小写不敏感子串匹配；
 *    提交时间区间（dateTo 仅日期补当日 23:59:59）；按 created_at、intention_id 倒序；
 *  - saveCardConfig() ：按 user_id upsert（uniq_user）。
 */
final class InMemorySocialAdminRepository implements SocialAdminRepository
{
    /** @var array<int, array<string, mixed>> 交流意向行 */
    private array $intentions = array();

    /** @var array<int, array<string, mixed>> 名片配置行 */
    private array $cards = array();

    private int $cardAutoId = 700;

    // ───────────────────────── 交流意向处理池 ─────────────────────────

    public function listIntentions(array $filters): array
    {
        $targetType    = trim((string) ($filters['targetType'] ?? ''));
        $targetId      = (int) ($filters['targetId'] ?? 0);
        $intentionType = trim((string) ($filters['intentionType'] ?? ''));
        $status        = trim((string) ($filters['status'] ?? ''));
        $assignee      = (int) ($filters['assigneeUserId'] ?? 0);
        $name          = trim((string) ($filters['name'] ?? ''));
        $company       = trim((string) ($filters['company'] ?? ''));
        $dateFrom      = trim((string) ($filters['dateFrom'] ?? ''));
        $dateTo        = trim((string) ($filters['dateTo'] ?? ''));
        $dateTo        = $dateTo !== '' && strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;

        $rows = array_filter($this->intentions, static function (array $row) use (
            $targetType,
            $targetId,
            $intentionType,
            $status,
            $assignee,
            $name,
            $company,
            $dateFrom,
            $dateTo,
        ): bool {
            if ($targetType !== '' && (string) ($row['target_type'] ?? '') !== $targetType) {
                return false;
            }
            if ($targetId > 0 && (int) ($row['target_id'] ?? 0) !== $targetId) {
                return false;
            }
            if ($intentionType !== '' && (string) ($row['intention_type'] ?? '') !== $intentionType) {
                return false;
            }
            if ($status !== '' && (string) ($row['process_status'] ?? '') !== $status) {
                return false;
            }
            if ($assignee > 0 && (int) ($row['assignee_user_id'] ?? 0) !== $assignee) {
                return false;
            }
            if ($name !== '' && !self::contains((string) ($row['submitter_name'] ?? ''), $name)) {
                return false;
            }
            if ($company !== '' && !self::contains((string) ($row['submitter_company'] ?? ''), $company)) {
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

            return (int) ($b['intention_id'] ?? 0) <=> (int) ($a['intention_id'] ?? 0);
        });

        return array_values($rows);
    }

    public function findIntention(int $intentionId): ?array
    {
        if ($intentionId <= 0) {
            return null;
        }
        foreach ($this->intentions as $row) {
            if ((int) ($row['intention_id'] ?? 0) === $intentionId) {
                return $row;
            }
        }

        return null;
    }

    public function updateIntention(int $intentionId, array $attributes): void
    {
        if ($intentionId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->intentions as $i => $row) {
            if ((int) ($row['intention_id'] ?? 0) === $intentionId) {
                $this->intentions[$i] = array_merge($row, $attributes, array('intention_id' => $intentionId));

                return;
            }
        }
    }

    // ───────────────────────── 联系能力统一配置 ─────────────────────────

    public function findCardByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        foreach ($this->cards as $row) {
            if ((int) ($row['user_id'] ?? 0) === $userId) {
                return $row;
            }
        }

        return null;
    }

    public function saveCardConfig(int $userId, array $attributes): array
    {
        if ($userId <= 0) {
            return array();
        }
        foreach ($this->cards as $i => $row) {
            if ((int) ($row['user_id'] ?? 0) === $userId) {
                $merged          = array_merge($row, $attributes, array('user_id' => $userId));
                $this->cards[$i] = $merged;

                return $merged;
            }
        }

        $merged = array_merge(
            array('card_id' => ++$this->cardAutoId, 'card_status' => 'active', 'card_visibility_scope' => 'public'),
            $attributes,
            array('user_id' => $userId),
        );
        $this->cards[] = $merged;

        return $merged;
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * 注入一条交流意向行（snake_case）。
     *
     * @param array<string, mixed> $row
     */
    public function seedIntention(array $row): void
    {
        $this->intentions[] = $row;
    }

    /**
     * 注入一条名片配置行（identity_tags 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedCard(array $row): void
    {
        if (!array_key_exists('card_id', $row)) {
            $row['card_id'] = ++$this->cardAutoId;
        }
        $this->cards[] = $row;
    }

    /** 当前某交流意向的行（断言写入结果）。 */
    public function intention(int $intentionId): ?array
    {
        return $this->findIntention($intentionId);
    }

    /** 当前某用户的名片配置行（断言写入结果）。 */
    public function card(int $userId): ?array
    {
        return $this->findCardByUserId($userId);
    }

    /** 名片配置总数（断言新增 / upsert 不重复建）。 */
    public function cardCount(): int
    {
        return count($this->cards);
    }

    /** 大小写不敏感子串匹配（镜像 MySQL utf8mb4 默认排序规则的 LIKE）。 */
    private static function contains(string $haystack, string $needle): bool
    {
        return mb_stripos($haystack, $needle) !== false;
    }
}
