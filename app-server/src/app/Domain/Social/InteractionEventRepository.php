<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 互动埋点事件仓储契约（hc_interaction_event · 商务连接 KPI 事件流水）
 *
 * 抽象「名片曝光 / 发邮件点击 / 收藏」等互动事件的写入与去重判断，使业务规则
 * （{@see InteractionService} 的事件类型校验、曝光去重）与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\InteractionEventModel}（NotORM/MySQL），经 DI 单例
 *    `interactionEventRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryInteractionEventRepository）。
 *
 * 行数据约定（与 hc_interaction_event 列对齐，沿用 {@see \App\Domain\Social\IntentionRepository}
 * 单一形态口径）：以数据库列名（snake_case）为键 —— actor_user_id / session_id / event_type /
 * target_type / target_id。
 */
interface InteractionEventRepository
{
    /**
     * 落一条互动埋点事件（不做去重，去重策略由 {@see InteractionService} 前置判断）。
     *
     * @param array<string, mixed> $event 以 hc_interaction_event 列名为键的待写入字段
     */
    public function insertEvent(array $event): void;

    /**
     * 时间窗内是否已存在同类事件（曝光防刷量去重）。
     *
     * 去重锚点：登录用户（actorUserId>0）按 actor_user_id、游客按 session_id，
     * 限定 event_type + target_type + target_id + created_at >= sinceDateTime。
     *
     * @param string $eventType      事件类型
     * @param string $targetType     目标对象类型
     * @param int    $targetId       目标对象 id
     * @param int    $actorUserId    触发用户 id（>0 按用户去重）
     * @param string $sessionId      会话标识（游客去重）
     * @param string $sinceDateTime  时间窗起点（'Y-m-d H:i:s'）
     * @return bool 已存在返回 true（应跳过本次写入）
     */
    public function existsRecent(
        string $eventType,
        string $targetType,
        int $targetId,
        int $actorUserId,
        string $sessionId,
        string $sinceDateTime
    ): bool;

    /**
     * 按事件类型统计累计事件数（商务连接 KPI：名片曝光 / 发邮件点击）。
     *
     * @param string $eventType 事件类型
     * @return int 累计事件数
     */
    public function countByEventType(string $eventType): int;
}
