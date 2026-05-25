<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Exhibitor\ExhibitorService;
use App\Tests\Support\InMemoryExhibitorRepository;
use App\Tests\Support\InMemoryFavoriteRepository;
use PHPUnit\Framework\TestCase;

/**
 * {@see ExhibitorService} 展商活动部分单测（US-059）：
 *  - 前台列表（仅 approved+enabled / 排序 / 关键词 / exhibitorName 解析 / 状态文字）；
 *  - 详情嵌入活动；
 *  - 管理 CRUD（归属校验 / 新建编辑进审核 / 启停仅已审核 / 删除仅待审核或驳回）。
 *
 * 仓储用内存替身（复刻生产可见性过滤与排序），无需数据库。
 */
final class ExhibitorActivityServiceTest extends TestCase
{
    private InMemoryExhibitorRepository $exhibitors;
    private InMemoryFavoriteRepository $favorites;

    protected function setUp(): void
    {
        $this->exhibitors = new InMemoryExhibitorRepository();
        $this->favorites = new InMemoryFavoriteRepository();
    }

    private function service(): ExhibitorService
    {
        return new ExhibitorService($this->exhibitors, $this->favorites);
    }

    /**
     * 注入一条展商行（默认 approved + 发布 + 绑定用户 88）。
     *
     * @param array<string, mixed> $overrides
     */
    private function seedExhibitor(int $id, array $overrides = array()): void
    {
        $this->exhibitors->seedExhibitor(array_merge(array(
            'exhibitor_id'   => $id,
            'name'           => array('zh' => '展商' . $id, 'en' => 'Exhibitor ' . $id),
            'logo'           => 'https://cdn/' . $id . '.png',
            'category'       => 'startup',
            'audit_status'   => 'approved',
            'publish_status' => 1,
            'sort_order'     => $id,
            'bound_user_id'  => 88,
            'venue_name'     => array('zh' => 'A 馆', 'en' => 'Hall A'),
        ), $overrides));
    }

    /**
     * 注入一条展商活动行。
     *
     * @param array<string, mixed> $overrides
     */
    private function seedActivity(int $id, int $exhibitorId, array $overrides = array()): void
    {
        $this->exhibitors->seedActivity(array_merge(array(
            'exhibitor_activity_id' => $id,
            'exhibitor_id'          => $exhibitorId,
            'title'                 => array('zh' => '活动' . $id, 'en' => 'Activity ' . $id),
            'summary'               => null,
            'cover_image'           => 'https://cdn/act' . $id . '.png',
            'gallery_images'        => array(),
            'location'              => array('zh' => 'A 馆', 'en' => 'Hall A'),
            'start_at'              => '2026-09-01 10:00:00',
            'end_at'                => '2026-09-01 11:00:00',
            'audit_status'          => 'approved',
            'enabled'               => 1,
            'sort_order'            => $id,
        ), $overrides));
    }

    // ---- 前台列表：可见性（仅 approved + enabled） ----

    public function testActivitiesReturnOnlyApprovedAndEnabled(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1);                                   // approved + enabled → 显示
        $this->seedActivity(11, 1, array('enabled' => 0));            // 已关闭
        $this->seedActivity(12, 1, array('audit_status' => 'pending'));
        $this->seedActivity(13, 1, array('audit_status' => 'rejected'));

        $list = $this->service()->activities(null);

