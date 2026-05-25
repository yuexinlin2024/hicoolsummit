<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Activity\ManagedActivityService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class ManagedActivityServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryActivityRepository();
    }

    /**
     * 固定时钟：默认落在 2026-08-18 10:00（活动进行中），可按需覆盖。
     */
    private function service(?int $now = null): ManagedActivityService
    {
        $clock = static fn (): int => $now ?? (int) strtotime('2026-08-18 10:00');

        return new ManagedActivityService($this->repo, $clock);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function activityRow(int $id, array $overrides = array()): array
    {
        return array_merge(array(
            'activity_id'    => $id,
            'title'          => array('zh' => "活动{$id}", 'en' => "Activity {$id}"),
            'intro'          => array('zh' => '介绍', 'en' => 'Intro'),
            'cover_image'    => null,
            'activity_date'  => '2026-08-18',
            'start_time'     => '09:30',
            'end_time'       => '11:00',
            'location'       => array('zh' => 'A 区主会场', 'en' => 'Hall A'),
            'stage_id'       => 1,
            'live_status'    => 'not_started',
            'view_count'     => 0,
            'signup_enabled' => 1,
        ), $overrides);
    }

    // ---- 负责人过滤（AC#1） ----

    public function testGuestUserReturnsNull(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedActivityOwner(1, 0); // 非法 owner 不会被注入

        $this->assertNull($this->service()->managedActivity('1', 0));
    }

    public function testUserWithoutAnyOwnedActivityReturnsNull(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        // 用户 99 不负责任何活动。

        $this->assertNull($this->service()->managedActivity('', 99));
    }

    public function testOwnedActivityByIdReturnsManagedActivity(): void
    {
        $this->repo->seedActivity($this->activityRow(7));
        $this->repo->seedActivityOwner(7, 11);

        $managed = $this->service()->managedActivity('7', 11);

        $this->assertNotNull($managed);
        $this->assertSame('7', $managed['id']);
        $this->assertSame(array('zh' => '活动7', 'en' => 'Activity 7'), $managed['title']);
        $this->assertSame(array('zh' => 'A 区主会场', 'en' => 'Hall A'), $managed['location']);
        $this->assertSame('2026-08-18', $managed['date']);
        $this->assertSame('09:30', $managed['startTime']);
        $this->assertSame('11:00', $managed['endTime']);
    }

    public function testSpecifiedIdNotOwnedReturnsNull(): void
    {
        // 用户 11 负责活动 1，但请求活动 2（属于他人）→ 不可越权 → null。
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedActivity($this->activityRow(2));
        $this->repo->seedActivityOwner(1, 11);
        $this->repo->seedActivityOwner(2, 22);

        $this->assertNull($this->service()->managedActivity('2', 11));
    }

    public function testDefaultPicksFirstOwnedActivityByDate(): void
    {
        // 用户 11 负责两场：act 5（08-20）与 act 9（08-18，更早）→ 默认取更早的 9。
        $this->repo->seedActivity($this->activityRow(5, array('activity_date' => '2026-08-20', 'start_time' => '09:00')));
        $this->repo->seedActivity($this->activityRow(9, array('activity_date' => '2026-08-18', 'start_time' => '09:00')));
        $this->repo->seedActivityOwner(5, 11);
        $this->repo->seedActivityOwner(9, 11);

        $managed = $this->service()->managedActivity('', 11);

        $this->assertNotNull($managed);
        $this->assertSame('9', $managed['id']);
    }

    // ---- 数据概览（AC#2）：浏览量 / 报名数 / 嘉宾数 / 议程数（无签到数） ----

    public function testOverviewCounts(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('view_count' => 2156)));
        $this->repo->seedActivityOwner(1, 11);
        // 有效报名 2 条（status=1），1 条已取消（status=0）不计。
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 31, 'status' => 1));
        $this->repo->seedSignup(array('signup_id' => 2, 'activity_id' => 1, 'user_id' => 32, 'status' => 1));
        $this->repo->seedSignup(array('signup_id' => 3, 'activity_id' => 1, 'user_id' => 33, 'status' => 0));
        // 嘉宾 3 位（另一活动的嘉宾不计）。
        $this->repo->seedSpeaker(array('speaker_id' => 1, 'activity_id' => 1, 'name' => array('zh' => '甲')));
        $this->repo->seedSpeaker(array('speaker_id' => 2, 'activity_id' => 1, 'name' => array('zh' => '乙')));
        $this->repo->seedSpeaker(array('speaker_id' => 3, 'activity_id' => 1, 'name' => array('zh' => '丙')));
        $this->repo->seedSpeaker(array('speaker_id' => 9, 'activity_id' => 2, 'name' => array('zh' => '别的')));
        // 议程 2 条。
        $this->repo->seedAgenda(array('agenda_id' => 1, 'activity_id' => 1, 'title' => array('zh' => '上半场')));
        $this->repo->seedAgenda(array('agenda_id' => 2, 'activity_id' => 1, 'title' => array('zh' => '下半场')));

        $managed = $this->service()->managedActivity('1', 11);

        $this->assertNotNull($managed);
        $this->assertSame(2156, $managed['viewCount']);
        $this->assertSame(2, $managed['signupCount']);
        $this->assertSame(3, $managed['speakerCount']);
        $this->assertSame(2, $managed['agendaCount']);
        // 无签到数：概览不含签到键。
        $this->assertArrayNotHasKey('checkinCount', $managed);
        $this->assertArrayNotHasKey('checkedCount', $managed);
    }

    // ---- signupEnabled 透传：负责人可见 / 可管理已关闭活动 ----

    public function testClosedActivityStillVisibleToOwner(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('signup_enabled' => 0)));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service()->managedActivity('1', 11);

        $this->assertNotNull($managed);
        $this->assertFalse($managed['signupEnabled']);
    }

    public function testOpenActivitySignupEnabledTrue(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('signup_enabled' => 1)));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service()->managedActivity('1', 11);

        $this->assertNotNull($managed);
        $this->assertTrue($managed['signupEnabled']);
        // checkinReady 恒为 true（签到码按需签发，入口始终可用）。
        $this->assertTrue($managed['checkinReady']);
    }

    // ---- status 运营状态派生（与 live_status 独立） ----

    public function testStatusUpcomingBeforeStart(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service((int) strtotime('2026-08-18 08:00'))->managedActivity('1', 11);

        $this->assertSame('upcoming', $managed['status']);
    }

    public function testStatusOngoingDuringWindow(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service((int) strtotime('2026-08-18 10:00'))->managedActivity('1', 11);

        $this->assertSame('ongoing', $managed['status']);
    }

    public function testStatusEndedAfterEnd(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service((int) strtotime('2026-08-18 12:00'))->managedActivity('1', 11);

        $this->assertSame('ended', $managed['status']);
    }

    public function testStatusUpcomingWhenNoDate(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('activity_date' => null, 'start_time' => '', 'end_time' => '')));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service()->managedActivity('1', 11);

        $this->assertSame('upcoming', $managed['status']);
    }

    // ---- id 归一：非法 id 回退默认首个负责活动（而非报错） ----

    public function testInvalidIdFallsBackToDefault(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedActivityOwner(1, 11);

        $managed = $this->service()->managedActivity('abc', 11);

        $this->assertNotNull($managed);
        $this->assertSame('1', $managed['id']);
    }
}
