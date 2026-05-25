<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\TicketDateFormatter;
use PHPUnit\Framework\TestCase;

final class TicketDateFormatterTest extends TestCase
{
    public function testSingleDayWhenOnlyStart(): void
    {
        $this->assertSame(
            array('zh' => '2026年8月18日', 'en' => 'Aug 18, 2026'),
            TicketDateFormatter::range('2026-08-18 09:00:00', null),
        );
    }

    public function testSameStartAndEndCollapsesToSingleDay(): void
    {
        $this->assertSame(
            array('zh' => '2026年8月18日', 'en' => 'Aug 18, 2026'),
            TicketDateFormatter::range('2026-08-18 09:00:00', '2026-08-18 18:00:00'),
        );
    }

    public function testSameMonthRangeFolds(): void
    {
        $this->assertSame(
            array('zh' => '2026年8月18-19日', 'en' => 'Aug 18-19, 2026'),
            TicketDateFormatter::range('2026-08-18 09:00:00', '2026-08-19 18:00:00'),
        );
    }

    public function testSameYearCrossMonthExpands(): void
    {
        $this->assertSame(
            array('zh' => '2026年8月18日-9月1日', 'en' => 'Aug 18 - Sep 1, 2026'),
            TicketDateFormatter::range('2026-08-18 09:00:00', '2026-09-01 18:00:00'),
        );
    }

    public function testCrossYearExpandsBothYears(): void
    {
        $this->assertSame(
            array('zh' => '2025年12月31日-2026年1月1日', 'en' => 'Dec 31, 2025 - Jan 1, 2026'),
            TicketDateFormatter::range('2025-12-31 09:00:00', '2026-01-01 18:00:00'),
        );
    }

    public function testDateOnlyStringWithoutTimeIsParsed(): void
    {
        $this->assertSame(
            array('zh' => '2026年8月18日', 'en' => 'Aug 18, 2026'),
            TicketDateFormatter::range('2026-08-18', null),
        );
    }

    public function testEndBeforeStartTreatedAsSingleDay(): void
    {
        // 脏数据倒挂：结束早于开始 → 退化为单日（以开始日为准），不抛。
        $this->assertSame(
            array('zh' => '2026年8月18日', 'en' => 'Aug 18, 2026'),
            TicketDateFormatter::range('2026-08-18 09:00:00', '2026-08-10 18:00:00'),
        );
    }

    public function testNullStartReturnsNull(): void
    {
        $this->assertNull(TicketDateFormatter::range(null, '2026-08-19 18:00:00'));
    }

    public function testBlankStartReturnsNull(): void
    {
        $this->assertNull(TicketDateFormatter::range('   ', null));
    }

    public function testInvalidStartReturnsNull(): void
    {
        $this->assertNull(TicketDateFormatter::range('not-a-date', null));
        $this->assertNull(TicketDateFormatter::range('2026-13-40 00:00:00', null));
    }
}
