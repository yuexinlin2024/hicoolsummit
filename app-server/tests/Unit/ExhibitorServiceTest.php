<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Exhibitor\ExhibitorService;
use App\Domain\Social\FavoriteService;
use App\Tests\Support\InMemoryExhibitorRepository;
use App\Tests\Support\InMemoryFavoriteRepository;
use PHPUnit\Framework\TestCase;

/**
 * {@see ExhibitorService} 单测：展商列表（可见性/分类/关键词）与详情（404 门控/收藏态/布展须知门控）。
 *
 * 仓储用内存替身（复刻生产 approved+publish=1 可见性过滤与排序），无需数据库。
 */
final class ExhibitorServiceTest extends TestCase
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
     * 注入一条展商行（默认 approved + 发布）。
     *
     * @param array<string, mixed> $overrides
     */
    private function seed(int $id, array $overrides = array()): void
    {
        $this->exhibitors->seedExhibitor(array_merge(array(
            'exhibitor_id'   => $id,
            'name'           => array('zh' => '展商' . $id, 'en' => 'Exhibitor ' . $id),
            'logo'           => 'https://cdn/' . $id . '.png',
            'category'       => 'startup',
            'audit_status'   => 'approved',
            'publish_status' => 1,
            'sort_order'     => $id,
        ), $overrides));
    }

    // ---- 列表：可见性过滤 ----

    public function testListReturnsOnlyApprovedAndPublished(): void
    {
        $this->seed(1);
        $this->seed(2, array('publish_status' => 0));               // 未发布
        $this->seed(3, array('audit_status' => 'pending'));         // 待审核
        $this->seed(4, array('audit_status' => 'rejected'));        // 驳回

        $list = $this->service()->list(null, null);

        $this->assertCount(1, $list);
        $this->assertSame('1', $list[0]['id']);
    }

    public function testListSortedBySortOrderThenId(): void
    {
        $this->seed(10, array('sort_order' => 2));
        $this->seed(20, array('sort_order' => 1));
        $this->seed(30, array('sort_order' => 1));

        $ids = array_map(static fn (array $e): string => $e['id'], $this->service()->list(null, null));

        // sort_order 升序，相等再按 exhibitor_id 升序：20(1) < 30(1) < 10(2)。
        $this->assertSame(array('20', '30', '10'), $ids);
    }

    // ---- 列表：分类筛选 ----

    public function testListFiltersByCategory(): void
    {
        $this->seed(1, array('category' => 'startup'));
        $this->seed(2, array('category' => 'investor'));
        $this->seed(3, array('category' => 'investor'));

        $list = $this->service()->list(null, 'investor');

        $this->assertCount(2, $list);
        $this->assertSame(array('2', '3'), array_map(static fn ($e) => $e['id'], $list));
    }

    public function testListCategoryAllReturnsEverything(): void
    {
        $this->seed(1, array('category' => 'startup'));
        $this->seed(2, array('category' => 'investor'));

        $this->assertCount(2, $this->service()->list(null, 'all'));
        $this->assertCount(2, $this->service()->list(null, ''));
    }

    // ---- 列表：关键词搜索（name zh / en） ----

    public function testListFiltersByKeywordAcrossZhAndEn(): void
    {
        $this->seed(1, array('name' => array('zh' => '智造未来', 'en' => 'SmartMfg')));
        $this->seed(2, array('name' => array('zh' => '绿能科技', 'en' => 'GreenEnergy')));

        $this->assertSame('1', $this->service()->list('智造', null)[0]['id']);
        $this->assertSame('2', $this->service()->list('green', null)[0]['id']); // 不区分大小写命中 en
        $this->assertCount(0, $this->service()->list('不存在的关键词', null));
    }

    public function testListKeywordAndCategoryCombined(): void
    {
        $this->seed(1, array('category' => 'investor', 'name' => array('zh' => '远联资本', 'en' => 'Yuanlian')));
        $this->seed(2, array('category' => 'investor', 'name' => array('zh' => '海创资本', 'en' => 'HiCap')));
        $this->seed(3, array('category' => 'startup', 'name' => array('zh' => '远联科技', 'en' => 'YuanTech')));

        $list = $this->service()->list('远联', 'investor');

        $this->assertCount(1, $list);
        $this->assertSame('1', $list[0]['id']);
    }

    // ---- 详情：404 门控 ----

    public function testDetailThrowsNotFoundForMissingExhibitor(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service()->detail(999, 0, false);
    }

    public function testDetailThrowsNotFoundForUnpublishedExhibitor(): void
    {
        $this->seed(5, array('publish_status' => 0));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service()->detail(5, 0, false);
    }

    public function testDetailThrowsNotFoundForPendingExhibitor(): void
    {
        $this->seed(6, array('audit_status' => 'pending'));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service()->detail(6, 0, false);
    }

    // ---- 详情：收藏态 ----

    public function testDetailGuestHasNoIsFollowedKey(): void
    {
        $this->seed(1);

        $detail = $this->service()->detail(1, 0, false);

        $this->assertArrayNotHasKey('isFollowed', $detail);
    }

    public function testDetailLoggedInUserReadsFollowState(): void
    {
        $this->seed(1);
        $this->favorites->setFavorite(42, FavoriteService::TARGET_TYPE_EXHIBITOR, 1, true);

        $followed = $this->service()->detail(1, 42, false);
        $this->assertTrue($followed['isFollowed']);

        // 另一用户未收藏 → false。
        $notFollowed = $this->service()->detail(1, 43, false);
        $this->assertFalse($notFollowed['isFollowed']);
    }

    // ---- 详情：布展须知门控（绑定本主体 + 展商权限本人 + 文档已配置） ----

    public function testDetailSetupGuideVisibleToBoundExhibitorOwner(): void
    {
        $this->seed(1, array(
            'bound_user_id'   => 88,
            'setup_guide_doc' => array('zh' => 'https://cdn/guide.pdf', 'en' => ''),
        ));

        // 绑定本主体（userId=88）且具备展商权限 → 返回 setupGuideDoc。
        $detail = $this->service()->detail(1, 88, true);
        $this->assertArrayHasKey('setupGuideDoc', $detail);
        $this->assertSame('https://cdn/guide.pdf', $detail['setupGuideDoc']['zh']);
    }

    public function testDetailSetupGuideHiddenFromNonExhibitorUser(): void
    {
        $this->seed(1, array(
            'bound_user_id'   => 88,
            'setup_guide_doc' => array('zh' => 'https://cdn/guide.pdf', 'en' => ''),
        ));

        // 绑定账号本人但不具展商权限（viewerHasExhibitorRole=false）→ 不返回下载入口（FR-24）。
        $detail = $this->service()->detail(1, 88, false);
        $this->assertArrayNotHasKey('setupGuideDoc', $detail);
    }

    public function testDetailSetupGuideHiddenFromOtherExhibitor(): void
    {
        $this->seed(1, array(
            'bound_user_id'   => 88,
            'setup_guide_doc' => array('zh' => 'https://cdn/guide.pdf', 'en' => ''),
        ));

        // 具展商权限但绑定的是【别的】主体（viewer=99 ≠ bound 88）→ 不返回（一账号一主体）。
        $detail = $this->service()->detail(1, 99, true);
        $this->assertArrayNotHasKey('setupGuideDoc', $detail);
    }

    public function testDetailSetupGuideHiddenFromGuest(): void
    {
        $this->seed(1, array(
            'bound_user_id'   => 88,
            'setup_guide_doc' => array('zh' => 'https://cdn/guide.pdf', 'en' => ''),
        ));

        $detail = $this->service()->detail(1, 0, false);
        $this->assertArrayNotHasKey('setupGuideDoc', $detail);
    }

    public function testDetailSetupGuideOmittedWhenNotConfigured(): void
    {
        // 绑定本主体 + 展商权限，但文档未配置 → 不返回该入口（US-117 §6.3）。
        $this->seed(1, array('bound_user_id' => 88));

        $detail = $this->service()->detail(1, 88, true);
        $this->assertArrayNotHasKey('setupGuideDoc', $detail);
    }

    // ---- 详情：公开公司头部字段（venue/booth 全员可见，非门控） ----

    public function testDetailExposesVenueAndBoothPublicly(): void
    {
        $this->seed(1, array(
            'venue_name' => array('zh' => 'A 馆', 'en' => 'Hall A'),
            'booth_no'   => 'A02',
        ));

        // 游客也能看到展馆位置/展位（US-061 公司头部公开字段）。
        $detail = $this->service()->detail(1, 0, false);
        $this->assertSame(array('zh' => 'A 馆', 'en' => 'Hall A'), $detail['venueName']);
        $this->assertSame('A02', $detail['boothNo']);
    }

    // ---- 详情：展品装配 ----

    public function testDetailIncludesProducts(): void
    {
        $this->seed(1);
        $this->exhibitors->seedProduct(1, array('product_id' => 11, 'name' => array('zh' => '产品A', 'en' => 'ProdA')));

        $detail = $this->service()->detail(1, 0, false);

        $this->assertArrayHasKey('products', $detail);
        $this->assertCount(1, $detail['products']);
        $this->assertSame('11', $detail['products'][0]['id']);
    }

    // ---- 我的页展商卡（US-117：getMyExhibitor → /exhibitor/mine） ----

    public function testMineReturnsNullForGuest(): void
    {
        $this->seed(1, array('bound_user_id' => 88));

        // 游客（userId=0）不拉展商卡。
        $this->assertNull($this->service()->mine(0, false));
    }

    public function testMineReturnsNullWhenUserHasNoBoundExhibitor(): void
    {
        $this->seed(1, array('bound_user_id' => 88));

        // 登录用户但未绑定任何展商主体 → null（前端不渲染展商卡）。
        $this->assertNull($this->service()->mine(99, true));
    }

    public function testMineReturnsBoundExhibitorWithVenueAndSetupGuide(): void
    {
        $this->seed(1, array(
            'bound_user_id'   => 88,
            'venue_name'      => array('zh' => 'A2 馆 · 科技企业集群展区', 'en' => 'Hall A2'),
            'booth_no'        => 'A2-18',
            'setup_guide_doc' => array('zh' => 'https://cdn/guide.pdf', 'en' => 'https://cdn/guide-en.pdf'),
        ));

        // 绑定本人（userId=88）且具备展商权限 → 返回展位信息 + 布展须知下载链接。
        $mine = $this->service()->mine(88, true);
        $this->assertNotNull($mine);
        $this->assertSame('1', $mine['id']);
        $this->assertSame(array('zh' => 'A2 馆 · 科技企业集群展区', 'en' => 'Hall A2'), $mine['venueName']);
        $this->assertSame('A2-18', $mine['boothNo']);
        $this->assertArrayHasKey('setupGuideDoc', $mine);
        $this->assertSame('https://cdn/guide.pdf', $mine['setupGuideDoc']['zh']);
        // 自有主体不计收藏态。
        $this->assertArrayNotHasKey('isFollowed', $mine);
    }

    public function testMineHidesSetupGuideWhenUserLacksExhibitorRole(): void
    {
        $this->seed(1, array(
            'bound_user_id'   => 88,
            'setup_guide_doc' => array('zh' => 'https://cdn/guide.pdf', 'en' => ''),
        ));

        // 绑定本人但不具展商权限 → 展商卡仍返回，但不下发布展须知下载入口（AC#3 / FR-24）。
        $mine = $this->service()->mine(88, false);
        $this->assertNotNull($mine);
        $this->assertSame('1', $mine['id']);
        $this->assertArrayNotHasKey('setupGuideDoc', $mine);
    }

    public function testMineOmitsSetupGuideWhenDocNotConfigured(): void
    {
        // 绑定本人 + 展商权限，但主办方未上传布展须知 → 不输出该键（前端入口置灰）。
        $this->seed(1, array('bound_user_id' => 88));

        $mine = $this->service()->mine(88, true);
        $this->assertNotNull($mine);
        $this->assertArrayNotHasKey('setupGuideDoc', $mine);
    }

    public function testMineReturnsOwnExhibitorEvenWhenNotPublished(): void
    {
        // 本人始终可见自己的主体（即便未发布 / 待审核），不走前台可见性过滤。
        $this->seed(1, array(
            'bound_user_id'  => 88,
            'audit_status'   => 'pending',
            'publish_status' => 0,
        ));

        $mine = $this->service()->mine(88, true);
        $this->assertNotNull($mine);
        $this->assertSame('1', $mine['id']);
    }
}
