<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\BaseApi;
use App\Domain\Social\InteractionService;
use Throwable;

use function PhalApi\DI;

/**
 * 互动埋点接口（写入 · 商务连接域 · US-102）
 *
 * service=App.Social_Interaction.track → \App\Api\Social\Interaction::track（前端 service：POST /social/interaction）
 *
 * 公开接口（loginRequired 默认 false）：名片曝光 / 发邮件点击可由游客触发（浏览公开名片即计曝光），
 * 登录用户经 currentUserId() 归因、游客以 sessionId 去重。埋点为旁路链路 —— **不阻塞主链路**：
 * 任何异常（DB 写入失败 / 非法入参）仅记日志，统一返回 `{recorded: bool}`，绝不向前台抛错（AC#4）。
 * 去重 / 校验规则下沉纯类 {@see InteractionService}，本接口仅负责传输层（取参 / 归因 / 兜底）。
 *
 * ⚠️ REST 路径（/social/interaction）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Interaction extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'track' => array(
                'eventType'  => array('name' => 'eventType', 'type' => 'string', 'require' => true),
                'targetType' => array('name' => 'targetType', 'type' => 'string', 'default' => 'user'),
                'targetId'   => array('name' => 'targetId', 'type' => 'string', 'default' => '0'),
                'sessionId'  => array('name' => 'sessionId', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 记录互动事件（名片曝光 / 发邮件点击 / 收藏）。
     *
     * @return array{recorded: bool} recorded=true 已记录 / false 被去重或异常跳过
     */
    public function track(): array
    {
        try {
            return $this->service()->track(
                (string) $this->eventType,
                (string) $this->targetType,
                (int) $this->targetId,
                $this->currentUserId(),
                (string) $this->sessionId,
            );
        } catch (Throwable $e) {
            // 埋点不阻塞主链路：异常仅记日志，对前台始终返回安全结果。
            DI()->logger->error('interaction.track.error', array(
                'eventType'  => (string) $this->eventType,
                'targetType' => (string) $this->targetType,
                'targetId'   => (string) $this->targetId,
                'error'      => $e->getMessage(),
            ));

            return array('recorded' => false);
        }
    }

    private function service(): InteractionService
    {
        return new InteractionService(DI()->interactionEventRepository);
    }
}
