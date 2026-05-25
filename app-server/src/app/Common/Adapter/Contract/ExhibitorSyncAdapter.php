<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 老展商系统同步适配器契约
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果（空增量），同步任务静默跳过，
 * 本地展商数据（hc_exhibitor.source_exhibitor_id 映射）保持不变，不阻塞展商主链路。
 */
interface ExhibitorSyncAdapter
{
    /**
     * 拉取老系统展商增量数据。
     *
     * @param string|null $cursor 增量游标 / 起始时间（null = 全量起点）
     * @return AdapterResult data: {items: array<int, array>, next_cursor: ?string}
     */
    public function pull(?string $cursor = null): AdapterResult;
}
