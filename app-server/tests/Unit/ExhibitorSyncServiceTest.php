<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exhibitor\ExhibitorSyncService;
use App\Tests\Support\InMemoryExhibitorAdminRepository;
use App\Tests\Support\StubExhibitorSyncAdapter;
use PHPUnit\Framework\TestCase;

final class ExhibitorSyncServiceTest extends TestCase
{
    private InMemoryExhibitorAdminRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryExhibitorAdminRepository();
    }

    public function testSyncDegradedRecordsLogAndTouchesNoData(): void
    {
        $service = new ExhibitorSyncService($this->repo, StubExhibitorSyncAdapter::withDegraded('老展商系统未接入'));

        $summary = $service->sync(null);

        $this->assertSame('degraded', $summary['status']);
        $this->assertSame(0, $summary['totalCount']);
        $this->assertSame(0, $this->repo->exhibitorCount());
        $this->assertSame(1, $this->repo->syncLogCount());
        $this->assertSame('degraded', $this->repo->lastSyncLog()['status']);
    }

    public function testSyncFailureRecordsFailedLogAndTouchesNoData(): void
    {
        $service = new ExhibitorSyncService($this->repo, StubExhibitorSyncAdapter::withFailure('连接超时'));

        $summary = $service->sync('c-1');

        $this->assertSame('failed', $summary['status']);
        $this->assertSame('连接超时', $summary['message']);
        $this->assertSame('c-1', $summary['cursorFrom']);
        $this->assertSame(0, $this->repo->exhibitorCount());
        $this->assertSame('failed', $this->repo->lastSyncLog()['status']);
    }

    public function testSyncSuccessCreatesNewExhibitors(): void
    {
        $adapter = StubExhibitorSyncAdapter::withSuccess(array(
            array('source_id' => 'OLD-1', 'name' => '甲公司', 'status' => 'published', 'category' => 'vc'),
            array('source_id' => 'OLD-2', 'name' => array('zh' => '乙公司', 'en' => 'B Inc'), 'status' => 'pending'),
        ), 'next-cursor');
        $service = new ExhibitorSyncService($this->repo, $adapter);

        $summary = $service->sync(null);

        $this->assertSame('success', $summary['status']);
        $this->assertSame(2, $summary['totalCount']);
        $this->assertSame(2, $summary['createdCount']);
        $this->assertSame(0, $summary['updatedCount']);
        $this->assertSame('next-cursor', $summary['nextCursor']);
        $this->assertSame(2, $this->repo->exhibitorCount());

        // 状态转换：published → approved + publish_status=1；category 同义词 vc → investor。
        $created = $this->repo->findBySourceId('OLD-1');
        $this->assertSame('approved', $created['audit_status']);
        $this->assertSame(1, $created['publish_status']);
        $this->assertSame('investor', $created['category']);
    }

    public function testSyncSuccessUpdatesExistingBySourceIdPreservingOperatorDecisions(): void
    {
        // 既有展商：运营已置 approved + 已发布 + 推荐位，绑定了账号。
        $this->repo->seedExhibitor(array(
            'exhibitor_id'        => 10,
            'source_exhibitor_id' => 'OLD-9',
            'name'                => array('zh' => '旧名', 'en' => ''),
            'audit_status'        => 'approved',
            'publish_status'      => 1,
            'featured'            => 1,
            'sort_order'          => 3,
            'bound_user_id'       => 77,
        ));
        $adapter = StubExhibitorSyncAdapter::withSuccess(array(
            array('source_id' => 'OLD-9', 'name' => '新名', 'status' => 'pending', 'website' => 'https://new.example'),
        ));
        $service = new ExhibitorSyncService($this->repo, $adapter);

        $summary = $service->sync(null);

        $this->assertSame(1, $summary['updatedCount']);
        $this->assertSame(0, $summary['createdCount']);

        $row = $this->repo->findExhibitor(10);
        // 内容字段已更新。
        $this->assertSame(array('zh' => '新名', 'en' => ''), $row['name']);
        $this->assertSame('https://new.example', $row['website']);
        // 运营决策保留（源 status=pending 未把已发布展商打回）。
        $this->assertSame('approved', $row['audit_status']);
        $this->assertSame(1, $row['publish_status']);
        $this->assertSame(1, $row['featured']);
        $this->assertSame(77, $row['bound_user_id']);
    }

    public function testSyncSkipsItemsMissingSourceIdOrName(): void
    {
        $adapter = StubExhibitorSyncAdapter::withSuccess(array(
            array('name' => '无源ID'),                 // 缺 source id → skip
            array('source_id' => 'OLD-3'),              // 缺 name → skip
            array('source_id' => 'OLD-4', 'name' => '正常'),
        ));
        $service = new ExhibitorSyncService($this->repo, $adapter);

        $summary = $service->sync(null);

        $this->assertSame(3, $summary['totalCount']);
        $this->assertSame(2, $summary['skippedCount']);
        $this->assertSame(1, $summary['createdCount']);
        $this->assertSame(1, $this->repo->exhibitorCount());
    }

    public function testSyncPerItemFailureCountedWithoutAbortingRun(): void
    {
        // 仓储在遇到 source_id=BOOM 时抛异常，模拟单条写入失败。
        $repo = new class () extends InMemoryExhibitorAdminRepository {
            public function createExhibitor(array $attributes): int
            {
                if (($attributes['source_exhibitor_id'] ?? '') === 'BOOM') {
                    throw new \RuntimeException('write failed');
                }

                return parent::createExhibitor($attributes);
            }
        };
        $adapter = StubExhibitorSyncAdapter::withSuccess(array(
            array('source_id' => 'BOOM', 'name' => '炸弹'),
            array('source_id' => 'OK-1', 'name' => '正常'),
        ));
        $service = new ExhibitorSyncService($repo, $adapter);

        $summary = $service->sync(null);

        $this->assertSame(1, $summary['failedCount']);
        $this->assertSame(1, $summary['createdCount']);
        // 失败不影响其余条目落地。
        $this->assertNotNull($repo->findBySourceId('OK-1'));
    }

    public function testSyncPassesCursorToAdapter(): void
    {
        $adapter = StubExhibitorSyncAdapter::withDegraded();
        $service = new ExhibitorSyncService($this->repo, $adapter);

        $service->sync('cursor-xyz');

        $this->assertSame('cursor-xyz', $adapter->lastCursor());
    }
}
