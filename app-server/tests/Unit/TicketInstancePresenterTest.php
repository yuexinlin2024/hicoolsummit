<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\TicketInstancePresenter;
use PHPUnit\Framework\TestCase;

final class TicketInstancePresenterTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function instanceRow(array $overrides = array()): array
    {
        return array_merge(array(
            'ticket_no'      => 'TK-2026-0001',
            'ticket_type_id' => 7,
            'holder_name'    => '林越',
            'qr_code'        => 'HICOOL-TICKET-TK-2026-0001',
            'start_at'       => '2026-08-18 09:00:00',
            'end_at'         => '2026-08-19 18:00:00',
            'status'         => 'valid',
            'ticket_type'    => array(
                'ticket_type_id'    => 7,
                'default_role_code' => 'guest',
                'name'              => array('zh' => 'VIP 通票', 'en' => 'VIP Pass'),
                'theme_colors'      => array('primary' => '#7c3aed'),
                'price'             => '4999.00',
            ),
        ), $overrides);
    }

    public function testFullRowMapsToContract(): void
    {
        $api = TicketInstancePresenter::toApi($this->instanceRow());

        $this->assertSame('TK-2026-0001', $api['id']);
        $this->assertSame('林越', $api['holderName']);
        $this->assertSame('HICOOL-TICKET-TK-2026-0001', $api['qrContent']);
        $this->assertSame('valid', $api['status']);
        // 有效期保留 {zh,en}（同月折叠）。
        $this->assertSame(array('zh' => '2026年8月18-19日', 'en' => 'Aug 18-19, 2026'), $api['date']);
        // 地点回退事件级（实例无独立地点列）。
        $this->assertArrayHasKey('zh', $api['location']);
        $this->assertNotSame('', $api['location']['zh']);
        // 关联票种经 TicketTypePresenter（name 保留 {zh,en}）。
        $this->assertSame('7', $api['ticketType']['id']);
        $this->assertSame(array('zh' => 'VIP 通票', 'en' => 'VIP Pass'), $api['ticketType']['name']);
        // US-039 不臆造 canUpgradeVip。
        $this->assertArrayNotHasKey('canUpgradeVip', $api);
    }

    public function testVoidStatusMapsToRefunded(): void
    {
        $api = TicketInstancePresenter::toApi($this->instanceRow(array('status' => 'void')));

        $this->assertSame('refunded', $api['status']);
    }

    public function testUsedAndExpiredStatusesPassThrough(): void
    {
        $this->assertSame('used', TicketInstancePresenter::toApi($this->instanceRow(array('status' => 'used')))['status']);
        $this->assertSame('expired', TicketInstancePresenter::toApi($this->instanceRow(array('status' => 'expired')))['status']);
    }

    public function testUnknownStatusFallsBackToValid(): void
    {
        $api = TicketInstancePresenter::toApi($this->instanceRow(array('status' => 'frozen')));

        $this->assertSame('valid', $api['status']);
    }

    public function testQrCodeFallsBackToTicketNoWhenMissing(): void
    {
        $api = TicketInstancePresenter::toApi($this->instanceRow(array('qr_code' => '')));

        $this->assertSame('TK-2026-0001', $api['qrContent']);
    }

    public function testMissingStartFallsBackToEventDate(): void
    {
        $api = TicketInstancePresenter::toApi($this->instanceRow(array('start_at' => null, 'end_at' => null)));

        // 回退事件级日期（DefaultTicketPurchaseInfo::eventDate）。
        $this->assertArrayHasKey('zh', $api['date']);
        $this->assertSame('2026年8月27-29日', $api['date']['zh']);
    }

    public function testEmptyTicketTypeDegradesGracefully(): void
    {
        $api = TicketInstancePresenter::toApi($this->instanceRow(array('ticket_type' => array())));

        // 票种缺失（脏数据）→ presenter 降级输出，不崩。
        $this->assertSame('', $api['ticketType']['id']);
        $this->assertTrue($api['ticketType']['isFree']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['ticketType']['name']);
    }
}
