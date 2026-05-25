<?php

declare(strict_types=1);

namespace App\Api\Ticket;

use App\Common\BaseApi;
use App\Domain\Ticket\MyTicketService;

use function PhalApi\DI;

/**
 * 我的门票 / 购票状态校验接口（读取 · 票务域 · US-039）
 *
 * service=App.Ticket_MyTicket.mine           → \App\Api\Ticket\MyTicket::mine          （前端 service：GET /ticket/my）
 * service=App.Ticket_MyTicket.purchaseStatus → \App\Api\Ticket\MyTicket::purchaseStatus（前端 service：GET /ticket/purchase-status）
 *
 * 受限接口（loginRequired()=true）：门票/购票状态为本人数据，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则下沉纯类 {@see MyTicketService}，本接口仅负责传输层（鉴权 / 取当前用户）。
 * 返回前端 `TicketInstance[]` / `PurchaseStatus` 契约（camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * ⚠️ REST 路径（/ticket/my、/ticket/purchase-status）→ service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class MyTicket extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 我的门票（按持票关系，多票，按实例逐张；前端 TicketInstance[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function mine(): array
    {
        return $this->service()->myTickets($this->currentUserId());
    }

    /**
     * 购票状态校验（报名前置；前端 PurchaseStatus）。
     *
     * @return array{purchased: bool}
     */
    public function purchaseStatus(): array
    {
        return $this->service()->purchaseStatus($this->currentUserId());
    }

    private function service(): MyTicketService
    {
        return new MyTicketService(DI()->ticketRepository);
    }
}
