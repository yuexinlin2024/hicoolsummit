<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\MessageRepository;

use function PhalApi\DI;

/**
 * 联系记录数据访问（NotORM / MySQL · hc_message 表）
 *
 * {@see MessageRepository} 的生产实现，沿用 {@see AudienceCardModel} / {@see ActivityModel} 既有范式：
 *  - 经 `DI()->notorm->message` 访问 hc_message（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界把 JSON 列（from_company/from_title/from_identity_tags/summary/full_content/source/contact/handler）
 *    解码为 PHP 数组，使上层始终拿到数组；
 *  - 全部用显式 where（不依赖全局 key=id 配置，同 UserModel）；
 *  - 列表 / 详情 / 标记已读均限定 owner_user_id，避免越权读改他人记录。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class MessageModel implements MessageRepository
{
    /** 需要在 JSON 列与 PHP 数组之间编解码的列。 */
    private const JSON_COLUMNS = array(
        'from_company', 'from_title', 'from_identity_tags',
        'summary', 'full_content', 'source', 'contact', 'handler',
    );

    public function listForOwner(int $ownerUserId, ?string $category, ?string $status): array
    {
        if ($ownerUserId <= 0) {
            return array();
        }

        $query = DI()->notorm->message->where('owner_user_id', $ownerUserId);

        if ($category !== null && trim($category) !== '') {
            $query = $query->where('category', trim($category));
        }
        if ($status !== null && trim($status) !== '') {
            $query = $query->where('status', trim($status));
        }

        $query = $query->order('created_at DESC')->order('message_id DESC');

        $rows = array();
        foreach ($query as $row) {
            $rows[] = $this->decodeRow(iterator_to_array($row));
        }

        return $rows;
    }

    public function findForOwner(int $messageId, int $ownerUserId): ?array
    {
        if ($messageId <= 0 || $ownerUserId <= 0) {
            return null;
        }

        $row = DI()->notorm->message
            ->where('message_id', $messageId)
            ->where('owner_user_id', $ownerUserId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeRow(iterator_to_array($row));
    }

    public function markRead(int $messageId, int $ownerUserId): void
    {
        if ($messageId <= 0 || $ownerUserId <= 0) {
            return;
        }

        DI()->notorm->message
            ->where('message_id', $messageId)
            ->where('owner_user_id', $ownerUserId)
            ->where('is_read', 0)
            ->update(array('is_read' => 1));
    }

    public function countPending(int $ownerUserId): int
    {
        if ($ownerUserId <= 0) {
            return 0;
        }

        $result = DI()->notorm->message
            ->select('message_id')
            ->where('owner_user_id', $ownerUserId)
            ->where('status', 'pending');

        $count = 0;
        foreach ($result as $ignored) {
            $count++;
        }

        return $count;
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
