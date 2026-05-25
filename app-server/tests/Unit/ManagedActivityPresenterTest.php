<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Activity\ManagedActivityPresenter;
use PHPUnit\Framework\TestCase;

final class ManagedActivityPresenterTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function row(array $overrides = array()): array
    {
        return array_merge(array(
            'activity_id'    => 1,
            'title'          => array('zh' => '开幕式', 'en' => 'Opening'),
            'activity_date'  => '2026-09-18',
            'start_time'     => '09:00',
            'end_time'       => '10:30',
            'location'       => array('zh' => 'A 区主会场', 'en' => 'Hall A'),
            'view_count'     => 2156,
            'signup_enabled' => 1,
        ), $overrides);
    }

    public function testShapeAndTypes(): void
    {
        $now = (int) strtotime('2026-09-18 09:30'); // 进行中
        $managed = ManagedActivityPresenter::present($this->row(), 128, 4, 5, $now);

        $this->assertSame('1', $managed['id']);
        $this->assertSame(array('zh' => '开幕式', 'en' => 'Opening'), $managed['title']);
        $this->assertSame('ongoing', $managed['status']);
        $this->assertSame('2026-09-18', $managed['date']);
        $this->assertSame('09:00', $managed['startTime']);
        $this->assertSame('10:30', $managed['endTime']);
        $this->assertSame(array('zh' => 'A 区主会场', 'en' => 'Hall A'), $managed['location']);
        $this->assertSame(2156, $managed['viewCount']);
        $this->assertSame(128, $managed['signupCount']);
        $this->assertSame(4, $managed['speakerCount']);
        $this->assertSame(5, $managed['agendaCount']);
        $this->assertTrue($managed['signupEnabled']);
        $this->assertTrue($managed['checkinReady']);
    }

    public function testMissingEndTimeFallsBackToEndOfDay(): void
    {
        // 无结束时间：当日 09:00 之后、当日内仍视作进行中（兜底 23:59）。
        $row = $this->row(array('end_time' => ''));
        $now = (int) strtotime('2026-09-18 20:00');

        $managed = ManagedActivityPresenter::present($row, 0, 0, 0, $now);

        $this->assertSame('ongoing', $managed['status']);
    }

    public function testEndBeforeStartCollapsesToStart(): void
    {
        // 结束早于开始（异常数据）→ 收敛到开始时刻：开始后即视作 ended。
        $row = $this->row(array('start_time' => '10:00', 'end_time' => '09:00'));
        $now = (int) strtotime('2026-09-18 10:30');

        $managed = ManagedActivityPresenter::present($row, 0, 0, 0, $now);

        $this->assertSame('ended', $managed['status']);
    }

    public function testNullLocationNormalizesToEmptyLangText(): void
    {
        $managed = ManagedActivityPresenter::present($this->row(array('location' => null)), 0, 0, 0, time());

        $this->assertSame(array('zh' => '', 'en' => ''), $managed['location']);
    }
}
