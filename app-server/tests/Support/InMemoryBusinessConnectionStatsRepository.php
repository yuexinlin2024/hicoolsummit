<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\BusinessConnectionStatsRepository;

/**
 * 商务连接 KPI 统计仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用：以构造入参充当各指标的预置计数，覆盖 {@see \App\Domain\Social\BusinessConnectionKpiService}
 * 的组装逻辑（计数 SQL 本身靠真实库 smoke，沿用「DB 行为不写单测」既有口径，同 BadgeCountService 测法）。
 */
final class InMemoryBusinessConnectionStatsRepository implements BusinessConnectionStatsRepository
{
    public function __construct(
        private int $cardExposure = 0,
        private int $emailClick = 0,
        private int $activeFavorites = 0,
        private int $intentions = 0,
        private int $deliveredIntentions = 0,
        private int $effectiveConnections = 0,
    ) {
    }

    public function countCardExposure(): int
    {
        return $this->cardExposure;
    }

    public function countEmailClick(): int
    {
        return $this->emailClick;
    }

    public function countActiveFavorites(): int
    {
        return $this->activeFavorites;
    }

    public function countIntentions(): int
    {
        return $this->intentions;
    }

    public function countDeliveredIntentions(): int
    {
        return $this->deliveredIntentions;
    }

    public function countEffectiveConnections(): int
    {
        return $this->effectiveConnections;
    }
}
