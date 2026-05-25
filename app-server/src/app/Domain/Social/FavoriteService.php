<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Exhibitor\ExhibitorRepository;
use App\Domain\User\UserRepository;

/**
 * 收藏服务（收藏 / 取消收藏嘉宾、观众或展商 · 商务连接域 US-049 + US-102 扩展）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - 收藏 / 取消收藏【嘉宾或观众用户】（target_type=user，按 hc_user 校验目标存在，US-049）；
 *  - 收藏 / 取消收藏【展商主体】（target_type=exhibitor，按 hc_exhibitor 校验目标存在，US-102 扩展，
 *    补 US-058 展商详情底部收藏无后端的缺口）；
 *  - 幂等切换：重复收藏 / 取消不产生重复记录（仓储按唯一键 upsert），返回写入后的收藏状态供前端回显；
 *  - 收藏为本人操作 → userId<=0 防御性抛 401（接口层 loginRequired 已前置保证）。
 *
 * 收藏对象的「嘉宾 / 观众」细分不存类型列，由消费方（KPI / 展示）按目标用户角色派生（见 hc_favorite 注释）。
 * 返回前端契约 `{favorited: bool}`（见 app/services/social.ts toggleFavorite）。
 */
final class FavoriteService
{
    /** 收藏对象类型：嘉宾 / 观众用户。 */
    public const TARGET_TYPE_USER = 'user';

    /** 收藏对象类型：展商主体（US-102 扩展）。 */
    public const TARGET_TYPE_EXHIBITOR = 'exhibitor';

    /** 合法收藏对象类型白名单。 */
    private const TARGET_TYPES = array(self::TARGET_TYPE_USER, self::TARGET_TYPE_EXHIBITOR);

    public function __construct(
        private readonly FavoriteRepository $favorites,
        private readonly UserRepository $users,
        private readonly ExhibitorRepository $exhibitors,
    ) {
    }

    /**
     * 收藏 / 取消收藏目标（嘉宾 / 观众用户 或 展商主体）。
     *
     * @param int    $userId     收藏发起人（当前登录用户）id
     * @param string $targetType 收藏对象类型（user / exhibitor，缺省 user）
     * @param int    $targetId   被收藏对象 id（user→hc_user.user_id，exhibitor→hc_exhibitor.exhibitor_id）
     * @param bool   $favorited  true=收藏 / false=取消收藏
     * @return array{favorited: bool} 前端契约（写入后的收藏状态）
     * @throws BizException 未登录（401）、目标类型非法 / 目标缺失（400）、目标不存在（404）
     */
    public function toggle(int $userId, string $targetType, int $targetId, bool $favorited): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $type = trim($targetType) !== '' ? trim($targetType) : self::TARGET_TYPE_USER;
        if (!in_array($type, self::TARGET_TYPES, true)) {
            throw new BizException('未知的收藏对象类型', Code::BAD_REQUEST);
        }
        if ($targetId <= 0) {
            throw new BizException('请选择收藏对象', Code::BAD_REQUEST);
        }

        $this->assertTargetExists($type, $targetId);

        $state = $this->favorites->setFavorite($userId, $type, $targetId, $favorited);

        return array('favorited' => $state);
    }

    /**
     * 校验收藏目标存在（防收藏不存在的用户 / 展商）。
     *
     * @throws BizException 目标不存在（404）
     */
    private function assertTargetExists(string $targetType, int $targetId): void
    {
        $exists = $targetType === self::TARGET_TYPE_EXHIBITOR
            ? $this->exhibitors->exists($targetId)
            : $this->users->findById($targetId) !== null;

        if (!$exists) {
            throw new BizException('收藏对象不存在', Code::NOT_FOUND);
        }
    }
}
