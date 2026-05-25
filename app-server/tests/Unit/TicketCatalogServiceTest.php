<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Adapter\InMemoryAdapterLogger;
use App\Domain\Ticket\TicketCatalogService;
use App\Tests\Support\InMemoryTicketRepository;
use PHPUnit\Framework\TestCase;

final class TicketCatalogServiceTest extends TestCase
{
    private InMemoryTicketRepository $repo;

    private InMemoryAdapterLogger $logger;

    protected function setUp(): void
    {
        $this->repo   = new InMemoryTicketRepository();
        $this->logger = new InMemoryAdapterLogger();
    }

    private function service(): TicketCatalogService
    {
        return new TicketCatalogService($this->repo, $this->logger);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function typeRow(int $id, array $overrides = array()): array
    {
        return array_merge(array(
            'ticket_type_id'       => $id,
            'supplier_ticket_code' => 'SUP-' . $id,
            'default_role_code'    => 'audience',
            'name'                 => array('zh' => "票种{$id}", 'en' => "Type {$id}"),
            'theme_colors'         => array('primary' => '#2563eb'),
            'price'                => '999.00',
            'sort_order'           => 0,
            'enabled'              => 1,
        ), $overrides);
    }

    // ---- ticketTypes() · 仓储已过滤启用 + 排序，presenter 保留 {zh,en} ----

    public function testTicketTypesReturnsEnabledSorted(): void
    {
        $this->repo->seedTicketType($this->typeRow(2, array('sort_order' => 2)));
        $this->repo->seedTicketType($this->typeRow(1, array('sort_order' => 1)));
        $this->repo->seedTicketType($this->typeRow(3, array('sort_order' => 3, 'enabled' => 0)));

        $types = $this->service()->ticketTypes();

        $this->assertCount(2, $types);
        $this->assertSame('1', $types[0]['id']);
        $this->assertSame('2', $types[1]['id']);
        $this->assertSame(array('zh' => '票种1', 'en' => 'Type 1'), $types[0]['name']);
    }

    public function testTicketTypesEmptyWhenNone(): void
    {
        $this->assertSame(array(), $this->service()->ticketTypes());
    }

    // ---- purchaseInfo() · 基础信息 + 须知 + 交通 + 票种列表 ----

    public function testPurchaseInfoWrapsTicketTypesWithStaticInfo(): void
    {
        $this->repo->seedTicketType($this->typeRow(1));

        $info = $this->service()->purchaseInfo();

        // 基础活动信息保留 {zh,en}。
        $this->assertArrayHasKey('zh', $info['eventTitle']);
        $this->assertArrayHasKey('en', $info['eventTitle']);
        $this->assertNotSame('', $info['eventLocation']['zh']);
        $this->assertNotSame('', $info['eventDate']['en']);

        // 须知 LangText[] / 交通 TransportItem[]。
        $this->assertNotEmpty($info['notice']);
        $this->assertArrayHasKey('zh', $info['notice'][0]);
        $this->assertNotEmpty($info['transport']);
        $this->assertArrayHasKey('label', $info['transport'][0]);
        $this->assertArrayHasKey('text', $info['transport'][0]);
        $this->assertArrayHasKey('zh', $info['transport'][0]['label']);

        // 动态票种列表。
        $this->assertCount(1, $info['ticketTypes']);
        $this->assertSame('1', $info['ticketTypes'][0]['id']);
    }

    // ---- themeForSupplierCode() · AC#2 第三方映射兜底 ----

    public function testThemeForMappedSupplierCodeReturnsTicketTheme(): void
    {
        $this->repo->seedTicketType($this->typeRow(5, array(
            'supplier_ticket_code' => 'SUP-VIP-001',
            'theme_colors'         => array('primary' => '#7c3aed', 'gradient' => array('#7c3aed', '#4f46e5'), 'textColor' => '#ffffff'),
        )));

        $theme = $this->service()->themeForSupplierCode('SUP-VIP-001');

        $this->assertTrue($theme['mapped']);
        $this->assertSame('5', $theme['themeKey']);
        $this->assertSame('5', $theme['ticketTypeId']);
        $this->assertSame(
            array('primary' => '#7c3aed', 'gradient' => array('#7c3aed', '#4f46e5'), 'textColor' => '#ffffff'),
            $theme['themeColors'],
        );
        // 命中无异常记录。
        $this->assertSame(array(), $this->logger->recordsByLevel('error'));
    }

    public function testThemeForMappedButUnthemedTypeFallsBackToDefaultColors(): void
    {
        $this->repo->seedTicketType($this->typeRow(6, array(
            'supplier_ticket_code' => 'SUP-GUEST-003',
            'theme_colors'         => null,
        )));

        $theme = $this->service()->themeForSupplierCode('SUP-GUEST-003');

        $this->assertTrue($theme['mapped']);
        $this->assertSame('6', $theme['themeKey']);
        // 命中但未配主题 → 回退默认主题色，但仍非异常映射（不记 error）。
        $this->assertSame(array('primary' => '#4f46e5', 'gradient' => array('#4f46e5', '#2563eb'), 'textColor' => '#ffffff'), $theme['themeColors']);
        $this->assertSame(array(), $this->logger->recordsByLevel('error'));
    }

    public function testThemeForUnmappedSupplierCodeReturnsDefaultAndLogsAnomaly(): void
    {
        $this->repo->seedTicketType($this->typeRow(1, array('supplier_ticket_code' => 'SUP-KNOWN')));

        $theme = $this->service()->themeForSupplierCode('SUP-UNKNOWN-999');

        $this->assertFalse($theme['mapped']);
        $this->assertSame('default', $theme['themeKey']);
        $this->assertSame('', $theme['ticketTypeId']);
        $this->assertSame(
            array('primary' => '#4f46e5', 'gradient' => array('#4f46e5', '#2563eb'), 'textColor' => '#ffffff'),
            $theme['themeColors'],
        );

        // AC#2「记录异常映射」：error 级日志含未映射的供应商编码。
        $errors = $this->logger->recordsByLevel('error');
        $this->assertCount(1, $errors);
        $this->assertSame('ticket.theme.unmapped_supplier_code', $errors[0]['message']);
        $this->assertSame('SUP-UNKNOWN-999', $errors[0]['context']['supplierTicketCode']);
    }

    public function testEmptySupplierCodeIsTreatedAsUnmapped(): void
    {
        $theme = $this->service()->themeForSupplierCode('   ');

        $this->assertFalse($theme['mapped']);
        $this->assertSame('default', $theme['themeKey']);
        $this->assertCount(1, $this->logger->recordsByLevel('error'));
    }
}
