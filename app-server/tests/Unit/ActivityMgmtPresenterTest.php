<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Activity\ActivityMgmtPresenter;
use PHPUnit\Framework\TestCase;

final class ActivityMgmtPresenterTest extends TestCase
{
    // ---- ownerOption ----

    public function testOwnerOptionWithCompanyAndTitle(): void
    {
        $option = ActivityMgmtPresenter::ownerOption(array(
            'user_id'      => 11,
            'real_name'    => '张未来',
            'organization' => '组委会',
            'position'     => '活动负责人',
        ));

        $this->assertSame('11', $option['id']);
        $this->assertSame(array('zh' => '张未来', 'en' => ''), $option['name']);
        $this->assertSame(array('zh' => '组委会', 'en' => ''), $option['company']);
        $this->assertSame(array('zh' => '活动负责人', 'en' => ''), $option['title']);
    }

    public function testOwnerOptionOmitsEmptyCompanyAndTitle(): void
    {
        $option = ActivityMgmtPresenter::ownerOption(array(
            'user_id'      => 12,
            'real_name'    => '李运营',
            'organization' => null,
            'position'     => '',
        ));

        $this->assertSame('12', $option['id']);
        $this->assertArrayNotHasKey('company', $option);
        $this->assertArrayNotHasKey('title', $option);
    }

    // ---- editableActivity ----

    public function testEditableActivityMapsAllFields(): void
    {
        $row = array(
            'activity_id'      => 7,
            'cover_image'      => 'https://cdn/x.png',
            'stage_id'         => 3,
            'title'            => array('zh' => '开幕式', 'en' => 'Opening'),
            'activity_date'    => '2026-08-29',
            'start_time'       => '09:00',
            'end_time'         => '10:30',
            'location'         => array('zh' => 'A 区', 'en' => 'Hall A'),
            'capacity'         => 200,
            'front_base_count' => 800,
            'intro'            => array('zh' => '介绍', 'en' => 'Intro'),
            'can_live'         => 1,
            'live_room_id'     => 'pl-room-001',
            'replay_enabled'   => 0,
            'replay_url'       => '',
        );

        $editable = ActivityMgmtPresenter::editableActivity($row, array(11, 12));

        $this->assertSame('7', $editable['id']);
        $this->assertSame('https://cdn/x.png', $editable['cover']);
        $this->assertSame('3', $editable['stageId']);
        $this->assertSame(array('zh' => '开幕式', 'en' => 'Opening'), $editable['name']);
        $this->assertSame(array('11', '12'), $editable['ownerIds']);
        $this->assertSame('2026-08-29', $editable['date']);
        $this->assertSame(200, $editable['capacity']);
        $this->assertSame(800, $editable['frontBaseCount']);
        $this->assertTrue($editable['liveEnabled']);
        $this->assertSame('pl-room-001', $editable['liveRoomId']);
        $this->assertFalse($editable['replayEnabled']);
        $this->assertSame('', $editable['replayUrl']);
    }

    public function testEditableActivityEmptyStageIsEmptyString(): void
    {
        $editable = ActivityMgmtPresenter::editableActivity(
            array('activity_id' => 1, 'title' => array('zh' => 'A'), 'stage_id' => null),
            array(),
        );

        $this->assertSame('', $editable['stageId']);
        $this->assertSame(array(), $editable['ownerIds']);
    }

    // ---- managedSpeaker ----

    public function testManagedSpeakerFullFields(): void
    {
        $speaker = ActivityMgmtPresenter::managedSpeaker(array(
            'speaker_id'  => 5,
            'name'        => array('zh' => '张伟', 'en' => 'Zhang Wei'),
            'avatar'      => 'https://cdn/a.png',
            'company'     => array('zh' => '清华', 'en' => 'THU'),
            'title'       => array('zh' => '教授', 'en' => 'Professor'),
            'phone'       => '13800138001',
            'email'       => 'z@e.com',
            'topic'       => array('zh' => '主题', 'en' => 'Topic'),
            'bio'         => array('zh' => '简介', 'en' => 'Bio'),
            'sort_weight' => 2,
        ));

        $this->assertSame('5', $speaker['id']);
        $this->assertSame('13800138001', $speaker['phone']);
        $this->assertSame('z@e.com', $speaker['email']);
        $this->assertSame(array('zh' => '主题', 'en' => 'Topic'), $speaker['topic']);
        $this->assertSame(2, $speaker['sortWeight']);
    }

    public function testManagedSpeakerOmitsEmptyOptionalFields(): void
    {
        $speaker = ActivityMgmtPresenter::managedSpeaker(array(
            'speaker_id'  => 6,
            'name'        => array('zh' => '陈刚'),
            'company'     => array('zh' => 'AI 研究院'),
            'title'       => array('zh' => '院长'),
            'phone'       => '',
            'email'       => '',
            'topic'       => array('zh' => '', 'en' => ''),
            'bio'         => null,
            'sort_weight' => 4,
        ));

        $this->assertArrayNotHasKey('phone', $speaker);
        $this->assertArrayNotHasKey('email', $speaker);
        $this->assertArrayNotHasKey('topic', $speaker);
        $this->assertArrayNotHasKey('bio', $speaker);
        $this->assertSame('', $speaker['avatar']);
    }

    // ---- managedAgenda ----

    public function testManagedAgendaFullFields(): void
    {
        $agenda = ActivityMgmtPresenter::managedAgenda(array(
            'agenda_id'   => 1,
            'category_id' => 4,
            'title'       => array('zh' => '开幕致辞', 'en' => 'Opening'),
            'start_time'  => '09:00',
            'end_time'    => '09:20',
            'speaker_ids' => array(4, 1),
            'description' => array('zh' => '描述', 'en' => 'Desc'),
            'bp_url'      => 'https://x/bp.pdf',
        ));

        $this->assertSame('1', $agenda['id']);
        $this->assertSame('4', $agenda['categoryId']);
        $this->assertSame('09:00', $agenda['startTime']);
        $this->assertSame('09:20', $agenda['endTime']);
        $this->assertSame(array('4', '1'), $agenda['speakerIds']);
        $this->assertSame('https://x/bp.pdf', $agenda['bpUrl']);
    }

    public function testManagedAgendaOmitsEmptyOptionalAndDecodesJsonSpeakerIds(): void
    {
        $agenda = ActivityMgmtPresenter::managedAgenda(array(
            'agenda_id'   => 5,
            'category_id' => null,
            'title'       => array('zh' => '活动结束'),
            'start_time'  => '10:30',
            'end_time'    => '',
            'speaker_ids' => '[2,3]', // 历史 JSON 串兼容
            'description' => array('zh' => '', 'en' => ''),
            'bp_url'      => '',
        ));

        $this->assertSame('', $agenda['categoryId']);
        $this->assertArrayNotHasKey('endTime', $agenda);
        $this->assertArrayNotHasKey('description', $agenda);
        $this->assertArrayNotHasKey('bpUrl', $agenda);
        $this->assertSame(array('2', '3'), $agenda['speakerIds']);
    }
}
