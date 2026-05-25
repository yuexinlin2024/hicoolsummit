<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\AgendaManageService;
use App\Tests\Support\InMemoryActivityRepository;
use PHPUnit\Framework\TestCase;

final class AgendaManageServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    private AgendaManageService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryActivityRepository();
        $this->service = new AgendaManageService($this->repo);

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
            'categoryId'  => '4',
            'title'       => '开幕致辞',
            'startTime'   => '09:00',
            'endTime'     => '09:20',
            'speakerIds'  => array('4', '1'),
            'description' => '描述',
            'bpUrl'       => 'https://x/bp.pdf',
        ), $overrides);
    }

    // ---- list ----

    public function testListOwnedSortedByStartTime(): void
    {
        $this->repo->seedAgenda(array('agenda_id' => 2, 'activity_id' => 7, 'title' => array('zh' => '下半场'), 'start_time' => '10:00'));
        $this->repo->seedAgenda(array('agenda_id' => 1, 'activity_id' => 7, 'title' => array('zh' => '上半场'), 'start_time' => '09:00'));

        $list = $this->service->list('7', 11);

        $this->assertCount(2, $list);
        $this->assertSame('1', $list[0]['id']);
        $this->assertSame('2', $list[1]['id']);
    }

    public function testListNotOwnedReturnsEmpty(): void
    {
        $this->repo->seedAgenda(array('agenda_id' => 9, 'activity_id' => 8, 'title' => array('zh' => '别的'), 'start_time' => '09:00'));

        $this->assertSame(array(), $this->service->list('8', 11));
    }

    // ---- editable ----

    public function testEditableOwnedAgenda(): void
    {
        $this->repo->seedAgenda(array(
            'agenda_id' => 5, 'activity_id' => 7,
            'title' => array('zh' => '圆桌', 'en' => 'Panel'),
            'start_time' => '10:10', 'speaker_ids' => array(1, 2),
        ));

        $editable = $this->service->editable('5', 11);

        $this->assertSame('5', $editable['id']);
        $this->assertSame(array('1', '2'), $editable['speakerIds']);
    }

    public function testEditableMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->editable('999', 11);
    }

    public function testEditableNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedAgenda(array('agenda_id' => 9, 'activity_id' => 8, 'title' => array('zh' => '别的'), 'start_time' => '09:00'));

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
        $row = $this->repo->findAgenda($newId);
        $this->assertNotNull($row);
        $this->assertSame(7, (int) $row['activity_id']);
        $this->assertSame(array('zh' => '开幕致辞', 'en' => ''), $row['title']);
        $this->assertSame(4, (int) $row['category_id']);
        // speaker_ids 归一为 int 数组。
        $this->assertSame(array(4, 1), $row['speaker_ids']);
    }

    public function testCreateNotOwnedThrowsForbidden(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->create('8', $this->input(), 11);
    }

    public function testCreateEmptyTitleThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->create('7', $this->input(array('title' => '  ')), 11);
    }

    // ---- update ----

    public function testUpdateOwned(): void
    {
        $this->repo->seedAgenda(array('agenda_id' => 5, 'activity_id' => 7, 'title' => array('zh' => '旧'), 'start_time' => '09:00'));

        $result = $this->service->update('5', $this->input(array('title' => '新标题', 'speakerIds' => array('2'))), 11);

        $this->assertSame('5', $result['id']);
        $row = $this->repo->findAgenda(5);
        $this->assertSame(array('zh' => '新标题', 'en' => ''), $row['title']);
        $this->assertSame(array(2), $row['speaker_ids']);
        $this->assertSame(7, (int) $row['activity_id']);
    }

    public function testUpdateNotOwnedThrowsForbidden(): void
    {
        $this->repo->seedAgenda(array('agenda_id' => 9, 'activity_id' => 8, 'title' => array('zh' => '别的'), 'start_time' => '09:00'));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);
        $this->service->update('9', $this->input(), 11);
    }

    // ---- delete ----

    public function testDeleteOwned(): void
    {
        $this->repo->seedAgenda(array('agenda_id' => 5, 'activity_id' => 7, 'title' => array('zh' => '甲'), 'start_time' => '09:00'));

        $result = $this->service->delete('5', 11);

        $this->assertTrue($result['deleted']);
        $this->assertNull($this->repo->findAgenda(5));
    }

    public function testDeleteMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->delete('999', 11);
    }
}
