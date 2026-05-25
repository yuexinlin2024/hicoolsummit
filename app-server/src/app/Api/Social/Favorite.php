<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Social\FavoriteService;

use function PhalApi\DI;

/**
 * 收藏接口（写入 · 商务连接域 · US-049）
 *
 * service=App.Social_Favorite.toggle → \App\Api\Social\Favorite::toggle（前端 service：POST /social/favorite）
 *
 * 受限接口（loginRequired()=true）：收藏为本人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则（目标校验 / 幂等切换）下沉纯类 {@see FavoriteService}，本接口仅负责传输层（鉴权 / 取参）。
 * 返回前端契约 `{favorited: bool}`（写入后的收藏状态）。
 *
 * ⚠️ REST 路径（/social/favorite）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Favorite extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'toggle' => array(
                // 数组键=注入的成员名；name=请求参数名，避免与基类登录态 $this->userId 冲突。
                // targetUserId（userId 参数）为 US-049 既有目标键（前端 toggleFavorite(userId,...) 仍沿用）；
                // targetId + targetType 为 US-102 扩展（展商收藏：targetType=exhibitor、targetId=exhibitor_id）。
                'targetUserId' => array('name' => 'userId', 'type' => 'string', 'default' => '0'),
                'targetId'     => array('name' => 'targetId', 'type' => 'string', 'default' => '0'),
                'targetType'   => array('name' => 'targetType', 'type' => 'string', 'default' => 'user'),
                'favorited'    => array('name' => 'favorited', 'type' => 'boolean', 'default' => true),
            ),
        );
    }

    /**
     * 收藏 / 取消收藏（前端 toggleFavorite(userId, favorited)；US-102 起支持展商目标）。
     *
     * @return array{favorited: bool} 前端契约
     * @throws BizException 目标缺失 / 不存在（400 / 404）
     */
    public function toggle(): array
    {
        // targetId（US-102 通用目标键）优先，回退 userId（US-049 既有键，前端未改动时沿用）。
        $targetId = (int) $this->targetId > 0 ? (int) $this->targetId : (int) $this->targetUserId;

        return $this->service()->toggle(
            $this->currentUserId(),
            (string) $this->targetType,
            $targetId,
            (bool) $this->favorited,
        );
    }

    private function service(): FavoriteService
    {
        return new FavoriteService(
            DI()->favoriteRepository,
            DI()->userRepository,
            DI()->exhibitorRepository,
        );
    }
}
