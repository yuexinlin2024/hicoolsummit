<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Activity\ScheduleService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class ScheduleServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryActivityRepository();
    }

    private function service(): ScheduleService
    {
        return new ScheduleService($this->repo);
    }

    /**
     * 构造一行活动（默认已开启 + 已配直播 + 有报名状态），可覆盖任意字段。
     *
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
            'can_live'         => 1,
            'replay_enabled'   => 0,
            'front_base_count' => 100,
            'signup_enabled'   => 1,
            'cover_image'      => null,
            'live_room_id'     => null,
            'replay_url'       => null,
        ), $overrides);
    }

    // ---- agendaCategories() · 仓储已过滤启用 + 排序，presenter 保留 {zh,en}（US-074 下拉复用） ----

    public function testAgendaCategoriesReturnsEnabledSortedWithLangText(): void
    {
        $this->repo->seedAgendaCategory(array('category_id' => 2, 'name' => array('zh' => '圆桌', 'en' => 'Panel'), 'sort_order' => 2, 'enabled' => 1));
        $this->repo->seedAgendaCategory(array('category_id' => 1, 'name' => array('zh' => '演讲', 'en' => 'Talk'), 'sort_order' => 1, 'enabled' => 1));
        $this->repo->seedAgendaCategory(array('category_id' => 3, 'name' => array('zh' => '停用', 'en' => 'Off'), 'sort_order' => 3, 'enabled' => 0));

        $categories = $this->service()->agendaCategories();

        $this->assertCount(2, $categories);
        $this->assertSame('1', $categories[0]['id']);
        $this->assertSame(array('zh' => '演讲', 'en' => 'Talk'), $categories[0]['name']);
        $this->assertSame('2', $categories[1]['id']);
        $this->assertTrue($categories[0]['enabled']);
    }

    // ---- stages() · 仓储已过滤启用 + 排序，presenter 保留 {zh,en} ----

    public function testStagesReturnsEnabledSortedWithLangText(): void
    {
        $this->repo->seedStage(array('stage_id' => 2, 'name' => array('zh' => '分舞台B', 'en' => 'Stage B'), 'sort_order' => 2, 'enabled' => 1));
        $this->repo->seedStage(array('stage_id' => 1, 'name' => array('zh' => '主论坛', 'en' => 'Main Forum'), 'sort_order' => 1, 'enabled' => 1));
        $this->repo->seedStage(array('stage_id' => 3, 'name' => array('zh' => '停用台', 'en' => 'Disabled'), 'sort_order' => 3, 'enabled' => 0));

        $stages = $this->service()->stages();

        $this->assertCount(2, $stages);
        $this->assertSame('1', $stages[0]['id']);
        $this->assertSame('2', $stages[1]['id']);
        $this->assertSame(array('zh' => '主论坛', 'en' => 'Main Forum'), $stages[0]['name']);
        $this->assertTrue($stages[0]['enabled']);
        $this->assertSame(1, $stages[0]['sortOrder']);
    }

    // ---- schedule() · 按日聚合 + Day 文案 ----

    public function testScheduleGroupsByDateWithDayLabels(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedActivity($this->activityRow(2, '2026-08-19', '10:00'));

        $days = $this->service()->schedule(null, null, 0);

        $this->assertCount(2, $days);
        $this->assertSame('2026-08-18', $days[0]['date']);
        $this->assertSame(array('zh' => 'Day 1 · 8月18日', 'en' => 'Day 1 · Aug 18'), $days[0]['label']);
        $this->assertSame('2026-08-19', $days[1]['date']);
        $this->assertSame(array('zh' => 'Day 2 · 8月19日', 'en' => 'Day 2 · Aug 19'), $days[1]['label']);
        $this->assertCount(1, $days[0]['activities']);
    }

    public function testScheduleOrdersActivitiesWithinDayByStartTime(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '15:30'));
        $this->repo->seedActivity($this->activityRow(2, '2026-08-18', '09:30'));

        $days = $this->service()->schedule(null, null, 0);

        $this->assertCount(1, $days);
        $acts = $days[0]['activities'];
        $this->assertSame('2', $acts[0]['id']);
        $this->assertSame('1', $acts[1]['id']);
    }

    public function testScheduleEmptyWhenNoActivities(): void
    {
        $this->assertSame(array(), $this->service()->schedule(null, null, 0));
    }

    // ---- 过滤 ----

    public function testScheduleFiltersByDate(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedActivity($this->activityRow(2, '2026-08-19', '10:00'));

        $days = $this->service()->schedule('2026-08-19', null, 0);

        $this->assertCount(1, $days);
        $this->assertSame('2026-08-19', $days[0]['date']);
        $this->assertSame('2', $days[0]['activities'][0]['id']);
    }

    public function testScheduleFiltersByStageId(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('stage_id' => 1)));
        $this->repo->seedActivity($this->activityRow(2, '2026-08-18', '10:00', array('stage_id' => 2)));

        $days = $this->service()->schedule(null, '2', 0);

        $this->assertCount(1, $days);
        $this->assertCount(1, $days[0]['activities']);
        $this->assertSame('2', $days[0]['activities'][0]['id']);
    }

    public function testScheduleClosedActivityNotVisible(): void
    {
        // signup_enabled=0 → 仓储不返回（关闭后观众不可见）。
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('signup_enabled' => 0)));

        $this->assertSame(array(), $this->service()->schedule(null, null, 0));
    }

    // ---- 前台报名人数口径 = 基数 + 报名数 ----

    public function testRegisterCountFromValidSignupsOnly(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('front_base_count' => 800)));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 12, 'status' => 1));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 13, 'status' => 0)); // 已取消不计

        $days = $this->service()->schedule(null, null, 0);
        $activity = $days[0]['activities'][0];

        $this->assertSame(800, $activity['frontBaseCount']);
        $this->assertSame(2, $activity['registerCount']);
        // 前台显示报名人数 = 基数 + 报名数（前端 frontSignupCount 求和口径）。
        $this->assertSame(802, $activity['frontBaseCount'] + $activity['registerCount']);
    }

    // ---- user_signup_status 派生（三层状态独立） ----

    public function testGuestAlwaysNotSigned(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30'));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $days = $this->service()->schedule(null, null, 0); // 游客 userId=0

        $this->assertSame('not_signed', $days[0]['activities'][0]['userSignupStatus']);
    }

    public function testSignedAndOngoingIsSigned(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('live_status' => 'living')));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $days = $this->service()->schedule(null, null, 11);

        $this->assertSame('signed', $days[0]['activities'][0]['userSignupStatus']);
    }

    public function testSignedAndEndedIsEnded(): void
    {
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('live_status' => 'ended')));
        $this->repo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $days = $this->service()->schedule(null, null, 11);

        $this->assertSame('ended', $days[0]['activities'][0]['userSignupStatus']);
    }

    public function testEndedButNotSignedStaysNotSigned(): void
    {
        // 活动直播已结束，但当前用户未报名 → not_signed（不会误进我的日程）。
        $this->repo->seedActivity($this->activityRow(1, '2026-08-18', '09:30', array('live_status' => 'ended')));

        $days = $this->service()->schedule(null, null, 11);

        $this->assertSame('not_signed', $days[0]['activities'][0]['userSignupStatus']);
    }
}
