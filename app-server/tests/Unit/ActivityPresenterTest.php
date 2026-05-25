<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Activity\ActivityPresenter;
use PHPUnit\Framework\TestCase;

final class ActivityPresenterTest extends TestCase
{
    public function testStageShape(): void
    {
        $stage = ActivityPresenter::stage(array(
            'stage_id'   => 7,
            'name'       => array('zh' => '主论坛', 'en' => 'Main Forum'),
            'sort_order' => 3,
            'enabled'    => 1,
        ));

        $this->assertSame('7', $stage['id']);
        $this->assertSame(array('zh' => '主论坛', 'en' => 'Main Forum'), $stage['name']);
        $this->assertSame(3, $stage['sortOrder']);
        $this->assertTrue($stage['enabled']);
    }

    public function testActivityPreservesLangTextAndCasts(): void
    {
        $activity = ActivityPresenter::activity(array(
            'activity_id'      => 42,
            'title'            => array('zh' => '开幕式', 'en' => 'Opening'),
            'activity_date'    => '2026-08-18',
            'start_time'       => '09:30',
            'end_time'         => '11:00',
            'location'         => array('zh' => '北京', 'en' => 'Beijing'),
            'stage_id'         => 1,
            'signup_status'    => 'open',
            'live_status'      => 'living',
            'can_live'         => 1,
            'replay_enabled'   => 0,
            'front_base_count' => 800,
            'cover_image'      => 'https://example.com/c.jpg',
            'live_room_id'     => 'pl-room-001',
            'replay_url'       => null,
        ), 126, 'not_signed');

        // 多语言保留 {zh,en}（不降维）。
        $this->assertSame(array('zh' => '开幕式', 'en' => 'Opening'), $activity['title']);
        $this->assertSame(array('zh' => '北京', 'en' => 'Beijing'), $activity['location']);
        $this->assertSame('42', $activity['id']);
        $this->assertSame('1', $activity['stageId']);
        $this->assertSame('open', $activity['signupStatus']);
        $this->assertSame('not_signed', $activity['userSignupStatus']);
        $this->assertSame('living', $activity['liveStatus']);
        $this->assertTrue($activity['canLive']);
        $this->assertFalse($activity['replayEnabled']);
        $this->assertSame(800, $activity['frontBaseCount']);
        $this->assertSame(126, $activity['registerCount']);
        // 有值的可选字段输出。
        $this->assertSame('https://example.com/c.jpg', $activity['coverImage']);
        $this->assertSame('pl-room-001', $activity['liveRoomId']);
        // 空值可选字段不输出该键（replay_url=null）。
        $this->assertArrayNotHasKey('replayUrl', $activity);
    }

    public function testActivityOmitsEmptyOptionalFields(): void
    {
        $activity = ActivityPresenter::activity(array(
            'activity_id'      => 4,
            'title'            => array('zh' => '晚宴', 'en' => 'Dinner'),
            'activity_date'    => '2026-08-19',
            'start_time'       => '18:30',
            'end_time'         => '21:00',
            'location'         => array('zh' => '宴会厅', 'en' => 'Banquet Hall'),
            'stage_id'         => null,
            'signup_status'    => 'full',
            'live_status'      => 'not_started',
            'can_live'         => 0,
            'replay_enabled'   => 0,
            'front_base_count' => 120,
            // cover_image / live_room_id / replay_url 全缺省。
        ), 200, 'not_signed');

        $this->assertArrayNotHasKey('coverImage', $activity);
        $this->assertArrayNotHasKey('liveRoomId', $activity);
        $this->assertArrayNotHasKey('replayUrl', $activity);
        // stage_id 为 null → stageId 空串（前端必填 string）。
        $this->assertSame('', $activity['stageId']);
        $this->assertFalse($activity['canLive']);
    }

    // ---- agendaCategory ----

    public function testAgendaCategoryShape(): void
    {
        $category = ActivityPresenter::agendaCategory(array(
            'category_id' => 3,
            'name'        => array('zh' => '演讲', 'en' => 'Keynote'),
            'sort_order'  => 1,
            'enabled'     => 1,
        ));

        $this->assertSame('3', $category['id']);
        $this->assertSame(array('zh' => '演讲', 'en' => 'Keynote'), $category['name']);
        $this->assertSame(1, $category['sortOrder']);
        $this->assertTrue($category['enabled']);
    }

    // ---- speaker ----

    public function testSpeakerShapeWithBio(): void
    {
        $speaker = ActivityPresenter::speaker(array(
            'speaker_id'    => 1,
            'name'          => array('zh' => '张未来', 'en' => 'Zhang Future'),
            'avatar'        => 'https://example.com/a.jpg',
            'company'       => array('zh' => '某集团', 'en' => 'A Group'),
            'title'         => array('zh' => '董事长', 'en' => 'Chairman'),
            'bio'           => array('zh' => '深耕硬科技。', 'en' => 'Deep tech.'),
            'sort_weight'   => 1,
            'is_guest_card' => 1,
        ));

        $this->assertSame('1', $speaker['id']);
        $this->assertSame(array('zh' => '张未来', 'en' => 'Zhang Future'), $speaker['name']);
        $this->assertSame('https://example.com/a.jpg', $speaker['avatar']);
        $this->assertSame(1, $speaker['sortWeight']);
        $this->assertTrue($speaker['isGuestCard']);
        $this->assertSame(array('zh' => '深耕硬科技。', 'en' => 'Deep tech.'), $speaker['bio']);
    }

