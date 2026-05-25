<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Social\BadgeCountService;
use App\Tests\Support\InMemoryMessageRepository;
use App\Tests\Support\InMemoryNoticeRepository;
use PHPUnit\Framework\TestCase;

final class BadgeCountServiceTest extends TestCase
{
    private InMemoryNoticeRepository $notices;
    private InMemoryMessageRepository $messages;

    protected function setUp(): void
    {
        $this->notices = new InMemoryNoticeRepository();
        $this->messages = new InMemoryMessageRepository();
    }

    private function service(): BadgeCountService
    {
        return new BadgeCountService($this->notices, $this->messages);
    }

    public function testAggregatesUnreadNoticesAndPendingMessages(): void
    {
        // 用户 1：2 条未读通知（+1 已读不计）、1 条待处理联系记录（+1 已处理不计）。
        $this->notices->seed(array('user_id' => 1, 'is_read' => 0));
        $this->notices->seed(array('user_id' => 1, 'is_read' => 0));
        $this->notices->seed(array('user_id' => 1, 'is_read' => 1));
        $this->messages->seed(array('owner_user_id' => 1, 'status' => 'pending'));
        $this->messages->seed(array('owner_user_id' => 1, 'status' => 'done'));

        $counts = $this->service()->counts(1);

        $this->assertSame(array('noticeUnread' => 2, 'messagePending' => 1), $counts);
    }

    public function testCountsScopedToUser(): void
    {
        $this->notices->seed(array('user_id' => 2, 'is_read' => 0));
        $this->messages->seed(array('owner_user_id' => 2, 'status' => 'pending'));

        $counts = $this->service()->counts(1);

        $this->assertSame(array('noticeUnread' => 0, 'messagePending' => 0), $counts);
    }

    public function testGuestReturnsZeroes(): void
    {
        $this->notices->seed(array('user_id' => 1, 'is_read' => 0));
        $this->messages->seed(array('owner_user_id' => 1, 'status' => 'pending'));

        $counts = $this->service()->counts(0);

        $this->assertSame(array('noticeUnread' => 0, 'messagePending' => 0), $counts);
    }

    public function testZeroWhenNothingPending(): void
    {
        $this->notices->seed(array('user_id' => 1, 'is_read' => 1));
        $this->messages->seed(array('owner_user_id' => 1, 'status' => 'done'));

        $this->assertSame(array('noticeUnread' => 0, 'messagePending' => 0), $this->service()->counts(1));
    }
}
