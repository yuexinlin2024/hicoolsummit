<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

use App\Common\Adapter\AdapterLoggerInterface;

/**
 * 票种配置 / 票面视觉读取服务（US-038）
 *
 * 业务规则下沉的纯类（与存储、日志实现解耦，便于以内存替身 + InMemoryAdapterLogger 单测）：
 *  - ticketTypes() ：已启用票种配置列表（前端 TicketType[]，名称/说明/权益 {zh,en} + 票面主题色 + 默认角色）。
 *  - purchaseInfo()：购票页引导信息（前端 TicketPurchaseInfo = 基础活动信息/须知/交通 + 票种列表）。
 *  - themeForSupplierCode()：第三方票种编码 → 票面主题；【未映射】返回默认票面标识并记录异常映射（AC#2）。
 *
 * 多语言【不降维】保留 {zh,en}（前端 TicketType/TicketPurchaseInfo 字段为 LangText，由 pickText 客户端取值）。
 */
final class TicketCatalogService
{
    public function __construct(
        private readonly TicketRepository $repository,
        private readonly AdapterLoggerInterface $logger,
    ) {
    }

    /**
     * 已启用票种配置列表（前端 TicketType[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function ticketTypes(): array
    {
        $types = array();
        foreach ($this->repository->listEnabledTicketTypes() as $row) {
            $types[] = TicketTypePresenter::toApi($row);
        }

        return $types;
    }

    /**
     * 购票页引导信息（前端 TicketPurchaseInfo）：基础活动信息/须知/交通 + 启用票种列表。
     *
     * @return array<string, mixed>
     */
    public function purchaseInfo(): array
    {
        return DefaultTicketPurchaseInfo::withTicketTypes($this->ticketTypes());
    }

    /**
     * 第三方票种编码 → 票面主题映射（AC#2）。
     *
     * 命中：返回该票种的票面标识（themeKey=票种 id）与主题色（未配主题则回退默认主题色）。
     * 未映射（编码为空 / 查无票种）：返回【默认票面标识】（themeKey='default'）+ 默认主题色，
     * 并以 error 级记录【异常映射】（供运维排查供应商编码遗漏配置），不抛异常（不阻塞主链路）。
     *
     * @param string $supplierCode 第三方/供应商票种编码
     * @return array{themeKey: string, mapped: bool, ticketTypeId: string, themeColors: array<string, mixed>}
     */
    public function themeForSupplierCode(string $supplierCode): array
    {
        $code = trim($supplierCode);
        $row  = $code !== '' ? $this->repository->findTicketTypeBySupplierCode($code) : null;

        if ($row === null) {
            // 未映射：记录异常映射 + 返回默认票面标识（AC#2）。
            $this->logger->error('ticket.theme.unmapped_supplier_code', array(
                'supplierTicketCode' => $code,
            ));

            return array(
                'themeKey'     => TicketThemeResolver::DEFAULT_KEY,
                'mapped'       => false,
                'ticketTypeId' => '',
                'themeColors'  => TicketThemeResolver::defaultColors(),
            );
        }

        $ticketTypeId = (string) ($row['ticket_type_id'] ?? '');
        $colors       = TicketThemeResolver::resolveColors($row['theme_colors'] ?? null);

        return array(
            'themeKey'     => $ticketTypeId !== '' ? $ticketTypeId : TicketThemeResolver::DEFAULT_KEY,
            'mapped'       => true,
            'ticketTypeId' => $ticketTypeId,
            // 命中但未配主题 → 回退默认主题色（前端票面仍可渲染）。
            'themeColors'  => $colors ?? TicketThemeResolver::defaultColors(),
        );
    }
}
