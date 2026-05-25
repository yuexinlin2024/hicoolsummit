<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\SocialAdminRepository;

use function PhalApi\DI;

/**
 * 社交域【后台运营】数据访问（NotORM / MySQL · US-109）
 *
 * {@see SocialAdminRepository} 的生产实现（与 C 端 {@see IntentionModel} / {@see AudienceCardModel}
 * 读 / 写同一批表、职责不同，各自独立 Model + DI 闭包，互不耦合，沿用 US-106 TicketAdminModel vs TicketModel 拆法）：
 *  - `DI()->notorm->intention`     ：交流意向处理池【全量 + 筛选】读、处理写（分配 / 状态 / 转达 / 关闭）；
 *  - `DI()->notorm->audience_card` ：联系能力配置读 + 按 user_id upsert 写。
 *
 * 在边界完成 JSON 列（名片 identity_tags）编解码，使业务 / 展示层始终拿 PHP 数组（同 AudienceCardModel 口径）。
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * DB 行为不写单元测试（靠 php -l + 运行时 smoke）。
 */
final class SocialAdminModel implements SocialAdminRepository
{
    /** 名片配置的 JSON 列（边界编解码）。 */
    private const CARD_JSON_COLUMNS = array('identity_tags');

    // ───────────────────────── 交流意向处理池 ─────────────────────────

    public function listIntentions(array $filters): array
    {
        $result = DI()->notorm->intention;

        $targetType = trim((string) ($filters['targetType'] ?? ''));
        if ($targetType !== '') {
            $result = $result->where('target_type', $targetType);
        }
        $targetId = (int) ($filters['targetId'] ?? 0);
        if ($targetId > 0) {
            $result = $result->where('target_id', $targetId);
        }
        $intentionType = trim((string) ($filters['intentionType'] ?? ''));
        if ($intentionType !== '') {
            $result = $result->where('intention_type', $intentionType);
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $result = $result->where('process_status', $status);
        }
        $assignee = (int) ($filters['assigneeUserId'] ?? 0);
        if ($assignee > 0) {
            $result = $result->where('assignee_user_id', $assignee);
        }
        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $result = $result->where('submitter_name LIKE ?', '%' . $name . '%');
        }
        $company = trim((string) ($filters['company'] ?? ''));
        if ($company !== '') {
            $result = $result->where('submitter_company LIKE ?', '%' . $company . '%');
        }
        $dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
        if ($dateFrom !== '') {
            $result = $result->where('created_at >= ?', $dateFrom);
        }
        $dateTo = trim((string) ($filters['dateTo'] ?? ''));
        if ($dateTo !== '') {
            $result = $result->where('created_at <= ?', $this->endOfDay($dateTo));
        }

        $result = $result->order('created_at DESC')->order('intention_id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    public function findIntention(int $intentionId): ?array
    {
        if ($intentionId <= 0) {
            return null;
        }

        $row = DI()->notorm->intention->where('intention_id', $intentionId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function updateIntention(int $intentionId, array $attributes): void
    {
        if ($intentionId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->intention->where('intention_id', $intentionId)->update($attributes);
    }

    // ───────────────────────── 联系能力统一配置 ─────────────────────────

    public function findCardByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->audience_card->where('user_id', $userId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::CARD_JSON_COLUMNS);
    }

    public function saveCardConfig(int $userId, array $attributes): array
    {
        if ($userId <= 0) {
            return array();
        }

        $payload = $this->encodeJsonColumns($attributes, self::CARD_JSON_COLUMNS);
        // user_id 由唯一键定位，不进入更新列。
        unset($payload['user_id']);

        $existing = DI()->notorm->audience_card->where('user_id', $userId)->fetch();
        if ($existing === false || $existing === null) {
            $payload['user_id'] = $userId;
            DI()->notorm->audience_card->insert($payload);
        } else {
            DI()->notorm->audience_card->where('user_id', $userId)->update($payload);
        }

        // 统一回查完整行（NotORM update 在值未变化时返回 0，仍需返回当前行）。
        $row = $this->findCardByUserId($userId);
        if ($row !== null) {
            return $row;
        }

        return array_merge(array('user_id' => $userId), $attributes);
    }

    // ───────────────────────── JSON 边界编解码 ─────────────────────────

    /**
     * 写入前：指定 JSON 列若为数组则编码为 JSON 字符串（中文不转义），其余原样。
     *
     * @param array<string, mixed> $attributes
     * @param array<int, string>   $columns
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
     * 读取后：指定 JSON 列解码为 PHP 数组，使上层始终拿数组形态（同 AudienceCardModel 口径）。
     *
     * @param array<string, mixed> $row
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row, array $columns): array
    {
        foreach ($columns as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded      = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }

    /**
     * 提交时间上界归一：仅日期（YYYY-MM-DD，10 字符）→ 补 ' 23:59:59' 含当日全时刻，否则原样。
     */
    private function endOfDay(string $dateTo): string
    {
        return strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;
    }
}
