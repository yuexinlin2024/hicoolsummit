<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\MessageRepository;

/**
 * 联系记录仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Social\MessageService} 与
 * {@see \App\Domain\Social\BadgeCountService} 的业务分支。行形态与生产实现 {@see \App\Model\MessageModel}
 * 对齐：snake_case 列名、JSON 列为 PHP 数组、is_read 为整数（1/0）、列表按 created_at 与 message_id 倒序，
 * 并复刻生产的 owner / category / status 过滤口径。
 */
final class InMemoryMessageRepository implements MessageRepository
{
    /** @var array<int, array<string, mixed>> 已存联系记录行：message_id -> 行 */
    private array $rows = array();

    private int $autoId = 800;

    public function listForOwner(int $ownerUserId, ?string $category, ?string $status): array
    {
        if ($ownerUserId <= 0) {
            return array();
        }

        $rows = array_values(array_filter($this->rows, static function (array $row) use ($ownerUserId, $category, $status): bool {
            if ((int) ($row['owner_user_id'] ?? 0) !== $ownerUserId) {
                return false;
            }
            if ($category !== null && trim($category) !== '' && (string) ($row['category'] ?? '') !== trim($category)) {
                return false;
            }
            if ($status !== null && trim($status) !== '' && (string) ($row['status'] ?? '') !== trim($status)) {
                return false;
            }

            return true;
        }));

        usort($rows, static function (array $a, array $b): int {
            $byTime = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            if ($byTime !== 0) {
                return $byTime;
            }

            return (int) ($b['message_id'] ?? 0) <=> (int) ($a['message_id'] ?? 0);
        });

        return $rows;
    }

    public function findForOwner(int $messageId, int $ownerUserId): ?array
    {
        if ($messageId <= 0 || $ownerUserId <= 0) {
            return null;
        }

        $row = $this->rows[$messageId] ?? null;
        if ($row === null || (int) ($row['owner_user_id'] ?? 0) !== $ownerUserId) {
            return null;
        }

        return $row;
    }

    public function markRead(int $messageId, int $ownerUserId): void
    {
        $row = $this->findForOwner($messageId, $ownerUserId);
        if ($row === null) {
            return;
        }

        $this->rows[$messageId]['is_read'] = 1;
    }

    public function countPending(int $ownerUserId): int
    {
        if ($ownerUserId <= 0) {
            return 0;
        }

        $count = 0;
        foreach ($this->rows as $row) {
            if ((int) ($row['owner_user_id'] ?? 0) === $ownerUserId && (string) ($row['status'] ?? '') === 'pending') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * 测试辅助：写入一条联系记录行（缺省补默认列），返回生成/指定的 message_id。
     *
     * @param array<string, mixed> $row 联系记录列覆盖（至少含 owner_user_id；可不传 message_id 自增）
     * @return int 写入行的 message_id
     */
    public function seed(array $row): int
    {
        $id = isset($row['message_id']) ? (int) $row['message_id'] : ++$this->autoId;

        $this->rows[$id] = array_merge(
            array(
                'message_id'          => $id,
                'owner_user_id'       => 0,
                'category'            => 'audience',
                'from_user_id'        => null,
                'from_name'           => '',
                'from_company'        => null,
                'from_title'          => null,
                'from_identity_tags'  => null,
                'contact_type'        => null,
                'summary'             => array('zh' => '', 'en' => ''),
                'full_content'        => null,
                'source'              => null,
                'status'              => 'pending',
                'is_read'             => 0,
                'contact'             => null,
                'exchange_request_id' => null,
                'exchange_status'     => null,
                'resolved_at'         => null,
                'handler'             => null,
                'created_at'          => '2026-05-06 10:00:00',
                'updated_at'          => '2026-05-06 10:00:00',
            ),
            $row,
            array('message_id' => $id),
        );

        return $id;
    }
}
