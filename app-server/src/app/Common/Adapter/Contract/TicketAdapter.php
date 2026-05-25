<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 票务适配器契约（购票下单 / 票状态同步）
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果，购票走「敬请期待」降级提示
 * （对齐 app/ 端购票第三方降级），不阻塞已持票查看等本地主链路。
 */
interface TicketAdapter
{
    /**
     * 创建购票订单（跳转支付 / 下单凭据）。
     *
     * @param array<string, mixed> $payload 票种 / 数量 / 购买人等
     * @return AdapterResult data: {order_no, pay_url, ...}
     */
    public function createOrder(array $payload): AdapterResult;

    /**
     * 同步单张门票的状态（有效 / 已用 / 退票等）。
     *
     * @return AdapterResult data: {ticket_no, status, ...}
     */
    public function syncTicket(string $ticketNo): AdapterResult;
}
