<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Notice\NoticeRepository;

/**
 * 通知仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Notice\NoticeService} 与
 * {@see \App\Domain\Social\BadgeCountService} 的业务分支。行形态与生产实现 {@see \App\Model\NoticeModel}
 * 对齐：snake_case 列名、JSON 列为 PHP 数组、is_read 为整数（1/0）、列表按 created_at 与 notice_id 倒序。
 */
final class InMemoryNoticeRepository implements NoticeRepository
{
    /** @var array<int, array<string, mixed>> 已存通知行：notice_id -> 行 */
    private array $rows = array();

    private int $autoId = 900;

    public function listForUser(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $rows = array_values(array_filter(
            $this->rows,
            static fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $userId,
        ));

        // 按 created_at 倒序，相等再按 notice_id 倒序（与生产 order by created_at DESC, notice_id DESC 同语义）。
        usort($rows, static function (array $a, array $b): int {
            $byTime = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            if ($byTime !== 0) {
                return $byTime;
            }

            return (int) ($b['notice_id'] ?? 0) <=> (int) ($a['notice_id'] ?? 0);
        });

        return $rows;
    }

    public function findForUser(int $noticeId, int $userId): ?array
    {
        if ($noticeId <= 0 || $userId <= 0) {
            return null;
        }

        $row = $this->rows[$noticeId] ?? null;
        if ($row === null || (int) ($row['user_id'] ?? 0) !== $userId) {
            return null;
        }

        return $row;
    }

    public function markRead(int $noticeId, int $userId): void
    {
        $row = $this->findForUser($noticeId, $userId);
        if ($row === null) {
            return;
        }

        $this->rows[$noticeId]['is_read'] = 1;
    }

    public function countUnread(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $count = 0;
        foreach ($this->rows as $row) {
            if ((int) ($row['user_id'] ?? 0) === $userId && (int) ($row['is_read'] ?? 0) === 0) {
                $count++;
            }
        }

        return $count;
    }

    public function create(array $attributes): int
    {
        // 生产 NoticeModel::create 走 hc_notice 自增主键；内存替身复用 seed 的缺省补全 + 自增逻辑，
        // 写入后即可被 listForUser/findForUser/countUnread 消费（与 US-055 读路径同行形态）。
        return $this->seed($attributes);
    }

    /**
     * 测试辅助：写入一条通知行（缺省补默认列），返回生成/指定的 notice_id。
     *
     * @param array<string, mixed> $row 通知列覆盖（至少含 user_id；可不传 notice_id 自增）
     * @return int 写入行的 notice_id
     */
    public function seed(array $row): int
    {
        $id = isset($row['notice_id']) ? (int) $row['notice_id'] : ++$this->autoId;

        $this->rows[$id] = array_merge(
            array(
                'notice_id'    => $id,
                'user_id'      => 0,
                'type'         => 'system',
                'title'        => array('zh' => '', 'en' => ''),
                'content'      => array('zh' => '', 'en' => ''),
                'is_read'      => 0,
                'link'         => null,
                'action_label' => null,
                'tone'         => null,
                'icon'         => null,
                'sender'       => null,
                'related'      => null,
                'tip'          => null,
                'created_at'   => '2026-05-23 09:00:00',
                'updated_at'   => '2026-05-23 09:00:00',
            ),
            $row,
            array('notice_id' => $id),
        );

        return $id;
    }
}
