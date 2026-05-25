<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\TicketTypePresenter;
use PHPUnit\Framework\TestCase;

final class TicketTypePresenterTest extends TestCase
{
    /**
     * 构造一行票种（默认 VIP 渐变 + 权益列表 + 价格），可覆盖任意字段。
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function row(array $overrides = array()): array
    {
        return array_merge(array(
            'ticket_type_id'       => 7,
            'supplier_ticket_code' => 'SUP-VIP-001',
            'default_role_code'    => 'guest',
            'name'                 => array('zh' => 'VIP 通票', 'en' => 'VIP Pass'),
            'description'          => array('zh' => '全场通行权益', 'en' => 'All-area access'),
            'benefit'              => array(
                array('zh' => '全场通行', 'en' => 'All-area access'),
                array('zh' => '专属休息室', 'en' => 'Exclusive lounge'),
            ),
            'theme_colors'         => array('primary' => '#7c3aed', 'gradient' => array('#7c3aed', '#4f46e5'), 'textColor' => '#ffffff'),
            'price'                => '4999.00',
            'enabled'              => 1,
        ), $overrides);
    }

    public function testPresentsFullTicketTypeWithLangTextPreserved(): void
    {
        $api = TicketTypePresenter::toApi($this->row());

        $this->assertSame('7', $api['id']);
        $this->assertSame(array('zh' => 'VIP 通票', 'en' => 'VIP Pass'), $api['name']);
        $this->assertSame(array('zh' => '全场通行权益', 'en' => 'All-area access'), $api['description']);
        $this->assertSame('guest', $api['defaultRoleCode']);
        $this->assertSame('SUP-VIP-001', $api['supplierTicketCode']);
        $this->assertSame(
            array('primary' => '#7c3aed', 'gradient' => array('#7c3aed', '#4f46e5'), 'textColor' => '#ffffff'),
            $api['themeColors'],
        );
        $this->assertSame(
            array(
                array('zh' => '全场通行', 'en' => 'All-area access'),
                array('zh' => '专属休息室', 'en' => 'Exclusive lounge'),
            ),
            $api['benefits'],
        );
        $this->assertFalse($api['isFree']);
        $this->assertSame('4999', $api['price']);
    }

    public function testThemeColorsOmittedWhenNotConfigured(): void
    {
        // 无 theme_colors → 不输出 themeColors 键（前端回退默认主题）。
        $api = TicketTypePresenter::toApi($this->row(array('theme_colors' => null)));

        $this->assertArrayNotHasKey('themeColors', $api);
    }

    public function testFreeTicketSetsIsFreeAndOmitsPrice(): void
    {
        $api = TicketTypePresenter::toApi($this->row(array('price' => null)));

        $this->assertTrue($api['isFree']);
        $this->assertArrayNotHasKey('price', $api);

        // 价格 0 同样视为免费票。
        $zero = TicketTypePresenter::toApi($this->row(array('price' => '0.00')));
        $this->assertTrue($zero['isFree']);
        $this->assertArrayNotHasKey('price', $zero);
    }

    public function testPriceTrimsTrailingZeros(): void
    {
        $this->assertSame('1299', TicketTypePresenter::toApi($this->row(array('price' => '1299.00')))['price']);
        $this->assertSame('1299.5', TicketTypePresenter::toApi($this->row(array('price' => '1299.50')))['price']);
        $this->assertSame('999', TicketTypePresenter::toApi($this->row(array('price' => 999)))['price']);
    }

    public function testDefaultRoleCodeFallsBackToAudience(): void
    {
        $api = TicketTypePresenter::toApi($this->row(array('default_role_code' => null)));

        $this->assertSame('audience', $api['defaultRoleCode']);
    }

    public function testSupplierCodeOmittedWhenMissing(): void
    {
        // 工作人员票缺 supplierTicketCode（第三方未映射场景）。
        $api = TicketTypePresenter::toApi($this->row(array('supplier_ticket_code' => null)));

        $this->assertArrayNotHasKey('supplierTicketCode', $api);
    }

    public function testBenefitsAcceptSingleLangTextObject(): void
    {
        // benefit 列存单个 {zh,en} 对象 → 包成单元素列表。
        $api = TicketTypePresenter::toApi($this->row(array(
            'benefit' => array('zh' => '主论坛', 'en' => 'Main forum'),
        )));

        $this->assertSame(array(array('zh' => '主论坛', 'en' => 'Main forum')), $api['benefits']);
    }

    public function testBenefitsOmittedWhenEmpty(): void
    {
        $api = TicketTypePresenter::toApi($this->row(array('benefit' => null)));

        $this->assertArrayNotHasKey('benefits', $api);
    }

    public function testDescriptionOmittedWhenEmpty(): void
    {
        $api = TicketTypePresenter::toApi($this->row(array('description' => null)));

        $this->assertArrayNotHasKey('description', $api);
    }

    public function testDecodesJsonStringColumns(): void
    {
        // 兼容历史/未解码 JSON 字符串列（防御）。
        $api = TicketTypePresenter::toApi($this->row(array(
            'name'         => '{"zh":"标准票","en":"Standard"}',
            'theme_colors' => '{"primary":"#2563eb"}',
        )));

        $this->assertSame(array('zh' => '标准票', 'en' => 'Standard'), $api['name']);
        $this->assertSame(array('primary' => '#2563eb'), $api['themeColors']);
    }
}
