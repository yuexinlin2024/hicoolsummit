<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Venue\VenueAdminService;
use App\Tests\Support\InMemoryVenueAdminRepository;
use PHPUnit\Framework\TestCase;

/**
 * US-111 场馆域后台运营服务单测（全量读 / 设施 upsert / 餐饮 / 酒店写 / 删除 + 结构化 meta 装配 + 校验）。
 */
final class VenueAdminServiceTest extends TestCase
{
    private InMemoryVenueAdminRepository $repo;

    private VenueAdminService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryVenueAdminRepository();
        $this->service = new VenueAdminService($this->repo);
    }

    // ───────────────────────── 全量读 ─────────────────────────

    public function testAdminConfigIncludesDisabledAndClosedItemsSerialized(): void
    {
        $this->repo->seedFacility('map', array('facility_key' => 'overview', 'enabled' => 1, 'sort_order' => 1, 'name' => array('zh' => '总览', 'en' => 'Overview')));
        $this->repo->seedFacility('map', array('facility_key' => 'a1', 'enabled' => 0, 'sort_order' => 2));
        $this->repo->seedFacility('marker', array('facility_key' => 'gate', 'parent_key' => 'overview', 'meta' => array('kind' => 'hotspot', 'top' => 10, 'left' => 20)));
        $this->repo->seedFacility('service', array('facility_key' => 'medical', 'name' => array('zh' => '医疗', 'en' => 'Medical')));
        $this->repo->seedDining(array('name' => array('zh' => '馆内餐厅', 'en' => 'Cafe'), 'is_open' => 0, 'group_type' => 'inside'));
        $this->repo->seedHotel(array('name' => array('zh' => '酒店', 'en' => 'Hotel'), 'enabled' => 0));

        $config = $this->service->adminConfig();

        // 含停用地图（后台需见）。
        $this->assertCount(2, $config['maps']);
        $this->assertSame('overview', $config['maps'][0]['mapKey']);
        $this->assertFalse($config['maps'][1]['enabled']);
        $this->assertCount(1, $config['markers']);
        $this->assertSame('overview', $config['markers'][0]['parentKey']);
        $this->assertCount(1, $config['services']);
        // 含关闭餐饮（灰态，不在后台过滤）。
        $this->assertCount(1, $config['dining']);
        $this->assertFalse($config['dining'][0]['open']);
        // 含停用酒店。
        $this->assertCount(1, $config['hotels']);
        $this->assertFalse($config['hotels'][0]['enabled']);
    }

    // ───────────────────────── 地图写 ─────────────────────────

    public function testSaveMapCreatesWithStructuredMetaAndLegends(): void
    {
        $result = $this->service->saveMap(array(
            'mapKey'      => 'overview',
            'titleZh'     => '场馆总览',
            'titleEn'     => 'Overview',
            'badgeTextZh' => '全景',
            'badgeColor'  => 'blue',
            'image'       => 'https://cdn/x.png',
            'legends'     => array(
                array('filter' => 'entrance', 'labelZh' => '入口', 'labelEn' => 'Entrance'),
                array('filter' => '', 'labelZh' => '空过滤跳过'),
                array('filter' => 'dining', 'label' => array('zh' => '餐饮', 'en' => 'Dining')),
            ),
            'sortOrder'   => 3,
            'enabled'     => true,
        ));

        $this->assertSame('overview', $result['key']);
        $id  = (int) $result['id'];
        $this->assertGreaterThan(0, $id);

        $row = $this->repo->findFacility($id);
        $this->assertNotNull($row);
        $this->assertSame('map', $row['category']);
        $this->assertSame(array('zh' => '场馆总览', 'en' => 'Overview'), $row['name']);
        $this->assertSame('全景', $row['meta']['badge']['text']['zh']);
        $this->assertSame('blue', $row['meta']['badge']['color']);
        $this->assertSame('https://cdn/x.png', $row['meta']['image']);
        // 空 filter 的图例项被跳过 → 仅 2 条。
        $this->assertCount(2, $row['meta']['legends']);
        $this->assertSame('entrance', $row['meta']['legends'][0]['filter']);
        $this->assertSame('入口', $row['meta']['legends'][0]['label']['zh']);
        $this->assertSame('餐饮', $row['meta']['legends'][1]['label']['zh']);
        $this->assertSame(3, $row['sort_order']);
        $this->assertSame(1, $row['enabled']);
    }

    public function testSaveMapRequiresKeyAndTitle(): void
    {
        try {
            $this->service->saveMap(array('mapKey' => '', 'titleZh' => 'x'));
            $this->fail('expected BizException for empty mapKey');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }

        try {
            $this->service->saveMap(array('mapKey' => 'overview', 'titleZh' => '  '));
            $this->fail('expected BizException for empty title');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }
    }

    public function testSaveMapUpdateKeepsIdAndRejectsWrongCategoryOrMissing(): void
    {
        $this->repo->seedFacility('map', array('facility_id' => 1500, 'facility_key' => 'old', 'name' => array('zh' => '旧', 'en' => '')));
        $this->repo->seedFacility('marker', array('facility_id' => 1600, 'facility_key' => 'mk'));

        $result = $this->service->saveMap(array('id' => '1500', 'mapKey' => 'renamed', 'titleZh' => '新标题'));
        $this->assertSame('1500', $result['id']);
        $this->assertSame('renamed', $result['key']);
        $row = $this->repo->findFacility(1500);
        $this->assertSame('renamed', $row['facility_key']);
        $this->assertSame('map', $row['category']);

        // 用 map 接口改一个 marker → 404
        try {
            $this->service->saveMap(array('id' => '1600', 'mapKey' => 'x', 'titleZh' => 'x'));
            $this->fail('expected 404 for wrong category');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }

        // 不存在的 id → 404
        try {
            $this->service->saveMap(array('id' => '999999', 'mapKey' => 'x', 'titleZh' => 'x'));
            $this->fail('expected 404 for missing id');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }
    }

    // ───────────────────────── 标记写 ─────────────────────────

    public function testSaveMarkerBuildsMetaWithDimensionsOnlyWhenPositive(): void
    {
        $zone = $this->service->saveMarker(array(
            'markerKey' => 'zone-vc',
            'parentKey' => 'overview',
            'kind'      => 'zone',
            'labelZh'   => '创投区',
            'icon'      => '🏢',
            'color'     => 'blue',
            'top'       => 12.5,
            'left'      => 30,
            'width'     => 20,
            'height'    => 15,
        ));
        $zoneRow = $this->repo->findFacility((int) $zone['id']);
        $this->assertSame('marker', $zoneRow['category']);
        $this->assertSame('zone', $zoneRow['meta']['kind']);
        $this->assertSame(12.5, $zoneRow['meta']['top']);
        $this->assertSame(30, $zoneRow['meta']['left']);
        $this->assertSame(20, $zoneRow['meta']['width']);
        $this->assertSame(15, $zoneRow['meta']['height']);
        $this->assertSame('🏢', $zoneRow['meta']['icon']);
        $this->assertSame('blue', $zoneRow['meta']['color']);
        $this->assertSame(array('zh' => '创投区', 'en' => ''), $zoneRow['name']);

        // 热点：未给尺寸 → meta 不含 width/height；未给图标/颜色 → 不含 icon/color。
        $spot = $this->service->saveMarker(array(
            'markerKey' => 'gate',
            'parentKey' => 'overview',
            'kind'      => 'hotspot',
            'top'       => 5,
            'left'      => 5,
        ));
        $spotRow = $this->repo->findFacility((int) $spot['id']);
        $this->assertArrayNotHasKey('width', $spotRow['meta']);
        $this->assertArrayNotHasKey('height', $spotRow['meta']);
        $this->assertArrayNotHasKey('icon', $spotRow['meta']);
        $this->assertArrayNotHasKey('color', $spotRow['meta']);
        // 无标签 → name 为 null（清空可空列）。
        $this->assertNull($spotRow['name']);
    }

    public function testSaveMarkerRequiresParentAndKey(): void
    {
        try {
            $this->service->saveMarker(array('markerKey' => 'gate', 'parentKey' => ''));
            $this->fail('expected BizException for empty parentKey');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }

        try {
            $this->service->saveMarker(array('markerKey' => '', 'parentKey' => 'overview'));
            $this->fail('expected BizException for empty markerKey');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }
    }

    public function testSaveMarkerKindFallsBackToHotspot(): void
    {
        $r   = $this->service->saveMarker(array('markerKey' => 'x', 'parentKey' => 'overview', 'kind' => 'bogus', 'top' => 1, 'left' => 1));
        $row = $this->repo->findFacility((int) $r['id']);
        $this->assertSame('hotspot', $row['meta']['kind']);
    }

    // ───────────────────────── 服务写 ─────────────────────────

    public function testSaveServiceBuildsNameDescAndMeta(): void
    {
        $r = $this->service->saveService(array(
            'serviceKey' => 'medical',
            'nameZh'     => '医疗急救',
            'nameEn'     => 'Medical',
            'descZh'     => '一层东侧',
            'icon'       => '🚑',
            'iconColor'  => 'red',
        ));
        $row = $this->repo->findFacility((int) $r['id']);
        $this->assertSame('service', $row['category']);
        $this->assertSame(array('zh' => '医疗急救', 'en' => 'Medical'), $row['name']);
        $this->assertSame(array('zh' => '一层东侧', 'en' => ''), $row['description']);
        $this->assertSame('🚑', $row['meta']['icon']);
        $this->assertSame('red', $row['meta']['iconColor']);
    }

    public function testSaveServiceRequiresKeyAndName(): void
    {
        $this->expectException(BizException::class);
        $this->service->saveService(array('serviceKey' => 'medical', 'nameZh' => ''));
    }

    // ───────────────────────── 餐饮写 ─────────────────────────

    public function testSaveDiningCreatesWithOpenAndGroup(): void
    {
        $r = $this->service->saveDining(array(
            'group'     => 'outside',
            'nameZh'    => '街角咖啡',
            'metaZh'    => '步行 5 分钟',
            'icon'      => '☕',
            'iconColor' => 'orange',
            'isOpen'    => false,
            'sortOrder' => 2,
        ));
        $id  = (int) $r['id'];
        $row = $this->repo->findDining($id);
        $this->assertSame('outside', $row['group_type']);
        $this->assertSame(array('zh' => '街角咖啡', 'en' => ''), $row['name']);
        $this->assertSame('步行 5 分钟', $row['meta']['zh']);
        $this->assertSame('☕', $row['icon']);
        $this->assertSame(0, $row['is_open']);
        $this->assertSame(2, $row['sort_order']);
    }

    public function testSaveDiningGroupFallsBackToInsideAndRequiresName(): void
    {
        $r   = $this->service->saveDining(array('group' => 'bogus', 'nameZh' => '餐厅'));
        $row = $this->repo->findDining((int) $r['id']);
        $this->assertSame('inside', $row['group_type']);

        try {
            $this->service->saveDining(array('nameZh' => ''));
            $this->fail('expected BizException for empty name');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }
    }

    public function testSaveDiningUpdateMissingThrows404(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->saveDining(array('id' => '88888', 'nameZh' => '餐厅'));
    }

    // ───────────────────────── 酒店写 ─────────────────────────

    public function testSaveHotelCreatesWithAddressAndNavKeyword(): void
    {
        $r = $this->service->saveHotel(array(
            'nameZh'     => '国际饭店',
            'nameEn'     => 'Intl Hotel',
            'metaZh'     => '1.2km·驾车',
            'addressZh'  => '北京市朝阳区',
            'navKeyword' => '国际饭店',
            'enabled'    => true,
        ));
        $row = $this->repo->findHotel((int) $r['id']);
        $this->assertSame(array('zh' => '国际饭店', 'en' => 'Intl Hotel'), $row['name']);
        $this->assertSame('北京市朝阳区', $row['address']['zh']);
        $this->assertSame('国际饭店', $row['nav_keyword']);
        $this->assertSame(1, $row['enabled']);
    }

    public function testSaveHotelRequiresName(): void
    {
        $this->expectException(BizException::class);
        $this->service->saveHotel(array('nameZh' => '  '));
    }

    // ───────────────────────── 删除 ─────────────────────────

    public function testDeleteFacilityWithCategoryCheck(): void
    {
        $this->repo->seedFacility('map', array('facility_id' => 1700, 'facility_key' => 'm'));
        $this->repo->seedFacility('service', array('facility_id' => 1800, 'facility_key' => 's'));

        $r = $this->service->delete('map', '1700');
        $this->assertSame('map', $r['kind']);
        $this->assertSame('1700', $r['id']);
        $this->assertNull($this->repo->findFacility(1700));
        // 另一条未受影响。
        $this->assertNotNull($this->repo->findFacility(1800));

        // 用 marker 删 service → 类别不符 → 404。
        try {
            $this->service->delete('marker', '1800');
            $this->fail('expected 404 for category mismatch');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }
        $this->assertNotNull($this->repo->findFacility(1800));
    }

    public function testDeleteDiningAndHotel(): void
    {
        $this->repo->seedDining(array('dining_id' => 2500, 'name' => array('zh' => 'd', 'en' => '')));
        $this->repo->seedHotel(array('hotel_id' => 3500, 'name' => array('zh' => 'h', 'en' => '')));

        $this->service->delete('dining', '2500');
        $this->assertNull($this->repo->findDining(2500));

        $this->service->delete('hotel', '3500');
        $this->assertNull($this->repo->findHotel(3500));
    }

    public function testDeleteRejectsUnknownKindAndMissingResource(): void
    {
        try {
            $this->service->delete('bogus', '1');
            $this->fail('expected 422 for unknown kind');
        } catch (BizException $e) {
            $this->assertSame(Code::BIZ_ERROR, $e->getCode());
        }

        try {
            $this->service->delete('dining', '404040');
            $this->fail('expected 404 for missing dining');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }
    }
}