    public function testSpeakerOmitsEmptyBioAndDefaultsAvatar(): void
    {
        $speaker = ActivityPresenter::speaker(array(
            'speaker_id' => 2,
            'name'       => array('zh' => '李远见', 'en' => 'Li Vision'),
            'company'    => array('zh' => '远见资本', 'en' => 'Vision Capital'),
            'title'      => array('zh' => '合伙人', 'en' => 'Partner'),
            'sort_weight' => 2,
            // 无 avatar / bio / is_guest_card。
        ));

        $this->assertSame('', $speaker['avatar']);
        $this->assertFalse($speaker['isGuestCard']);
        $this->assertArrayNotHasKey('bio', $speaker);
    }

    // ---- agenda ----

    public function testAgendaShapeWithOptionalFields(): void
    {
        $agenda = ActivityPresenter::agenda(array(
            'agenda_id'   => 1,
            'category_id' => 2,
            'title'       => array('zh' => '主旨演讲', 'en' => 'Keynote'),
            'start_time'  => '09:30',
            'end_time'    => '10:10',
            'speaker_ids' => array(1, 3),
            'description' => array('zh' => '宏观视角', 'en' => 'Macro view'),
            'bp_url'      => 'https://example.com/bp.pdf',
        ));

        $this->assertSame('1', $agenda['id']);
        $this->assertSame('2', $agenda['categoryId']);
        $this->assertSame('09:30', $agenda['startTime']);
        $this->assertSame(array('1', '3'), $agenda['speakerIds']);
        $this->assertSame(array('zh' => '宏观视角', 'en' => 'Macro view'), $agenda['description']);
        $this->assertSame('https://example.com/bp.pdf', $agenda['bpUrl']);
    }

    public function testAgendaOmitsEmptyOptionalsAndDecodesJsonSpeakerIds(): void
    {
        $agenda = ActivityPresenter::agenda(array(
            'agenda_id'   => 2,
            'category_id' => null,
            'title'       => array('zh' => '圆桌', 'en' => 'Panel'),
            'start_time'  => '10:20',
            'end_time'    => '11:00',
            'speaker_ids' => '[4,5]', // 历史 JSON 字符串形态。
            // 无 description / bp_url。
        ));

        $this->assertSame('', $agenda['categoryId']);
        $this->assertSame(array('4', '5'), $agenda['speakerIds']);
        $this->assertArrayNotHasKey('description', $agenda);
        $this->assertArrayNotHasKey('bpUrl', $agenda);
    }

    // ---- audience（仅已填姓名返回，email 脱敏） ----

    public function testAudienceReturnsNullWhenNoName(): void
    {
        $audience = ActivityPresenter::audience(array(
            'user_id'             => 9,
            'signup_name'         => null,
            'real_name'           => '',
            'effective_role_code' => 'audience',
        ));

        $this->assertNull($audience);
    }

    public function testAudienceMasksEmailAndDerivesGuest(): void
    {
        $audience = ActivityPresenter::audience(array(
            'user_id'             => 11,
            'signup_name'         => null,
            'real_name'           => '陈嘉宾',
            'avatar_url'          => 'https://example.com/u.jpg',
            'organization'        => '某独角兽',
            'position'            => 'CEO',
            'email'               => 'chen@example.com',
            'effective_role_code' => 'guest',
            'identity_tags'       => array('media'),
        ));

        $this->assertNotNull($audience);
        $this->assertSame('11', $audience['userId']);
        $this->assertSame('陈嘉宾', $audience['name']);
        $this->assertTrue($audience['isGuest']);
        $this->assertSame(array('zh' => '某独角兽', 'en' => ''), $audience['company']);
        $this->assertSame(array('code' => 'media', 'label' => array('zh' => '媒体', 'en' => 'Media')), $audience['identity']);
        $this->assertNotSame('chen@example.com', $audience['email']);
        $this->assertStringContainsString('@example.com', $audience['email']);
    }

    // ---- detail（活动卡片基础 + 详情专属） ----

    public function testDetailMergesBaseAndDetailFields(): void
    {
        $detail = ActivityPresenter::detail(
            array(
                'activity_id'      => 42,
                'title'            => array('zh' => '开幕式', 'en' => 'Opening'),
                'intro'            => array('zh' => '介绍', 'en' => 'Intro'),
                'cover_image'      => 'https://example.com/c.jpg',
                'activity_date'    => '2026-08-18',
                'start_time'       => '09:30',
                'end_time'         => '11:00',
                'location'         => array('zh' => '北京', 'en' => 'Beijing'),
                'stage_id'         => 1,
                'signup_status'    => 'open',
                'live_status'      => 'not_started',
                'can_live'         => 1,
                'replay_enabled'   => 0,
                'front_base_count' => 800,
            ),
            12,
            'not_signed',
            array(array('id' => '1')),
            array(array('id' => 'a1')),
            array(array('id' => 's1')),
            array(array('userId' => 'u1')),
        );

        // 活动卡片基础字段。
        $this->assertSame('42', $detail['id']);
        $this->assertSame(12, $detail['registerCount']);
        $this->assertSame('not_signed', $detail['userSignupStatus']);
        // 详情专属字段。
        $this->assertSame('https://example.com/c.jpg', $detail['coverImage']);
        $this->assertSame(array('zh' => '介绍', 'en' => 'Intro'), $detail['intro']);
        $this->assertSame(array(array('id' => '1')), $detail['agendaCategories']);
        $this->assertSame(array(array('id' => 'a1')), $detail['agenda']);
        $this->assertSame(array(array('id' => 's1')), $detail['speakers']);
        $this->assertSame(array(array('userId' => 'u1')), $detail['audiences']);
    }
}
