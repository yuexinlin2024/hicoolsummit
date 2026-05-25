<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Notice\NoticeRepository;

use function PhalApi\DI;

/**
 * 通知数据访问（NotORM / MySQL · hc_notice 表）
 *
 * {@see NoticeRepository} 的生产实现，沿用 {@see AudienceCardModel} / {@see ActivityModel} 既有范式：
 *  - 经 `DI()->notorm->notice` 访问 hc_notice（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界把 JSON 列（title/content/action_label/sender/related/tip）解码为 PHP 数组，使上层始终拿到数组；
 *  - 全部用显式 where（不依赖全局 key=id 配置，规避 PK 与本表不一致的坑，同 UserModel）；
 *  - 列表 / 详情 / 标记已读均限定 user_id，避免越权读改他人通知。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class NoticeModel implements NoticeRepository
{
    /** 需要在 JSON 列与 PHP 数组之间编解码的列。 */
    private const JSON_COLUMNS = array('title', 'content', 'action_label', 'sender', 'related', 'tip');

    public function listForUser(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $result = DI()->notorm->notice
            ->where('user_id', $userId)
            ->order('created_at DESC')
            ->order('notice_id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeRow(iterator_to_array($row));
        }

        return $rows;
    }

    public function findForUser(int $noticeId, int $userId): ?array
    {
        if ($noticeId <= 0 || $userId <= 0) {
            return null;
        }

        $row = DI()->notorm->notice
            ->where('notice_id', $noticeId)
            ->where('user_id', $userId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeRow(iterator_to_array($row));
    }

    public function markRead(int $noticeId, int $userId): void
    {
        if ($noticeId <= 0 || $userId <= 0) {
            return;
        }

        // 仅未读 → 已读（条件更新，幂等）；限定 user_id 防越权。
        DI()->notorm->notice
            ->where('notice_id', $noticeId)
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->update(array('is_read' => 1));
    }

    public function countUnread(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        // 迭代计数（与 ActivityModel::signupCounts 同口径，不依赖 NotORM count() 实现差异）。
        $result = DI()->notorm->notice
            ->select('notice_id')
            ->where('user_id', $userId)
            ->where('is_read', 0);

        $count = 0;
        foreach ($result as $ignored) {
            $count++;
        }

        return $count;
    }

    public function create(array $attributes): int
    {
        // 同一 Result 实例上 insert + insert_id：insert_id() 取本连接 lastInsertId（即自增 notice_id），
        // 规避全局 key=id 与本表主键 notice_id 不一致导致的返回值读取坑（同 UserModel 不依赖驱动返回值差异）。
        $table = DI()->notorm->notice;

        $inserted = $table->insert($this->encodeRow($attributes));
        if ($inserted === false) {
            return 0;
        }

        return (int) $table->insert_id();
    }

    /**
     * 写入前：把数组型 JSON 列编码为 JSON 字符串（同 UserModel::encodeRow 口径）。
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function encodeRow(array $attributes): array
    {
        foreach (self::JSON_COLUMNS as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /**
     * 读取后：把 JSON 列解码为 PHP 数组，使上层始终拿到数组形态（同 UserModel/AudienceCardModel 口径）。
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeRow(array $row): array
    {
        foreach (self::JSON_COLUMNS as $column) {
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
