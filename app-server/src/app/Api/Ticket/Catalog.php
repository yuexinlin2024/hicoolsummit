<?php

declare(strict_types=1);

namespace App\Api\Ticket;

use App\Common\Adapter\PhalApiAdapterLogger;
use App\Common\BaseApi;
use App\Domain\Ticket\TicketCatalogService;

use function PhalApi\DI;

/**
 * 票种配置 / 票面视觉接口（读取 · 票务域 · US-038）
 *
 * service=App.Ticket_Catalog.purchaseInfo → \App\Api\Ticket\Catalog::purchaseInfo（前端 service：GET /ticket/purchase-info）
 * service=App.Ticket_Catalog.types        → \App\Api\Ticket\Catalog::types       （票种配置列表 GET /ticket/types）
 *
 * 公开接口（游客可浏览购票引导）：业务规则下沉纯类 {@see TicketCatalogService}，本接口仅负责传输层。
 * 返回前端 `TicketPurchaseInfo` / `TicketType[]` 契约（camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * 第三方票种编码未映射兜底（AC#2）由 {@see TicketCatalogService::themeForSupplierCode} 提供，
 * 供票务同步链路（US-013 适配层）调用，返回默认票面标识并记录异常映射；非前台端点。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有 auth/user/cms/activity 接口同口径。
 */
class Catalog extends BaseApi
{
    /**
     * 购票引导信息（前端 TicketPurchaseInfo：基础活动信息 / 票种权益价格 / 须知 / 交通）。
     *
     * @return array<string, mixed>
     */
    public function purchaseInfo(): array
    {
        return $this->service()->purchaseInfo();
    }

    /**
     * 已启用票种配置列表（前端 TicketType[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function types(): array
    {
        return $this->service()->ticketTypes();
    }

    private function service(): TicketCatalogService
    {
        return new TicketCatalogService(
            DI()->ticketRepository,
            new PhalApiAdapterLogger(DI()->logger),
        );
    }
}
