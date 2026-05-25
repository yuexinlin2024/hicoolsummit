<?php

declare(strict_types=1);

namespace App\Domain\Stats;

/**
 * 活动统计查询条件（不可变 VO · US-113 AC#1）
 *
 * 承载 admin 数据看板「活动统计」的筛选维度（活动 / 分舞台 / 时间）与分页参数（AC「查询有分页」），
 * 在系统边界把后台运营传入的原始入参归一为受控值：
 *  - activityId / stageId：非正值视作「不限」（null）；
 *  - dateFrom / dateTo：仅接受 YYYY-MM-DD，非法 / 空白视作「不限」（null），避免脏值进 SQL；
 *  - page：下限 1；pageSize：缺省 {@see DEFAULT_PAGE_SIZE}，上限 {@see MAX_PAGE_SIZE}（防一次性拉全量）。
 *
 * 纯值对象、无 DI / 无 DB，便于单测归一逻辑（同 {@see \App\Common\Auth\Identity} 等不可变 VO 口径）。
 * 怎么按这些条件查库由 {@see OperationStatsRepository} 实现负责，本 VO 只描述「查什么」。
 */
final class ActivityStatsQuery
{
    /** 默认每页条数（pageSize<=0 时取此值）。 */
    public const DEFAULT_PAGE_SIZE = 20;

    /** 每页条数上限（防一次性拉全量，超过则封顶）。 */
    public const MAX_PAGE_SIZE = 100;

    private function __construct(
        public readonly ?int $activityId,
        public readonly ?int $stageId,
        public readonly ?string $dateFrom,
        public readonly ?string $dateTo,
        public readonly int $page,
        public readonly int $pageSize,
    ) {
    }

    /**
     * 从接口原始入参构造（系统边界归一）。
     *
     * @param int    $activityId 活动 id 筛选（<=0=不限）
     * @param int    $stageId    分舞台 id 筛选（<=0=不限）
     * @param string $dateFrom   起始日期 YYYY-MM-DD（空/非法=不限）
     * @param string $dateTo     截止日期 YYYY-MM-DD（空/非法=不限）
     * @param int    $page       页码（<1 归一为 1）
     * @param int    $pageSize   每页条数（<=0 取默认，超上限封顶）
     */
    public static function fromInputs(
        int $activityId,
        int $stageId,
        string $dateFrom,
        string $dateTo,
        int $page,
        int $pageSize,
    ): self {
        return new self(
            $activityId > 0 ? $activityId : null,
            $stageId > 0 ? $stageId : null,
            self::normalizeDate($dateFrom),
            self::normalizeDate($dateTo),
            $page > 0 ? $page : 1,
            self::clampPageSize($pageSize),
        );
    }

    /** 分页偏移量（(page-1)*pageSize），供仓储 LIMIT/OFFSET。 */
    public function offset(): int
    {
        return ($this->page - 1) * $this->pageSize;
    }

    /** 是否设置了任一筛选条件（无筛选=全量统计）。 */
    public function hasFilters(): bool
    {
        return $this->activityId !== null
            || $this->stageId !== null
            || $this->dateFrom !== null
            || $this->dateTo !== null;
    }

    private static function clampPageSize(int $size): int
    {
        if ($size <= 0) {
            return self::DEFAULT_PAGE_SIZE;
        }

        return min($size, self::MAX_PAGE_SIZE);
    }

    /** 仅接受 YYYY-MM-DD，其余（空白/非法）归一为 null（不限）。 */
    private static function normalizeDate(string $date): ?string
    {
        $date = trim($date);
        if ($date === '') {
            return null;
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
    }
}