        $this->assertCount(1, $list);
        $this->assertSame('10', $list[0]['id']);
    }

    public function testActivitiesSortedBySortOrderThenId(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(30, 1, array('sort_order' => 2));
        $this->seedActivity(20, 1, array('sort_order' => 1));
        $this->seedActivity(25, 1, array('sort_order' => 1));

        $ids = array_map(static fn (array $a): string => $a['id'], $this->service()->activities(null));

        $this->assertSame(array('20', '25', '30'), $ids);
    }

    public function testActivitiesResolveExhibitorName(): void
    {
        $this->seedExhibitor(7, array('name' => array('zh' => '智造未来', 'en' => 'SmartMfg')));
        $this->seedActivity(10, 7);

        $list = $this->service()->activities(null);

        $this->assertSame(array('zh' => '智造未来', 'en' => 'SmartMfg'), $list[0]['exhibitorName']);
        $this->assertSame('7', $list[0]['exhibitorId']);
    }

    public function testActivitiesFilterByKeywordAcrossTitleZhEn(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('title' => array('zh' => '路演专场', 'en' => 'Roadshow')));
        $this->seedActivity(11, 1, array('title' => array('zh' => '产品发布', 'en' => 'Launch')));

        $this->assertSame('10', $this->service()->activities('路演')[0]['id']);
        $this->assertSame('11', $this->service()->activities('launch')[0]['id']); // 不区分大小写命中 en
        $this->assertCount(0, $this->service()->activities('不存在'));
    }

    public function testActivitiesExposeFrontFields(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array(
            'summary'        => array('zh' => '简介', 'en' => 'Intro'),
            'gallery_images' => array('https://cdn/g1.png', 'https://cdn/g2.png'),
        ));

        $activity = $this->service()->activities(null)[0];

        $this->assertSame('open', $activity['status']);
        $this->assertSame('2026-09-01 10:00', $activity['startTime']); // DATETIME 裁去秒
        $this->assertSame('2026-09-01 11:00', $activity['endTime']);
        $this->assertSame(array('zh' => '简介', 'en' => 'Intro'), $activity['summary']);
        $this->assertSame(array('https://cdn/g1.png', 'https://cdn/g2.png'), $activity['images']);
        $this->assertSame('https://cdn/act10.png', $activity['cover']);
    }

    public function testActivitiesOmitOptionalSummaryAndImagesWhenEmpty(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1); // summary=null, gallery_images=[]

        $activity = $this->service()->activities(null)[0];

        $this->assertArrayNotHasKey('summary', $activity);
        $this->assertArrayNotHasKey('images', $activity);
    }

    // ---- 详情嵌入活动 ----

    public function testDetailEmbedsVisibleActivities(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1);                                   // 显示
        $this->seedActivity(11, 1, array('enabled' => 0));            // 已关闭 → 不嵌入

        $detail = $this->service()->detail(1, 0, false);

        $this->assertArrayHasKey('activities', $detail);
        $this->assertCount(1, $detail['activities']);
        $this->assertSame('10', $detail['activities'][0]['id']);
    }

    public function testDetailOmitsActivitiesKeyWhenNone(): void
    {
        $this->seedExhibitor(1);

        $detail = $this->service()->detail(1, 0, false);

        $this->assertArrayNotHasKey('activities', $detail);
    }

    // ---- 绑定主体解析 ----

    public function testBoundExhibitorReturnsRowForBoundUser(): void
    {
        $this->seedExhibitor(1, array('bound_user_id' => 88));

        $row = $this->service()->boundExhibitor(88);
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row['exhibitor_id']);

        $this->assertNull($this->service()->boundExhibitor(99)); // 未绑定
        $this->assertNull($this->service()->boundExhibitor(0));  // 游客
    }

    // ---- 管理列表：全状态 ----

    public function testMyActivitiesReturnsAllStatuses(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'approved', 'enabled' => 1)); // open
        $this->seedActivity(11, 1, array('audit_status' => 'approved', 'enabled' => 0)); // closed
        $this->seedActivity(12, 1, array('audit_status' => 'pending'));                  // pending
        $this->seedActivity(13, 1, array('audit_status' => 'rejected'));                 // rejected
        $this->seedActivity(20, 2); // 属于别的展商，不应出现

        $exhibitor = $this->service()->boundExhibitor(88);
        $list = $this->service()->myActivities($exhibitor);

        $this->assertCount(4, $list);
        $statuses = array_map(static fn ($a) => $a['status'], $list);
        $this->assertSame(array('open', 'closed', 'pending', 'rejected'), $statuses);
    }

    // ---- 管理单条：归属校验 ----

    public function testMyActivityThrowsNotFoundForForeignActivity(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(20, 2); // 属于展商 2

        $exhibitor = $this->service()->boundExhibitor(88); // 绑定展商 1

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service()->myActivity($exhibitor, 20);
    }

    public function testMyActivityReturnsOwnedActivity(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'pending'));

        $exhibitor = $this->service()->boundExhibitor(88);
        $activity = $this->service()->myActivity($exhibitor, 10);

        $this->assertSame('10', $activity['id']);
        $this->assertSame('pending', $activity['status']);
    }

    // ---- 新建：进待审核 + 归属 + 校验 ----

    public function testCreateActivityEntersPendingAndBindsExhibitor(): void
    {
        $this->seedExhibitor(1);
        $exhibitor = $this->service()->boundExhibitor(88);

        $created = $this->service()->createActivity($exhibitor, 88, array(
            'title'     => '现场路演',
            'summary'   => '简介内容',
            'cover'     => 'https://cdn/cover.png',
            'startTime' => '2026-09-02 14:00',
            'endTime'   => '2026-09-02 15:00',
            'enabled'   => true,
            'images'    => array('https://cdn/g1.png', 'https://cdn/g2.png', 'https://cdn/g3.png'),
        ));

        $this->assertSame('pending', $created['status']); // 即使 enabled=true 也先进审核
        $this->assertSame('1', $created['exhibitorId']);
        $this->assertSame(array('zh' => '现场路演', 'en' => '现场路演'), $created['title']); // 单语按 {zh,en} 同值
        $this->assertSame(array('zh' => '简介内容', 'en' => '简介内容'), $created['summary']);
        $this->assertSame('2026-09-02 14:00', $created['startTime']);
        $this->assertSame(array('zh' => 'A 馆', 'en' => 'Hall A'), $created['location']); // 由展位派生
        $this->assertCount(2, $created['images']); // 最多 2 张
    }

    public function testCreateActivityRequiresTitle(): void
    {
        $this->seedExhibitor(1);
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->createActivity($exhibitor, 88, array(
            'title'     => '   ',
            'startTime' => '2026-09-02 14:00',
            'endTime'   => '2026-09-02 15:00',
        ));
    }

    public function testCreateActivityRequiresStartAndEndTime(): void
    {
        $this->seedExhibitor(1);
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->createActivity($exhibitor, 88, array(
            'title'     => '有效标题',
            'startTime' => '',
            'endTime'   => '2026-09-02 15:00',
        ));
    }

    // ---- 编辑：重新进审核 + 归属 ----

    public function testUpdateActivityResetsToPending(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'approved', 'enabled' => 1));
        $exhibitor = $this->service()->boundExhibitor(88);

        $updated = $this->service()->updateActivity($exhibitor, 10, array(
            'title'     => '改名后的活动',
            'startTime' => '2026-09-03 09:00',
            'endTime'   => '2026-09-03 10:00',
            'enabled'   => true,
        ));

        $this->assertSame('pending', $updated['status']); // 保存后重新进入审核
        $this->assertSame(array('zh' => '改名后的活动', 'en' => '改名后的活动'), $updated['title']);
    }

    public function testUpdateActivityThrowsNotFoundForForeignActivity(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(20, 2);
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service()->updateActivity($exhibitor, 20, array(
            'title'     => 'x',
            'startTime' => '2026-09-03 09:00',
            'endTime'   => '2026-09-03 10:00',
        ));
    }

    // ---- 启停：仅已审核可启停 ----

    public function testToggleActivityClosesApprovedActivity(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'approved', 'enabled' => 1));
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->assertSame(array('status' => 'closed'), $this->service()->toggleActivity($exhibitor, 10, false));
        $this->assertSame(array('status' => 'open'), $this->service()->toggleActivity($exhibitor, 10, true));
    }

    public function testToggleActivityRejectedWhenNotApproved(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'pending'));
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service()->toggleActivity($exhibitor, 10, true);
    }

    // ---- 删除：仅待审核 / 驳回可删除 ----

    public function testDeleteActivityAllowsPendingAndRejected(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'pending'));
        $this->seedActivity(11, 1, array('audit_status' => 'rejected'));
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->assertSame(array('success' => true), $this->service()->deleteActivity($exhibitor, 10));
        $this->assertSame(array('success' => true), $this->service()->deleteActivity($exhibitor, 11));
        $this->assertNull($this->exhibitors->findActivity(10));
    }

    public function testDeleteActivityRejectedForApproved(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(10, 1, array('audit_status' => 'approved', 'enabled' => 1));
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service()->deleteActivity($exhibitor, 10);
    }

    public function testDeleteActivityThrowsNotFoundForForeignActivity(): void
    {
        $this->seedExhibitor(1);
        $this->seedActivity(20, 2, array('audit_status' => 'pending'));
        $exhibitor = $this->service()->boundExhibitor(88);

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service()->deleteActivity($exhibitor, 20);
    }
}
