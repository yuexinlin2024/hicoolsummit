<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 微信订阅消息适配器契约
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果（视作「已投递到 Mock 通道」），
 * 订阅消息为旁路通知、失败不影响主链路，静默降级即可。
 */
interface WechatSubscribeAdapter
{
    /**
     * 下发一条订阅消息。
     *
     * @param array<string, mixed> $data 模板字段（key => {value: ...}）
     * @return AdapterResult data: {open_id, template_id, message_id, ...}
     */
    public function send(string $openid, string $templateId, array $data): AdapterResult;
}
