<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\BaseApi;
use App\Domain\Social\CardService;

use function PhalApi\DI;

/**
 * 名片读取接口（商务连接域 · US-048）
 *
 * service=App.Social_Card.index → \App\Api\Social\Card::index（前端 service：GET /social/card?userId=）
 *
 * 公开接口（已公开名片允许游客查看；仅报名可见名片的登录闸在 {@see CardService} 内按当前用户判定）：
 * 业务规则（四态可见性 / 已填姓名过滤 / 嘉宾交换态 / 同意后完整联系方式）下沉纯类 service，
 * 本接口仅负责传输层（取目标 userId + 注入当前查看者 id）。返回前端 `AudienceCard` 契约（camelCase）。
 *
 * ⚠️ 请求参数名为 `userId`（名片归属用户），经 getRules 映射注入到成员 `targetUserId`，
 *    避免与基类的当前登录用户 `$this->userId` 同名冲突（当前查看者用 currentUserId() 取）。
 *
 * ⚠️ REST 路径（/social/card）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径，不在本 story 收口范围。
 */
class Card extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'index' => array(
                // 数组键=注入的成员名（targetUserId）；name=请求参数名（userId）。
                'targetUserId' => array('name' => 'userId', 'type' => 'string', 'require' => true, 'min' => 1),
            ),
        );
    }

    /**
     * 名片详情（contact-card / audience-card 共用）。
     *
     * @return array<string, mixed> 前端 AudienceCard
     */
    public function index(): array
    {
        $targetUserId = (int) $this->targetUserId;

        return $this->service()->card($targetUserId, $this->currentUserId());
    }

    private function service(): CardService
    {
        return new CardService(
            DI()->userRepository,
            DI()->audienceCardRepository,
            DI()->activityRepository,
        );
    }
}
