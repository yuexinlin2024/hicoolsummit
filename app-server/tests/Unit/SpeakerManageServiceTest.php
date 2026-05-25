<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\SpeakerManageService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class SpeakerManageServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    private SpeakerManageService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryActivityRepository();
        $this->service = new SpeakerManageService($this->repo);

        // 活动 7 归用户 11 负责；活动 8 归用户 22 负责。
        $this->repo->seedActivity(array('activity_id' => 7, 'title' => array('zh' => '活动7'), 'signup_enabled' => 1));
        $this->repo->seedActivity(array('activity_id' => 8, 'title' => array('zh' => '活动8'), 'signup_enabled' => 1));
        $this->repo->seedActivityOwner(7, 11);
        $this->repo->seedActivityOwner(8, 22);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = array()): array
    {
        return array_merge(array(
            'avatar'     => '',
            'name'       => '新嘉宾',
            'company'    => '某公司',
            'title'      => 'CTO',
            'phone'      => '13800138000',
            'email'      => 'g@e.com',
            'topic'      => '主题',
            'bio'        => '简介',
            'sortWeight' => 3,
        ), $overrides);
    }

    // ---- list ----

    public function testListOwnedSortedBySortWeight(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 2, 'activity_id' => 7, 'name' => array('zh' => '乙'), 'sort_weight' => 2));
        $this->repo->seedSpeaker(array('speaker_id' => 1, 'activity_id' => 7, 'name' => array('zh' => '甲'), 'sort_weight' => 1));

        $list = $this->service->list('7', 11);

        $this->assertCount(2, $list);
        $this->assertSame('1', $list[0]['id']);
        $this->assertSame('2', $list[1]['id']);
    }

    public function testListNotOwnedReturnsEmpty(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 9, 'activity_id' => 8, 'name' => array('zh' => '别的')));

        $this->assertSame(array(), $this->service->list('8', 11));
    }

    public function testListDefaultsToFirstOwnedActivity(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 1, 'activity_id' => 7, 'name' => array('zh' => '甲'), 'sort_weight' => 1));

        $list = $this->service->list('', 11);

        $this->assertCount(1, $list);
        $this->assertSame('1', $list[0]['id']);
    }

    // ---- editable ----

    public function testEditableOwnedSpeaker(): void
    {
        $this->repo->seedSpeaker(array(
            'speaker_id' => 5, 'activity_id' => 7,
            'name' => array('zh' => '张伟', 'en' => 'Zhang'), 'sort_weight' => 1,
        ));

        $editable = $this->service->editable('5', 11);

        $this->assertSame('5', $editable['id']);
        $this->assertSame(array('zh' => '张伟', 'en' => 'Zhang'), $editable['name']);
    }

    public function testEditableMissingSpeakerThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->editable('999', 11);
    }

    public function testEditableNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 9, 'activity_id' => 8, 'name' => array('zh' => '别的')));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->editable('9', 11);
    }

    // ---- create ----

    public function testCreateOwned(): void
    {
        $result = $this->service->create('7', $this->input(), 11);

        $newId = (int) $result['id'];
        $this->assertGreaterThan(0, $newId);
        $row = $this->repo->findSpeaker($newId);
        $this->assertNotNull($row);
        $this->assertSame(7, (int) $row['activity_id']);
        $this->assertSame(array('zh' => '新嘉宾', 'en' => ''), $row['name']);
        $this->assertSame('13800138000', $row['phone']);
    }

    public function testCreateNotOwnedThrowsForbidden(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->create('8', $this->input(), 11);
    }

    public function testCreateEmptyNameThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->create('7', $this->input(array('name' => '')), 11);
    }

    // ---- update ----

    public function testUpdateOwned(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 5, 'activity_id' => 7, 'name' => array('zh' => '旧'), 'sort_weight' => 1));

        $result = $this->service->update('5', $this->input(array('name' => '新名')), 11);

        $this->assertSame('5', $result['id']);
        $row = $this->repo->findSpeaker(5);
        $this->assertSame(array('zh' => '新名', 'en' => ''), $row['name']);
        // 归属不变。
        $this->assertSame(7, (int) $row['activity_id']);
    }

    public function testUpdateNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 9, 'activity_id' => 8, 'name' => array('zh' => '别的')));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->update('9', $this->input(), 11);
    }

    // ---- delete ----

    public function testDeleteOwned(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 5, 'activity_id' => 7, 'name' => array('zh' => '甲'), 'sort_weight' => 1));

        $result = $this->service->delete('5', 11);

        $this->assertTrue($result['deleted']);
        $this->assertNull($this->repo->findSpeaker(5));
    }

    public function testDeleteMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->delete('999', 11);
    }

    // ---- reorder ----

    public function testReorderOwnedRewritesSortWeightByOrder(): void
    {
        $this->repo->seedSpeaker(array('speaker_id' => 1, 'activity_id' => 7, 'name' => array('zh' => '甲'), 'sort_weight' => 9));
        $this->repo->seedSpeaker(array('speaker_id' => 2, 'activity_id' => 7, 'name' => array('zh' => '乙'), 'sort_weight' => 8));
        $this->repo->seedSpeaker(array('speaker_id' => 3, 'activity_id' => 7, 'name' => array('zh' => '丙'), 'sort_weight' => 7));

        $result = $this->service->reorder('7', array('3', '1', '2'), 11);

        $this->assertTrue($result['success']);
        $this->assertSame(0, (int) $this->repo->findSpeaker(3)['sort_weight']);
        $this->assertSame(1, (int) $this->repo->findSpeaker(1)['sort_weight']);
        $this->assertSame(2, (int) $this->repo->findSpeaker(2)['sort_weight']);
    }

    public function testReorderNotOwnedThrowsForbidden(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->reorder('8', array('9'), 11);
    }
}
