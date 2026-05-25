<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Activity\MyScheduleService;
use App\Domain\Activity\ScheduleService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class MyScheduleServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryActivityRepository();
    }

    private function service(): MyScheduleService
    {
        return new MyScheduleService(new ScheduleService($this->repo));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function activityRow(int $id, string $date, string $start, array $overrides = array()): array
    {
        return array_merge(array(
            'activity_id'      => $id,
            'title'            => array('zh' => "活动{$id}", 'en' => "Activity {$id}"),
            'activity_date'    => $date,
            'start_time'       => $start,
            'end_time'         => '11:00',
            'location'         => array('zh' => '北京', 'en' => 'Beijing'),
            'stage_id'         => 1,
            'signup_status'    => 'open',
            'live_status'      => 'not_started',
            'front_base_count' => 100,
            'signup_enabled'   => 1,
        ), $overrides);
    }

    // ---- 游客 / 空：visible 默认开启，days 为空 ----

    public function testGuestReturnsEmptyDaysVisibleTrue(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $result = $this->service()->mySchedule(0);

        $this->assertTrue($result['visible']);
        $this->assertSame(array(), $result['days']);
    }

    public function testNoSignupReturnsEmptyDays(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        // 用户 11 未报名任何活动。
        $result = $this->service()->mySchedule(11);

        $this->assertTrue($result['visible']);
        $this->assertSame(array(), $result['days']);
    }

    // ---- 仅返回已报名活动，丢弃未报名 / 空日 ----

    public function testReturnsOnlySignedActivitiesAndDropsEmptyDays(): void
    {
        // Day1 两场：act1 已报名、act2 未报名；Day2 一场 act3 未报名。
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedActivity($this->activityRow(2, '2026-08-18', '10:30'));
        $this->repo->seedActivity($this->activityRow(3, '2026-08-19', '09:30'));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $result = $this->service()->mySchedule(11);

        // 仅 Day1 保留（含已报名 act1）；Day2 无已报名 → 丢弃。
        $this->assertCount(1, $result['days']);
        $this->assertSame('2026-08-18', $result['days'][0]['date']);
        $this->assertCount(1, $result['days'][0]['activities']);
        $this->assertSame('1', $result['days'][0]['activities'][0]['id']);
        $this->assertSame('signed', $result['days'][0]['activities'][0]['userSignupStatus']);
    }

    public function testKeepsOriginalDayLabelWhenSignedOnLaterDayOnly(): void
    {
        // 仅 Day2 的 act2 已报名 → 保留 Day2 原始文案（不重新编号为 Day 1）。
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedActivity($this->activityRow(2, '2026-08-19', '09:30'));
        $this->repo->seedSignup(array('activity_id' => 2, 'user_id' => 11, 'status' => 1));

        $result = $this->service()->mySchedule(11);

        $this->assertCount(1, $result['days']);
        $this->assertSame('2026-08-19', $result['days'][0]['date']);
        $this->assertSame(
            array('zh' => 'Day 2 · 8月19日', 'en' => 'Day 2 · Aug 19'),
            $result['days'][0]['label'],
        );
    }

    // ---- 三层状态：已结束的已报名活动仍在我的日程（status=ended） ----

    public function testEndedSignedActivityStaysInMySchedule(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('live_status' => 'ended')));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $result = $this->service()->mySchedule(11);

        $this->assertCount(1, $result['days']);
        $this->assertSame('ended', $result['days'][0]['activities'][0]['userSignupStatus']);
    }

    public function testCancelledSignupExcluded(): void
    {
        // 已取消（status=0）→ 不计入我的日程。
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 0));

        $result = $this->service()->mySchedule(11);

        $this->assertSame(array(), $result['days']);
    }
}
