<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Notice\NotificationType;
use PHPUnit\Framework\TestCase;

final class NotificationTypeTest extends TestCase
{
    public function testAllContainsEightTypes(): void
    {
        $this->assertCount(8, NotificationType::ALL);
        $this->assertContains('agenda', NotificationType::ALL);
        $this->assertContains('card_request', NotificationType::ALL);
        $this->assertContains('system', NotificationType::ALL);
    }

    public function testIsValidAcceptsWhitelistAndTrims(): void
    {
        $this->assertTrue(NotificationType::isValid('signup'));
        $this->assertTrue(NotificationType::isValid('  live  '));
        $this->assertFalse(NotificationType::isValid('unknown'));
        $this->assertFalse(NotificationType::isValid(''));
    }

    public function testNormalizeFallsBackToSystem(): void
    {
        $this->assertSame('ticket', NotificationType::normalize('ticket'));
        $this->assertSame('system', NotificationType::normalize('nope'));
        $this->assertSame('system', NotificationType::normalize(''));
    }

    public function testDefaultToneIsValidEnumPerType(): void
    {
        $allowed = array('blue', 'green', 'gray', 'orange', 'red');

        foreach (NotificationType::ALL as $type) {
            $this->assertContains(NotificationType::defaultTone($type), $allowed);
        }

        $this->assertSame('green', NotificationType::defaultTone('signup'));
        $this->assertSame('orange', NotificationType::defaultTone('live'));
        // 未知类型回退 system 的色。
        $this->assertSame('gray', NotificationType::defaultTone('unknown'));
    }
}
