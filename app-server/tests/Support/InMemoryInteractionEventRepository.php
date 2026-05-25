<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\InteractionEventRepository;
use Closure;

/**
 * 互动埋点事件仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Social\InteractionService} 的去重 / 写入分支。
 * 行形态与生产实现 {@see \App\Model\InteractionEventModel} 对齐（snake_case 列名 + created_at）；
 * created_at 以注入时钟戳记（与 InteractionService 共享同一时钟，使时间窗去重在测试中确定可控）。
 */
final class InMemoryInteractionEventRepository implements InteractionEventRepository
{
    /** @var array<int, array<string, mixed>> 已写入事件行。 */
    private array $events = array();

    /** @var Closure(): int 当前时间戳来源（默认 time()）。 */
    private Closure $clock;

    public function __construct(?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function insertEvent(array $event): void
    {
        $this->events[] = array(
            'actor_user_id' => (int) ($event['actor_user_id'] ?? 0),
            'session_id'    => (string) ($event['session_id'] ?? ''),
            'event_type'    => (string) ($event['event_type'] ?? ''),
            'target_type'   => (string) ($event['target_type'] ?? 'user'),
            'target_id'     => (int) ($event['target_id'] ?? 0),
            'created_at'    => date('Y-m-d H:i:s', ($this->clock)()),
        );
    }

    public function existsRecent(
        string $eventType,
        string $targetType,
        int $targetId,
        int $actorUserId,
        string $sessionId,
        string $sinceDateTime
    ): bool {
        foreach ($this->events as $event) {
            if ($event['event_type'] !== $eventType
                || $event['target_type'] !== $targetType
                || $event['target_id'] !== $targetId
                || $event['created_at'] < $sinceDateTime) {
                continue;
            }

            if ($actorUserId > 0) {
                if ($event['actor_user_id'] === $actorUserId) {
                    return true;
                }
            } elseif ($event['session_id'] === $sessionId) {
                return true;
            }
        }

        return false;
    }

    public function countByEventType(string $eventType): int
    {
        $count = 0;
        foreach ($this->events as $event) {
            if ($event['event_type'] === $eventType) {
                $count++;
            }
        }

        return $count;
    }

    /** 测试辅助：累计已写入事件数。 */
    public function count(): int
    {
        return count($this->events);
    }

    /**
     * 测试辅助：返回全部事件行。
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->events;
    }
}
