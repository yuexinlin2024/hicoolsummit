<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\MyTicketService;
use App\Tests\Support\InMemoryTicketRepository;
use PHPUnit\Framework\TestCase;

final class MyTicketServiceTest extends TestCase
{
    private InMemoryTicketRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryTicketRepository();
    }

    private function service(): MyTicketService
    {
        return new MyTicketService($this->repo);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function instanceRow(string $ticketNo, array $overrides = array()): array
    {
        return array_merge(array(
            'ticket_no'      => $ticketNo,
            'ticket_type_id' => 1,
            'holder_name'    => '林越',
            'qr_code'        => 'QR-' . $ticketNo,
            'start_at'       => '2026-08-18 09:00:00',
            'end_at'         => '2026-08-18 18:00:00',
            'status'         => 'valid',
        ), $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function typeRow(int $id): array
    {
        return array(
            'ticket_type_id'    => $id,
            'default_role_code' => 'audience',
            'name'              => array('zh' => "票种{$id}", 'en' => "Type {$id}"),
        );
    }

    // ---- myTickets() · 多票、按实例逐张、排序 ----

    public function testGuestUserReturnsEmpty(): void
    {
        $this->assertSame(array(), $this->service()->myTickets(0));
    }

    public function testReturnsAllInstancesPerInstanceNoDedup(): void
    {
        // 同一票种两张实例 → 不以票种去重，逐张返回。
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-A', array('ticket_type_id' => 1)), $this->typeRow(1));
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-B', array('ticket_type_id' => 1)), $this->typeRow(1));

        $tickets = $this->service()->myTickets(10);

        $this->assertCount(2, $tickets);
        $ids = array($tickets[0]['id'], $tickets[1]['id']);
        sort($ids);
        $this->assertSame(array('TK-A', 'TK-B'), $ids);
    }

    public function testOnlyBoundTicketsCounted(): void
    {
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-BOUND'), $this->typeRow(1), 'bound');
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-UNBOUND'), $this->typeRow(1), 'unbound');
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-TRANSFERRED'), $this->typeRow(1), 'transferred');

        $tickets = $this->service()->myTickets(10);

        $this->assertCount(1, $tickets);
        $this->assertSame('TK-BOUND', $tickets[0]['id']);
    }

    public function testOtherUsersTicketsExcluded(): void
    {
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-MINE'), $this->typeRow(1));
        $this->repo->seedUserTicket(99, $this->instanceRow('TK-OTHER'), $this->typeRow(1));

        $tickets = $this->service()->myTickets(10);

        $this->assertCount(1, $tickets);
        $this->assertSame('TK-MINE', $tickets[0]['id']);
    }

    public function testSortsValidFirstThenByStartTime(): void
    {
        // 乱序输入 → 期望：valid 优先（组内按 start 升序），再 used/expired/refunded。
        $this->repo->seedUserTicket(10, $this->instanceRow('V-LATE', array('status' => 'valid', 'start_at' => '2026-08-19 09:00:00')), $this->typeRow(1));
        $this->repo->seedUserTicket(10, $this->instanceRow('REFUNDED', array('status' => 'void', 'start_at' => '2026-08-14 09:00:00')), $this->typeRow(1));
        $this->repo->seedUserTicket(10, $this->instanceRow('USED', array('status' => 'used', 'start_at' => '2026-08-16 09:00:00')), $this->typeRow(1));
        $this->repo->seedUserTicket(10, $this->instanceRow('V-EARLY', array('status' => 'valid', 'start_at' => '2026-08-17 09:00:00')), $this->typeRow(1));
        $this->repo->seedUserTicket(10, $this->instanceRow('EXPIRED', array('status' => 'expired', 'start_at' => '2026-08-15 09:00:00')), $this->typeRow(1));

        $order = array_map(static fn (array $t): string => $t['id'], $this->service()->myTickets(10));

        $this->assertSame(array('V-EARLY', 'V-LATE', 'USED', 'EXPIRED', 'REFUNDED'), $order);
    }

    public function testMissingStartTimeSortsLastWithinStatusGroup(): void
    {
        $this->repo->seedUserTicket(10, $this->instanceRow('NO-START', array('status' => 'valid', 'start_at' => null)), $this->typeRow(1));
        $this->repo->seedUserTicket(10, $this->instanceRow('HAS-START', array('status' => 'valid', 'start_at' => '2026-08-17 09:00:00')), $this->typeRow(1));

        $order = array_map(static fn (array $t): string => $t['id'], $this->service()->myTickets(10));

        $this->assertSame(array('HAS-START', 'NO-START'), $order);
    }

    public function testTicketsCarryPresentedShape(): void
    {
        $this->repo->seedUserTicket(10, $this->instanceRow('TK-A', array('ticket_type_id' => 2)), $this->typeRow(2));

        $ticket = $this->service()->myTickets(10)[0];

        $this->assertSame('TK-A', $ticket['id']);
        $this->assertSame('2', $ticket['ticketType']['id']);
        $this->assertArrayHasKey('zh', $ticket['date']);
        $this->assertArrayHasKey('zh', $ticket['location']);
        $this->assertSame('QR-TK-A', $ticket['qrContent']);
    }

    // ---- purchaseStatus() · 报名前置校验 ----

    public function testPurchaseStatusFalseWhenNoBoundTicket(): void
    {
        $this->assertSame(array('purchased' => false), $this->service()->purchaseStatus(10));
    }

    public function testPurchaseStatusTrueWhenBoundTicketHeld(): void
    {
        $this->repo->seedBoundTicket(10);

        $this->assertSame(array('purchased' => true), $this->service()->purchaseStatus(10));
    }

    public function testPurchaseStatusFalseForGuest(): void
    {
        $this->repo->seedBoundTicket(10);

        $this->assertSame(array('purchased' => false), $this->service()->purchaseStatus(0));
    }
}
