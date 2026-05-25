<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 收藏仓储契约（hc_favorite · 嘉宾 / 观众 / 展商收藏）
 *
 * 抽象「收藏 / 取消收藏」的幂等切换与状态读取，使业务规则（{@see FavoriteService}）与具体存储
 * 解耦、可测：
 *  - 生产实现 {@see \App\Model\FavoriteModel}（NotORM/MySQL），经 DI 单例 `favoriteRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryFavoriteRepository）。
 *
 * 收藏对象用 target_type + target_id 泛化（user=嘉宾/观众用户，US-049；exhibitor=展商，US-102 扩展）。
 * 取消收藏不物理删除而置 status=0（保留记录，便于 US-102 商务连接 KPI 统计）。
 */
interface FavoriteRepository
{
    /**
     * 幂等设置收藏状态（按 user_id + target_type + target_id 唯一键 upsert，切换 status）。
     *
     * @param int    $userId     收藏发起人用户 id
     * @param string $targetType 收藏对象类型（user / exhibitor）
     * @param int    $targetId   收藏对象 id
     * @param bool   $favorited  true=收藏（status=1）/ false=取消收藏（status=0）
     * @return bool 写入后的收藏状态（即入参 $favorited，供调用方回显）
     */
    public function setFavorite(int $userId, string $targetType, int $targetId, bool $favorited): bool;

    /**
     * 当前是否已收藏目标（status=1）。
     *
     * @param int    $userId     收藏发起人用户 id
     * @param string $targetType 收藏对象类型（user / exhibitor）
     * @param int    $targetId   收藏对象 id
     * @return bool 已收藏返回 true
     */
    public function isFavorited(int $userId, string $targetType, int $targetId): bool;
}
