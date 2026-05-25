<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\InteractionEventRepository;

use function PhalApi\DI;

/**
 * 互动埋点事件数据访问（NotORM / MySQL · hc_interaction_event 表）
 *
 * {@see InteractionEventRepository} 的生产实现，沿用 {@see IntentionModel} / {@see MessageModel} 既有范式：
 *  - 经 `DI()->notorm->interaction_event` 访问 hc_interaction_event（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 全部用显式 where（不依赖全局 key=id 配置，同 UserModel）；
 *  - 计数 / 查重以遍历计数实现（同 MessageModel::countPending），不依赖驱动的 count() 差异。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class InteractionEventModel implements InteractionEventRepository
{
    public function insertEvent(array $event): void
    {
        DI()->notorm->interaction_event->insert(array(
            'actor_user_id' => (int) ($event['actor_user_id'] ?? 0),
            'session_id'    => (string) ($event['session_id'] ?? ''),
            'event_type'    => (string) ($event['event_type'] ?? ''),
            'target_type'   => (string) ($event['target_type'] ?? 'user'),
            'target_id'     => (int) ($event['target_id'] ?? 0),
        ));
    }

    public function existsRecent(
        string $eventType,
        string $targetType,
        int $targetId,
        int $actorUserId,
        string $sessionId,
        string $sinceDateTime
    ): bool {
        $query = DI()->notorm->interaction_event
            ->select('event_id')
            ->where('event_type', $eventType)
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->where('created_at >= ?', $sinceDateTime);

        // 登录用户按 actor_user_id 去重，游客按 session_id 去重（与 InteractionService 去重锚点一致）。
        if ($actorUserId > 0) {
            $query = $query->where('actor_user_id', $actorUserId);
        } else {
            $query = $query->where('session_id', $sessionId);
        }

        foreach ($query as $ignored) {
            return true;
        }

        return false;
    }

    public function countByEventType(string $eventType): int
    {
        $result = DI()->notorm->interaction_event
            ->select('event_id')
            ->where('event_type', $eventType);

        $count = 0;
        foreach ($result as $ignored) {
            $count++;
        }

        return $count;
    }
}
