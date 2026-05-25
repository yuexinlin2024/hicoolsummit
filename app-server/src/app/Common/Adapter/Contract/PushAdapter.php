<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * App Push 推送适配器契约
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果（视作「已投递到 Mock 通道」），
 * 推送为旁路通知、失败不影响任何主链路，静默降级即可。
 */
interface PushAdapter
{
    /**
     * 向指定用户推送通知。
     *
     * @param array<string, mixed> $payload 标题 / 正文 / 跳转等
     * @return AdapterResult data: {user_id, message_id, ...}
     */
    public function push(int $userId, array $payload): AdapterResult;
}
