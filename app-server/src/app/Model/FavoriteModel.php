<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\FavoriteRepository;

use function PhalApi\DI;

/**
 * 收藏数据访问（NotORM / MySQL · hc_favorite 表）
 *
 * {@see FavoriteRepository} 的生产实现，沿用 {@see AudienceCardModel::setPublishStatus} 的 upsert 范式
 * （NotORM 无 ON DUPLICATE → 先按唯一键 fetch 判存在，存在则 update、不存在则 insert），
 * 靠表的 `uniq_user_target` 唯一约束兜底防重；取消收藏置 status=0（不物理删除，保留记录供 KPI）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class FavoriteModel implements FavoriteRepository
{
    public function setFavorite(int $userId, string $targetType, int $targetId, bool $favorited): bool
    {
        $flag = $favorited ? 1 : 0;

        $existing = DI()->notorm->favorite
            ->where('user_id', $userId)
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->fetch();

        if ($existing === false || $existing === null) {
            DI()->notorm->favorite->insert(array(
                'user_id'     => $userId,
                'target_type' => $targetType,
                'target_id'   => $targetId,
                'status'      => $flag,
            ));
        } else {
            DI()->notorm->favorite
                ->where('user_id', $userId)
                ->where('target_type', $targetType)
                ->where('target_id', $targetId)
                ->update(array('status' => $flag));
        }

        return $favorited;
    }

    public function isFavorited(int $userId, string $targetType, int $targetId): bool
    {
        $row = DI()->notorm->favorite
            ->where('user_id', $userId)
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->where('status', 1)
            ->fetch();

        return !($row === false || $row === null);
    }
}
