<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\ActivityDetailService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class ActivityDetailServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryActivityRepository();
    }

    private function service(): ActivityDetailService
    {
        return new ActivityDetailService($this->repo);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function activityRow(int $id, array $overrides = array()): array
    {
        return array_merge(array(
            'activity_id'      => $id,
            'title'            => array('zh' => "活动{$id}", 'en' => "Activity {$id}"),
            'intro'            => array('zh' => '活动介绍', 'en' => 'Intro'),
            'cover_image'      => 'https://example.com/cover.jpg',
            'activity_date'    => '2026-08-18',
            'start_time'       => '09:30',
            'end_time'         => '11:00',
            'location'         => array('zh' => '北京', 'en' => 'Beijing'),
            'stage_id'         => 1,
            'signup_status'    => 'open',
            'live_status'      => 'not_started',
            'live_room_id'     => 'pl-room-001',
            'can_live'         => 1,
            'replay_enabled'   => 0,
            'replay_url'       => null,
            'front_base_count' => 100,
            'signup_enabled'   => 1,
        ), $overrides);
    }

    // ---- 不存在 / 非法 id / 已关闭 → 404，且不累计 PV ----

    public function testNotFoundWhenActivityMissing(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service()->detail('999', 0);
    }

    public function testInvalidIdThrowsNotFoundAndNoPv(): void
    {
        $this->repo->seedActivity($this->activityRow(1));

        try {
            $this->service()->detail('abc', 0);
            $this->fail('应抛出 404');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }
        // 非法 id 不命中任何活动，不累计 PV。
        $this->assertSame(0, $this->repo->viewCountOf(1));
    }

    public function testClosedActivityNotFound(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('signup_enabled' => 0)));

        try {
            $this->service()->detail('1', 0);
            $this->fail('已关闭活动应 404');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }
        $this->assertSame(0, $this->repo->viewCountOf(1));
    }

    // ---- PV 累计（进入详情即 +1） ----

    public function testViewCountIncrementsOnEntry(): void
    {
        $this->repo->seedActivity($this->activityRow(1));

        $this->service()->detail('1', 0);
        $this->service()->detail('1', 0);

        $this->assertSame(2, $this->repo->viewCountOf(1));
    }

    // ---- 基础字段 + 详情专属字段 ----

    public function testDetailShapeAndBaseFields(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('front_base_count' => 800)));
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $detail = $this->service()->detail('1', 0);

        $this->assertSame('1', $detail['id']);
        $this->assertSame(array('zh' => '活动1', 'en' => 'Activity 1'), $detail['title']);
        $this->assertSame(array('zh' => '北京', 'en' => 'Beijing'), $detail['location']);
        // 详情封面恒为 string。
        $this->assertSame('https://example.com/cover.jpg', $detail['coverImage']);
        $this->assertSame(array('zh' => '活动介绍', 'en' => 'Intro'), $detail['intro']);
        // 直播房间号透传。
        $this->assertSame('pl-room-001', $detail['liveRoomId']);
        // 前台报名人数口径 = 基数 + 报名数。
        $this->assertSame(800, $detail['frontBaseCount']);
        $this->assertSame(1, $detail['registerCount']);
        // 详情集合键齐备。
        $this->assertArrayHasKey('agendaCategories', $detail);
        $this->assertArrayHasKey('agenda', $detail);
        $this->assertArrayHasKey('speakers', $detail);
        $this->assertArrayHasKey('audiences', $detail);
    }

    public function testCoverImageFallsBackToEmptyString(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('cover_image' => null)));

        $detail = $this->service()->detail('1', 0);

        $this->assertSame('', $detail['coverImage']);
    }

    // ---- user_signup_status 派生（三层状态独立） ----

    public function testGuestUserSignupStatusNotSigned(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $detail = $this->service()->detail('1', 0); // 游客

        $this->assertSame('not_signed', $detail['userSignupStatus']);
    }

    public function testSignedOngoingIsSigned(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('live_status' => 'living')));
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $detail = $this->service()->detail('1', 11);

        $this->assertSame('signed', $detail['userSignupStatus']);
    }

    public function testSignedEndedIsEnded(): void
    {
        $this->repo->seedActivity($this->activityRow(1, array('live_status' => 'ended')));
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 11, 'status' => 1));

        $detail = $this->service()->detail('1', 11);

        $this->assertSame('ended', $detail['userSignupStatus']);
    }

    // ---- 议程分类 / 议程 / 嘉宾（归属 + 排序） ----

    public function testAgendaCategoriesSpeakersAgendaComposed(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        $this->repo->seedAgendaCategory(array('category_id' => 2, 'name' => array('zh' => '圆桌', 'en' => 'Panel'), 'sort_order' => 2, 'enabled' => 1));
        $this->repo->seedAgendaCategory(array('category_id' => 1, 'name' => array('zh' => '演讲', 'en' => 'Keynote'), 'sort_order' => 1, 'enabled' => 1));
        $this->repo->seedAgendaCategory(array('category_id' => 3, 'name' => array('zh' => '停用', 'en' => 'Off'), 'sort_order' => 3, 'enabled' => 0));

        // 嘉宾：归属本活动按 sort_weight 升序，另一活动嘉宾不混入。
        $this->repo->seedSpeaker(array('speaker_id' => 5, 'activity_id' => 1, 'name' => array('zh' => '乙'), 'sort_weight' => 2, 'is_guest_card' => 0));
        $this->repo->seedSpeaker(array('speaker_id' => 4, 'activity_id' => 1, 'name' => array('zh' => '甲'), 'sort_weight' => 1, 'is_guest_card' => 1));
        $this->repo->seedSpeaker(array('speaker_id' => 9, 'activity_id' => 2, 'name' => array('zh' => '别的活动'), 'sort_weight' => 1));

        // 议程：归属本活动按 start_time 升序。
        $this->repo->seedAgenda(array('agenda_id' => 7, 'activity_id' => 1, 'category_id' => 2, 'title' => array('zh' => '下半场'), 'start_time' => '10:20', 'speaker_ids' => array(4, 5)));
        $this->repo->seedAgenda(array('agenda_id' => 6, 'activity_id' => 1, 'category_id' => 1, 'title' => array('zh' => '上半场'), 'start_time' => '09:30', 'speaker_ids' => array(4)));

        $detail = $this->service()->detail('1', 0);

        // 议程分类：仅启用，按排序。
        $this->assertCount(2, $detail['agendaCategories']);
        $this->assertSame('1', $detail['agendaCategories'][0]['id']);
        $this->assertSame('2', $detail['agendaCategories'][1]['id']);

        // 嘉宾：仅本活动，按 sort_weight。
        $this->assertCount(2, $detail['speakers']);
        $this->assertSame('4', $detail['speakers'][0]['id']);
        $this->assertTrue($detail['speakers'][0]['isGuestCard']);
        $this->assertSame('5', $detail['speakers'][1]['id']);

        // 议程：按 start_time，speakerIds 归一为 string[]。
        $this->assertCount(2, $detail['agenda']);
        $this->assertSame('6', $detail['agenda'][0]['id']);
        $this->assertSame(array('4'), $detail['agenda'][0]['speakerIds']);
        $this->assertSame(array('4', '5'), $detail['agenda'][1]['speakerIds']);
    }

    // ---- 报名观众：仅已填姓名 + 字段派生 ----

    public function testAudiencesOnlyNamedUsers(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        // 用户 11：账号有姓名 → 入列。
        $this->repo->seedUser(array('user_id' => 11, 'real_name' => '赵雷', 'organization' => '某创业公司', 'position' => 'CEO', 'effective_role_code' => 'audience', 'identity_tags' => array('entrepreneur'), 'email' => 'zhaolei@example.com', 'bio' => '希望交流 AI 应用'));
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 11, 'status' => 1, 'created_at' => '2026-08-01 09:00:00'));
        // 用户 12：账号与报名表单都无姓名 → 过滤。
        $this->repo->seedUser(array('user_id' => 12, 'effective_role_code' => 'audience'));
        $this->repo->seedSignup(array('signup_id' => 2, 'activity_id' => 1, 'user_id' => 12, 'status' => 1, 'created_at' => '2026-08-01 09:05:00'));
        // 已取消报名（status=0）→ 不入列。
        $this->repo->seedUser(array('user_id' => 13, 'real_name' => '取消者'));
        $this->repo->seedSignup(array('signup_id' => 3, 'activity_id' => 1, 'user_id' => 13, 'status' => 0, 'created_at' => '2026-08-01 09:06:00'));

        $detail = $this->service()->detail('1', 0);

        $this->assertCount(1, $detail['audiences']);
        $audience = $detail['audiences'][0];
        $this->assertSame('11', $audience['userId']);
        $this->assertSame('赵雷', $audience['name']);
        $this->assertSame(array('zh' => '某创业公司', 'en' => ''), $audience['company']);
        $this->assertSame(array('zh' => 'CEO', 'en' => ''), $audience['title']);
        $this->assertFalse($audience['isGuest']);
        // 身份徽标（主身份）。
        $this->assertSame(array('code' => 'entrepreneur', 'label' => array('zh' => '创业者', 'en' => 'Entrepreneur')), $audience['identity']);
        // intro 取账号简介。
        $this->assertSame(array('zh' => '希望交流 AI 应用', 'en' => ''), $audience['intro']);
        // email 脱敏（不回显明文）。
        $this->assertArrayHasKey('email', $audience);
        $this->assertNotSame('zhaolei@example.com', $audience['email']);
        $this->assertStringContainsString('***', $audience['email']);
    }

    public function testAudienceSignupFormOverridesAccountAndGuestRole(): void
    {
        $this->repo->seedActivity($this->activityRow(1));
        // 嘉宾角色 + 报名表单姓名/单位覆盖账号资料；无邮箱 → 不输出 email、不输出 identity（无标签）。
        $this->repo->seedUser(array('user_id' => 21, 'real_name' => '账号名', 'organization' => '账号公司', 'effective_role_code' => 'guest'));
        $this->repo->seedSignup(array('signup_id' => 1, 'activity_id' => 1, 'user_id' => 21, 'status' => 1, 'name' => '表单名', 'company' => '表单公司'));

        $detail = $this->service()->detail('1', 0);

        $this->assertCount(1, $detail['audiences']);
        $audience = $detail['audiences'][0];
        // 报名表单优先。
        $this->assertSame('表单名', $audience['name']);
        $this->assertSame(array('zh' => '表单公司', 'en' => ''), $audience['company']);
        // 嘉宾角色 → 点卡进 audience-card。
        $this->assertTrue($audience['isGuest']);
        // 无邮箱 → 仅可提交交流意向（不输出 email 键）。
        $this->assertArrayNotHasKey('email', $audience);
        // 无身份标签 → 不输出 identity 键。
        $this->assertArrayNotHasKey('identity', $audience);
        // 无简介 → 不输出 intro 键。
        $this->assertArrayNotHasKey('intro', $audience);
    }

    public function testEmptyAudiencesWhenNoSignups(): void
    {
        $this->repo->seedActivity($this->activityRow(1));

        $detail = $this->service()->detail('1', 0);

        $this->assertSame(array(), $detail['audiences']);
    }
}
