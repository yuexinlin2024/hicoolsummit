<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 保利威直播 / 回放适配器契约
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果，前台据此隐藏或降级直播入口
 * （对齐 app/ 端「直播 / 回放统一 comingSoon 降级」），不阻塞活动主链路。
 */
interface LiveAdapter
{
    /**
     * 获取直播房间信息（播放地址、直播状态等）。
     *
     * @return AdapterResult data: {room_id, status, play_url, ...}
     */
    public function getRoom(string $roomId): AdapterResult;

    /**
     * 获取回放信息（回放地址、是否就绪等）。
     *
     * @return AdapterResult data: {room_id, replay_url, ready, ...}
     */
    public function getPlayback(string $roomId): AdapterResult;
}
