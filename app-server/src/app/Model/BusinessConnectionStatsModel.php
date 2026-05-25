<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\BusinessConnectionStatsRepository;
use App\Domain\Social\InteractionService;

use function PhalApi\DI;

/**
 * 商务连接 KPI 统计数据访问（NotORM / MySQL · 跨域只读聚合）
 *
 * {@see BusinessConnectionStatsRepository} 的生产实现，沿用 {@see MessageModel::countPending} 的遍历计数范式
 * （不依赖驱动 count() 差异）。聚合来源：
 *  - hc_interaction_event：名片曝光 / 发邮件点击（按 event_type 计数）；
 *  - hc_favorite：当前有效收藏（status=1）；
 *  - hc_intention：交流意向提交（全量）/ 被转达（process_status 命中已转达集合）；
 *  - hc_card_exchange_request：有效对接（status=agreed）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class BusinessConnectionStatsModel implements BusinessConnectionStatsRepository
{
    /**
     * 「被转达」处理状态集合（取 US-093/US-109 交流意向处理池口径：已转达 delivered / 已完成 completed）。
     *
     * ⚠️ 当前 hc_intention.process_status 由 US-049 写入缺省 pending；处理写（分配/转达/关闭）归 admin
     * US-109，待其落地按本集合写入后本指标方有非零值（US-102 仅只读消费，前向兼容）。
     */
    private const DELIVERED_STATUSES = array('delivered', 'completed');

    public function countCardExposure(): int
    {
        return $this->countEvent(InteractionService::EVENT_CARD_EXPOSURE);
    }

    public function countEmailClick(): int
    {
        return $this->countEvent(InteractionService::EVENT_EMAIL_CLICK);
    }

    public function countActiveFavorites(): int
    {
        return $this->countRows(
            DI()->notorm->favorite->select('favorite_id')->where('status', 1)
        );
    }

    public function countIntentions(): int
    {
        return $this->countRows(
            DI()->notorm->intention->select('intention_id')
        );
    }

    public function countDeliveredIntentions(): int
    {
        return $this->countRows(
            DI()->notorm->intention->select('intention_id')->where('process_status', self::DELIVERED_STATUSES)
        );
    }

    public function countEffectiveConnections(): int
    {
        return $this->countRows(
            DI()->notorm->card_exchange_request->select('request_id')->where('status', 'agreed')
        );
    }

    private function countEvent(string $eventType): int
    {
        return $this->countRows(
            DI()->notorm->interaction_event->select('event_id')->where('event_type', $eventType)
        );
    }

    /**
     * 遍历计数（同 MessageModel::countPending；不依赖驱动 count() 差异）。
     *
     * @param mixed $result NotORM 查询结果集（可遍历）
     */
    private function countRows($result): int
    {
        $count = 0;
        foreach ($result as $ignored) {
            $count++;
        }

        return $count;
    }
}
