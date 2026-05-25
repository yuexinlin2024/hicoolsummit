<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\ActivityEditService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class ActivityEditServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    private ActivityEditService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryActivityRepository();
        $this->service = new ActivityEditService($this->repo);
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
            'intro'            => array('zh' => '介绍', 'en' => 'Intro'),
            'cover_image'      => null,
            'stage_id'         => 1,
            'activity_date'    => '2026-08-18',
            'start_time'       => '09:00',
            'end_time'         => '10:30',
            'location'         => array('zh' => 'A 区', 'en' => 'Hall A'),
            'capacity'         => 200,
            'front_base_count' => 100,
            'can_live'         => 1,
            'live_room_id'     => 'pl-1',
            'replay_enabled'   => 0,
            'replay_url'       => '',
            'signup_enabled'   => 1,
        ), $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = array()): array
    {
        return array_merge(array(
            'cover'          => '',
            'stageId'        => '2',
            'name'           => '新活动',
            'ownerIds'       => array('11'),
            'date'           => '2026-09-01',
            'startTime'      => '14:00',
            'endTime'        => '15:00',
            'location'       => '主会场',
            'capacity'       => 300,
            'frontBaseCount' => 500,
            'intro'          => '活动介绍',
            'liveEnabled'    => true,
            'liveRoomId'     => 'pl-9',
            'replayEnabled'  => false,
            'replayUrl'      => '',
        ), $overrides);
    }

    // ---- ownerOptions ----

    public function testOwnerOptions(): void
    {
        $this->repo->seedOwnerCandidate(array('user_id' => 11, 'real_name' => '张未来', 'organization' => '组委会', 'position' => '负责人'));
        $this->repo->seedOwnerCandidate(array('user_id' => 12, 'real_name' => '李运营', 'organization' => null, 'position' => null));

        $options = $this->service->ownerOptions();

        $this->assertCount(2, $options);
        $this->assertSame('11', $options[0]['id']);
        $this->assertSame(array('zh' => '张未来', 'en' => ''), $options[0]['name']);
        $this->assertArrayNotHasKey('company', $options[1]);
    }

    // ---- editableActivity ----

    public function testEditableActivityEmptyIdReturnsBlankTemplate(): void
    {
        $editable = $this->service->editableActivity('', 11);

        $this->assertSame('', $editable['id']);
        $this->assertSame(array(), $editable['ownerIds']);
        $this->assertSame(array('zh' => '', 'en' => ''), $editable['name']);
        $this->assertFalse($editable['liveEnabled']);
    }

    public function testEditableActivityOwnedReturnsRowWithOwnerIds(): void
    {
        $this->repo->seedActivity($this->activityRow(7));
        $this->repo->seedActivityOwner(7, 11);
        $this->repo->seedActivityOwner(7, 12);

        $editable = $this->service->editableActivity('7', 11);

        $this->assertSame('7', $editable['id']);
        $this->assertSame('1', $editable['stageId']);
        $this->assertSame(array('11', '12'), $editable['ownerIds']);
        $this->assertTrue($editable['liveEnabled']);
    }

    public function testEditableActivityNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedActivity($this->activityRow(7));
        $this->repo->seedActivityOwner(7, 22);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->editableActivity('7', 11);
    }

    // ---- saveActivity: create ----

    public function testSaveActivityCreatesNewAndAssignsOwners(): void
    {
        $result = $this->service->saveActivity('', $this->input(array('ownerIds' => array('11', '12'))), 11);

        $newId = (int) $result['id'];
        $this->assertGreaterThan(0, $newId);
        // 新活动负责人已写入。
        $this->assertSame(array(11, 12), $this->repo->listActivityOwnerIds($newId));
        // 创建者随后可读回（归属校验通过）。
        $owned = $this->repo->findOwnedActivity($newId, 11);
        $this->assertNotNull($owned);
        $this->assertSame(array('zh' => '新活动', 'en' => ''), $owned['title']);
        $this->assertSame(2, (int) $owned['stage_id']);
        $this->assertSame(1, (int) $owned['can_live']);
        // 默认开启（signup_enabled 不受编辑影响）。
        $this->assertSame(1, (int) $owned['signup_enabled']);
    }

    // ---- saveActivity: update ----

    public function testSaveActivityUpdatesOwnedAndResetsOwners(): void
    {
        $this->repo->seedActivity($this->activityRow(7, array('signup_enabled' => 0)));
        $this->repo->seedActivityOwner(7, 11);

        $result = $this->service->saveActivity('7', $this->input(array('name' => '改名', 'ownerIds' => array('11', '13'))), 11);

        $this->assertSame('7', $result['id']);
        $owned = $this->repo->findOwnedActivity(7, 11);
        $this->assertNotNull($owned);
        $this->assertSame(array('zh' => '改名', 'en' => ''), $owned['title']);
        // signup_enabled 不被编辑重置（仍关闭）。
        $this->assertSame(0, (int) $owned['signup_enabled']);
        // 负责人被重置为新集合。
        $this->assertSame(array(11, 13), $this->repo->listActivityOwnerIds(7));
    }

    public function testSaveActivityNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedActivity($this->activityRow(7));
        $this->repo->seedActivityOwner(7, 22);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->saveActivity('7', $this->input(), 11);
    }

    public function testSaveActivityEmptyOwnersThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveActivity('', $this->input(array('ownerIds' => array())), 11);
    }

    public function testSaveActivityEmptyNameThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveActivity('', $this->input(array('name' => '   ')), 11);
    }

    public function testSaveActivityGuestThrowsUnauthorized(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::UNAUTHORIZED);
        $this->service->saveActivity('', $this->input(), 0);
    }

    // ---- toggleOpen ----

    public function testToggleOpenOwned(): void
    {
        $this->repo->seedActivity($this->activityRow(7, array('signup_enabled' => 1)));
        $this->repo->seedActivityOwner(7, 11);

        $result = $this->service->toggleOpen('7', false, 11);

        $this->assertFalse($result['open']);
        $owned = $this->repo->findOwnedActivity(7, 11);
        $this->assertSame(0, (int) $owned['signup_enabled']);
    }

    public function testToggleOpenNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedActivity($this->activityRow(7));
        $this->repo->seedActivityOwner(7, 22);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->toggleOpen('7', true, 11);
    }
}
