<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Config\ConfigService;
use App\Tests\Support\InMemoryConfigRepository;
use PHPUnit\Framework\TestCase;

final class ConfigServiceTest extends TestCase
{
    private InMemoryConfigRepository $repo;

    private ConfigService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryConfigRepository();
        $this->service = new ConfigService($this->repo);
    }

    // ───────────────────────── 分舞台：列表 ─────────────────────────

    public function testListStagesReturnsAllIncludingDisabledSortedAndPresented(): void
    {
        $this->repo->seedStage(array('stage_id' => 1, 'name' => array('zh' => '主舞台', 'en' => 'Main'), 'sort_order' => 2, 'enabled' => 1, 'remark' => '一号厅'));
        $this->repo->seedStage(array('stage_id' => 2, 'name' => array('zh' => '分舞台', 'en' => 'Side'), 'sort_order' => 1, 'enabled' => 0, 'remark' => null));

        $list = $this->service->listStages();

        // 含停用项、按 sort_order 升序（stage 2 在前），并已序列化为前端管理契约。
        $this->assertCount(2, $list);
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame(array('zh' => '分舞台', 'en' => 'Side'), $list[0]['name']);
        $this->assertSame(1, $list[0]['sortOrder']);
        $this->assertFalse($list[0]['enabled']);
        $this->assertSame('', $list[0]['remark']);
        $this->assertSame('1', $list[1]['id']);
        $this->assertTrue($list[1]['enabled']);
        $this->assertSame('一号厅', $list[1]['remark']);
    }

    // ───────────────────────── 分舞台：保存（create / update） ─────────────────────────

    public function testSaveStageCreatesNewWithBilingualNameAndRemark(): void
    {
        $result = $this->service->saveStage('', array(
            'nameZh'    => '路演舞台',
            'nameEn'    => 'Roadshow Stage',
            'sortOrder' => 5,
            'enabled'   => true,
            'remark'    => '二层东区',
        ));

        $newId = (int) $result['id'];
        $this->assertGreaterThan(0, $newId);
        $this->assertSame(1, $this->repo->stageCount());

        $row = $this->repo->findStage($newId);
        $this->assertNotNull($row);
        $this->assertSame(array('zh' => '路演舞台', 'en' => 'Roadshow Stage'), $row['name']);
        $this->assertSame(5, (int) $row['sort_order']);
        $this->assertSame(1, (int) $row['enabled']);
        $this->assertSame('二层东区', $row['remark']);
    }

    public function testSaveStageUpdatesExisting(): void
    {
        $this->repo->seedStage(array('stage_id' => 7, 'name' => array('zh' => '旧名', 'en' => ''), 'sort_order' => 0, 'enabled' => 1, 'remark' => ''));

        $result = $this->service->saveStage('7', array('nameZh' => '新名', 'nameEn' => 'New', 'sortOrder' => 3, 'enabled' => false));

        $this->assertSame('7', $result['id']);
        $this->assertSame(1, $this->repo->stageCount());
        $row = $this->repo->findStage(7);
        $this->assertSame(array('zh' => '新名', 'en' => 'New'), $row['name']);
        $this->assertSame(0, (int) $row['enabled']);
    }

    public function testSaveStageUpdateMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->saveStage('999', array('nameZh' => '不存在'));
    }

    public function testSaveStageEmptyNameThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveStage('', array('nameZh' => '   ', 'nameEn' => 'OnlyEn'));
    }

    // ───────────────────────── 分舞台：启停 ─────────────────────────

    public function testToggleStageFlipsEnabled(): void
    {
        $this->repo->seedStage(array('stage_id' => 3, 'name' => array('zh' => 'A', 'en' => ''), 'sort_order' => 0, 'enabled' => 1));

        $result = $this->service->toggleStage('3', false);

        $this->assertFalse($result['enabled']);
        $this->assertSame(0, (int) $this->repo->findStage(3)['enabled']);
    }

    public function testToggleStageMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->toggleStage('404', true);
    }

    // ───────────────────────── 分舞台：删除 + 引用校验 ─────────────────────────

    public function testDeleteStageRemovesWhenUnreferenced(): void
    {
        $this->repo->seedStage(array('stage_id' => 4, 'name' => array('zh' => 'B', 'en' => ''), 'sort_order' => 0, 'enabled' => 1));

        $result = $this->service->deleteStage('4');

        $this->assertTrue($result['deleted']);
        $this->assertSame(0, $this->repo->stageCount());
    }

    public function testDeleteStageReferencedByActivityThrowsBizError(): void
    {
        $this->repo->seedStage(array('stage_id' => 5, 'name' => array('zh' => 'C', 'en' => ''), 'sort_order' => 0, 'enabled' => 1));
        $this->repo->seedActivityReferencingStage(5);

        try {
            $this->service->deleteStage('5');
            $this->fail('应抛出被引用不可删除异常');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }
        // 拒删后仍在。
        $this->assertSame(1, $this->repo->stageCount());
    }

    public function testDeleteStageMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->deleteStage('0');
    }

    // ───────────────────────── 议程分类：列表 / 保存 / 启停 / 删除 ─────────────────────────

    public function testListAgendaCategoriesReturnsAllSortedAndPresented(): void
    {
        $this->repo->seedAgendaCategory(array('category_id' => 1, 'name' => array('zh' => '演讲', 'en' => 'Talk'), 'sort_order' => 2, 'enabled' => 1));
        $this->repo->seedAgendaCategory(array('category_id' => 2, 'name' => array('zh' => '圆桌', 'en' => 'Panel'), 'sort_order' => 1, 'enabled' => 0));

        $list = $this->service->listAgendaCategories();

        $this->assertCount(2, $list);
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame(array('zh' => '圆桌', 'en' => 'Panel'), $list[0]['name']);
        $this->assertFalse($list[0]['enabled']);
        // 议程分类契约不含 remark。
        $this->assertArrayNotHasKey('remark', $list[0]);
    }

    public function testSaveAgendaCategoryCreatesAndUpdates(): void
    {
        $created = $this->service->saveAgendaCategory('', array('nameZh' => '致辞', 'nameEn' => 'Address', 'sortOrder' => 1, 'enabled' => true));
        $newId   = (int) $created['id'];
        $this->assertGreaterThan(0, $newId);
        $this->assertSame(array('zh' => '致辞', 'en' => 'Address'), $this->repo->findAgendaCategory($newId)['name']);

        $updated = $this->service->saveAgendaCategory((string) $newId, array('nameZh' => '开幕致辞', 'enabled' => false));
        $this->assertSame((string) $newId, $updated['id']);
        $this->assertSame(0, (int) $this->repo->findAgendaCategory($newId)['enabled']);
        $this->assertSame(1, $this->repo->categoryCount());
    }

    public function testSaveAgendaCategoryEmptyNameThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveAgendaCategory('', array('nameZh' => ''));
    }

    public function testToggleAgendaCategoryFlipsEnabled(): void
    {
        $this->repo->seedAgendaCategory(array('category_id' => 9, 'name' => array('zh' => '其他', 'en' => ''), 'sort_order' => 0, 'enabled' => 0));

        $result = $this->service->toggleAgendaCategory('9', true);

        $this->assertTrue($result['enabled']);
        $this->assertSame(1, (int) $this->repo->findAgendaCategory(9)['enabled']);
    }

    public function testDeleteAgendaCategoryReferencedByAgendaThrowsBizError(): void
    {
        $this->repo->seedAgendaCategory(array('category_id' => 6, 'name' => array('zh' => 'D', 'en' => ''), 'sort_order' => 0, 'enabled' => 1));
        $this->repo->seedAgendaReferencingCategory(6);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->deleteAgendaCategory('6');
    }

    public function testDeleteAgendaCategoryRemovesWhenUnreferenced(): void
    {
        $this->repo->seedAgendaCategory(array('category_id' => 8, 'name' => array('zh' => 'E', 'en' => ''), 'sort_order' => 0, 'enabled' => 1));

        $result = $this->service->deleteAgendaCategory('8');

        $this->assertTrue($result['deleted']);
        $this->assertSame(0, $this->repo->categoryCount());
    }

    public function testDeleteAgendaCategoryMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->deleteAgendaCategory('777');
    }
}
