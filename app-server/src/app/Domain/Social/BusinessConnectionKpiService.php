<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 商务连接 KPI 聚合服务（US-102 AC#3 · 供 US-099 数据看板读取）
 *
 * 组装商务连接核心指标（对应原始 PRD §US-ADM-009、§十 M5）为单一只读响应：
 *  - cardExposure      名片曝光（hc_interaction_event card_exposure）
 *  - favorite          收藏（hc_favorite 当前有效收藏 status=1）
 *  - emailClick        发邮件点击（hc_interaction_event email_click）
 *  - intentionSubmitted 交流意向提交（hc_intention 全量）
 *  - delivered         被转达（hc_intention 已转达/已完成，取 US-093 处理状态）
 *  - effectiveConnection 有效对接（hc_card_exchange_request 名片交换成功 agreed）
 *
 * 各指标的计数定义下沉 {@see BusinessConnectionStatsRepository}（SQL），本服务只做组装、纯类可测，
 * 沿用 {@see BadgeCountService} 的「跨表聚合、计数下沉仓储、服务只组装」口径。
 */
final class BusinessConnectionKpiService
{
    public function __construct(
        private readonly BusinessConnectionStatsRepository $stats,
    ) {
    }

    /**
     * 商务连接 KPI 汇总。
     *
     * @return array{
     *     cardExposure: int,
     *     favorite: int,
     *     emailClick: int,
     *     intentionSubmitted: int,
     *     delivered: int,
     *     effectiveConnection: int
     * }
     */
    public function summary(): array
    {
        return array(
            'cardExposure'        => $this->stats->countCardExposure(),
            'favorite'            => $this->stats->countActiveFavorites(),
            'emailClick'          => $this->stats->countEmailClick(),
            'intentionSubmitted'  => $this->stats->countIntentions(),
            'delivered'           => $this->stats->countDeliveredIntentions(),
            'effectiveConnection' => $this->stats->countEffectiveConnections(),
        );
    }
}
