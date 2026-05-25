<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\TicketAdminPresenter;
use PHPUnit\Framework\TestCase;

final class TicketAdminPresenterTest extends TestCase
{
    public function testTicketTypeSerializesFullShape(): void
    {
        $api = TicketAdminPresenter::ticketType(array(
            'ticket_type_id'       => 12,
            'code'                 => 'VIP',
            'supplier_ticket_code' => 'SUP-VIP',
            'name'                 => array('zh' => '贵宾票', 'en' => 'VIP Pass'),
            'description'          => array('zh' => '尊享', 'en' => 'Premium'),
            'benefit'              => array('zh' => '休息区', 'en' => 'Lounge'),
            'default_role_code'    => 'guest',
            'theme_colors'         => array('primary' => '#4f46e5', 'gradient' => array('#4f46e5', '#2563eb'), 'textColor' => '#fff', 'badgeColor' => '#f59e0b'),
            'price'                => '1999.00',
            'sort_order'           => 3,
            'enabled'              => 1,
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame('VIP', $api['code']);
        $this->assertSame('SUP-VIP', $api['supplierTicketCode']);
        $this->assertSame(array('zh' => '贵宾票', 'en' => 'VIP Pass'), $api['name']);
        $this->assertSame(array('zh' => '尊享', 'en' => 'Premium'), $api['description']);
        $this->assertSame(array('zh' => '休息区', 'en' => 'Lounge'), $api['benefit']);
        $this->assertSame('guest', $api['defaultRoleCode']);
        $this->assertSame(array('primary' => '#4f46e5', 'gradient' => array('#4f46e5', '#2563eb'), 'textColor' => '#fff', 'badgeColor' => '#f59e0b'), $api['themeColors']);
        $this->assertSame('1999', $api['price']);
        $this->assertFalse($api['isFree']);
        $this->assertSame(3, $api['sortOrder']);
        $this->assertTrue($api['enabled']);
    }

    public function testTicketTypeDefaultsForMissingFields(): void
    {
        $api = TicketAdminPresenter::ticketType(array('ticket_type_id' => 1, 'enabled' => 0));

        $this->assertSame('1', $api['id']);
        $this->assertSame('', $api['code']);
        $this->assertSame('', $api['supplierTicketCode']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['name']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['description']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['benefit']);
        $this->assertSame('', $api['defaultRoleCode']);
        // 后台编辑契约：themeColors 始终输出全部字段（缺失给空串），渐变保持二元结构。
        $this->assertSame(array('primary' => '', 'gradient' => array('', ''), 'textColor' => '', 'badgeColor' => ''), $api['themeColors']);
        $this->assertSame('', $api['price']);
        $this->assertTrue($api['isFree']);
        $this->assertSame(0, $api['sortOrder']);
        $this->assertFalse($api['enabled']);
    }

    public function testTicketTypeFreeTicketWhenPriceZeroOrInvalid(): void
    {
        $free = TicketAdminPresenter::ticketType(array('ticket_type_id' => 2, 'price' => '0'));
        $this->assertTrue($free['isFree']);
        $this->assertSame('', $free['price']);

        $priced = TicketAdminPresenter::ticketType(array('ticket_type_id' => 3, 'price' => '1299.50'));
        $this->assertFalse($priced['isFree']);
        $this->assertSame('1299.5', $priced['price']);
    }

    public function testTicketTypeBenefitFromListTakesFirstNonEmpty(): void
    {
        $api = TicketAdminPresenter::ticketType(array(
            'ticket_type_id' => 4,
            'benefit'        => array(array('zh' => '', 'en' => ''), array('zh' => '权益甲', 'en' => 'A')),
        ));

        $this->assertSame(array('zh' => '权益甲', 'en' => 'A'), $api['benefit']);
    }

    public function testTicketTypeDecodesJsonStringColumns(): void
    {
        $api = TicketAdminPresenter::ticketType(array(
            'ticket_type_id' => 5,
            'name'           => '{"zh":"通票","en":"General"}',
            'theme_colors'   => '{"primary":"#000"}',
        ));

        $this->assertSame(array('zh' => '通票', 'en' => 'General'), $api['name']);
        $this->assertSame(array('primary' => '#000', 'gradient' => array('', ''), 'textColor' => '', 'badgeColor' => ''), $api['themeColors']);
    }

    public function testSupplierMapMappedShape(): void
    {
        $api = TicketAdminPresenter::supplierMap(array(
            'map_id'               => 9,
            'supplier_ticket_code' => 'POLY-1',
            'ticket_type_id'       => 5,
            'status'               => 'mapped',
            'hit_count'            => 0,
            'remark'               => '渠道甲',
            'last_seen_at'         => null,
        ));

        $this->assertSame('9', $api['id']);
        $this->assertSame('POLY-1', $api['supplierTicketCode']);
        $this->assertSame('5', $api['ticketTypeId']);
        $this->assertSame('mapped', $api['status']);
        $this->assertSame(0, $api['hitCount']);
        $this->assertSame('渠道甲', $api['remark']);
        $this->assertSame('', $api['lastSeenAt']);
    }

    public function testSupplierMapExceptionShapeHasEmptyTicketTypeId(): void
    {
        $api = TicketAdminPresenter::supplierMap(array(
            'map_id'               => 10,
            'supplier_ticket_code' => 'UNKNOWN',
            'ticket_type_id'       => null,
            'status'               => 'exception',
            'hit_count'            => 4,
            'remark'               => null,
            'last_seen_at'         => '2026-05-24 10:00:00',
        ));

        $this->assertSame('10', $api['id']);
        $this->assertSame('', $api['ticketTypeId']);
        $this->assertSame('exception', $api['status']);
        $this->assertSame(4, $api['hitCount']);
        $this->assertSame('', $api['remark']);
        $this->assertSame('2026-05-24 10:00:00', $api['lastSeenAt']);
    }
}
