<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 商务连接 KPI 统计仓储契约（只读聚合 · US-102 AC#3）
 *
 * 为 admin 数据看板（US-099）提供商务连接核心指标的累计计数。聚合跨多张表（事件流水
 * hc_interaction_event / 收藏 hc_favorite / 交流意向 hc_intention / 名片交换 hc_card_exchange_request），
 * 各计数定义下沉本仓储（SQL），{@see BusinessConnectionKpiService} 只做组装：
 *  - 生产实现 {@see \App\Model\BusinessConnectionStatsModel}（NotORM/MySQL），经 DI 单例
 *    `businessConnectionStatsRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryBusinessConnectionStatsRepository）。
 *
 * 只读聚合不含写；与既有「DB 行为靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致。
 */
interface BusinessConnectionStatsRepository
{
    /** 名片曝光累计数（hc_interaction_event event_type=card_exposure）。 */
    public function countCardExposure(): int;

    /** 发邮件点击累计数（hc_interaction_event event_type=email_click）。 */
    public function countEmailClick(): int;

    /** 当前有效收藏数（hc_favorite status=1）。 */
    public function countActiveFavorites(): int;

    /** 交流意向提交累计数（hc_intention 全量）。 */
    public function countIntentions(): int;

    /**
     * 被转达交流意向数（hc_intention 处理状态进入「已转达」及以后）。
     *
     * 状态口径取 US-093/US-109 处理池（已转达/已完成），由 admin 处理写入后计入（见 Model 常量）。
     */
    public function countDeliveredIntentions(): int;

    /** 有效对接数（hc_card_exchange_request status=agreed，名片交换成功即联系方式互通）。 */
    public function countEffectiveConnections(): int;
}
