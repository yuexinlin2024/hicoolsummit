<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Domain\Social\BadgeCountService;
use App\Common\BaseApi;

use function PhalApi\DI;

/**
 * 统一角标计数聚合接口（商务连接域 · US-055 AC#4）
 *
 * service=App.Social_Badge.count → \App\Api\Social\Badge::count（前端 service：GET /social/badge-count）
 *
 * 受限接口（per-user 计数，未登录由 BaseApi::userCheck() 抛 401）：返回 `{noticeUnread, messagePending}`
 * 单一口径计数，供 app『我的』页双卡角标（US-071）与通知红点统一读取，避免各端角标不一致（原始 PRD §3.9.5）。
 * 聚合规则下沉纯类 {@see BadgeCountService}（未读通知数 + 联系记录待处理数），本接口仅负责传输层。
 *
 * ⚠️ REST 路径（/social/badge-count）→ service 映射由部署层（Nginx 重写）承载，不在本 story 收口范围。
 */
class Badge extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 统一角标计数。
     *
     * @return array{noticeUnread: int, messagePending: int}
     */
    public function count(): array
    {
        return $this->service()->counts($this->currentUserId());
    }

    private function service(): BadgeCountService
    {
        return new BadgeCountService(DI()->noticeRepository, DI()->messageRepository);
    }
}
