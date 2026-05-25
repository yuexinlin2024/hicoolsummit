<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Venue\VenuePresenter;
use PHPUnit\Framework\TestCase;

final class VenuePresenterTest extends TestCase
{
    // ---- mapToApi ----

    public function testMapToApiBuildsContractAndGroupsMarkersByParentKey(): void
    {
        $mapRow = array(
            'facility_id'  => 1,
            'facility_key' => 'overview',
            'name'         => array('zh' => '总览图', 'en' => 'Overview'),
            'meta'         => array(
                'badge'   => array('text' => array('zh' => '全景', 'en' => 'Panorama'), 'color' => '#6366f1'),
                'image'   => '/static/venue/zhaqu1.png',
                'legends' => array(
                    array('filter' => 'entrance', 'label' => array('zh' => '出入口', 'en' => 'Entrances')),
                ),
            ),
        );
        $markerRows = array(
            array('facility_key' => 'entrance', 'parent_key' => 'overview', 'name' => array('zh' => '北1门', 'en' => 'North Gate 1'), 'meta' => array('kind' => 'hotspot', 'icon' => '🚪', 'top' => 3, 'left' => 82)),
            // 属于另一张图，应被排除
            array('facility_key' => 'zone-vc', 'parent_key' => 'a2', 'name' => array('zh' => '国际创投展区'), 'meta' => array('kind' => 'zone', 'color' => 'blue', 'top' => 48, 'left' => 8, 'width' => 18, 'height' => 42)),
        );

        $map = VenuePresenter::mapToApi($mapRow, $markerRows);

        $this->assertSame('overview', $map['id']);
        $this->assertSame(array('zh' => '总览图', 'en' => 'Overview'), $map['title']);
        $this->assertSame(array('zh' => '全景', 'en' => 'Panorama'), $map['badge']['text']);
        $this->assertSame('#6366f1', $map['badge']['color']);
        $this->assertSame('/static/venue/zhaqu1.png', $map['image']);
        $this->assertCount(1, $map['legends']);
        $this->assertSame('entrance', $map['legends'][0]['filter']);
        $this->assertSame(array('zh' => '出入口', 'en' => 'Entrances'), $map['legends'][0]['label']);
        // 仅归属 overview 的标记进入本图（a2 的 zone 被排除）。
        $this->assertCount(1, $map['markers']);
        $this->assertSame('entrance', $map['markers'][0]['type']);
    }

    public function testMapToApiEmptyMetaYieldsEmptyBadgeImageLegends(): void
    {
        $map = VenuePresenter::mapToApi(array('facility_key' => 'a1', 'name' => array('zh' => 'A1馆')), array());

        $this->assertSame('a1', $map['id']);
        $this->assertSame(array('zh' => '', 'en' => ''), $map['badge']['text']);
        $this->assertSame('', $map['badge']['color']);
        $this->assertSame('', $map['image']);
        $this->assertSame(array(), $map['legends']);
        $this->assertSame(array(), $map['markers']);
    }

    // ---- markerToApi ----

    public function testMarkerHotspotWithLabelIconAndCoords(): void
    {
        $marker = VenuePresenter::markerToApi(array(
            'facility_key' => 'entrance',
            'name'         => array('zh' => '北1门', 'en' => 'North Gate 1'),
            'meta'         => array('kind' => 'hotspot', 'icon' => '🚪', 'top' => 3, 'left' => 82),
        ));

        $this->assertSame('entrance', $marker['type']);
        $this->assertSame('hotspot', $marker['kind']);
        $this->assertSame(array('zh' => '北1门', 'en' => 'North Gate 1'), $marker['label']);
        $this->assertSame('🚪', $marker['icon']);
        $this->assertSame(3, $marker['top']);
        $this->assertSame(82, $marker['left']);
        $this->assertArrayNotHasKey('color', $marker);
        $this->assertArrayNotHasKey('width', $marker);
        $this->assertArrayNotHasKey('height', $marker);
    }

    public function testMarkerZoneWithColorAndSize(): void
    {
        $marker = VenuePresenter::markerToApi(array(
            'facility_key' => 'zone-vc',
            'name'         => array('zh' => '国际创投展区', 'en' => 'Intl Venture Capital'),
            'meta'         => array('kind' => 'zone', 'color' => 'blue', 'top' => 48, 'left' => 8, 'width' => 18, 'height' => 42),
        ));

        $this->assertSame('zone', $marker['kind']);
        $this->assertSame('blue', $marker['color']);
        $this->assertSame(18, $marker['width']);
        $this->assertSame(42, $marker['height']);
        $this->assertArrayNotHasKey('icon', $marker);
    }

    public function testMarkerWithoutNameOmitsLabel(): void
    {
        // 原型 A1 区域无 zone-name → label 省略。
        $marker = VenuePresenter::markerToApi(array(
            'facility_key' => 'main-hall',
            'name'         => null,
            'meta'         => array('kind' => 'zone', 'color' => 'pink', 'top' => 18, 'left' => 53, 'width' => 28, 'height' => 64),
        ));

        $this->assertArrayNotHasKey('label', $marker);
        $this->assertSame('main-hall', $marker['type']);
    }

    public function testMarkerKindDefaultsToHotspotAndCoordsDefaultZero(): void
    {
        $marker = VenuePresenter::markerToApi(array('facility_key' => 'x', 'meta' => array()));

        $this->assertSame('hotspot', $marker['kind']);
        $this->assertSame(0, $marker['top']);
        $this->assertSame(0, $marker['left']);
    }

    public function testMarkerDecodesJsonStringMetaAndCoercesNumericStrings(): void
    {
        // DB 边界未解码时（裸 JSON 串）+ 坐标为字符串数字 → asArray 解码 + num 归一。
        $marker = VenuePresenter::markerToApi(array(
            'facility_key' => 'dining',
            'name'         => '{"zh":"餐饮","en":"Dining"}',
            'meta'         => '{"kind":"hotspot","icon":"🍴","top":"34","left":"58.5"}',
        ));

        $this->assertSame(array('zh' => '餐饮', 'en' => 'Dining'), $marker['label']);
        $this->assertSame('🍴', $marker['icon']);
        $this->assertSame(34, $marker['top']);
        $this->assertSame(58.5, $marker['left']);
    }

    // ---- diningToApi ----

    public function testDiningToApiKeepsLangTextAndOpenFlag(): void
    {
        $dining = VenuePresenter::diningToApi(array(
            'dining_id'  => 11,
            'group_type' => 'inside',
            'name'       => array('zh' => '主餐厅', 'en' => 'Main Restaurant'),
            'meta'       => array('zh' => 'Hall B 1F · 11:00-14:00', 'en' => 'Hall B 1F · 11:00-14:00'),
            'icon'       => '🍜',
            'icon_color' => 'orange',
            'is_open'    => 1,
        ));

        $this->assertSame('11', $dining['id']);
        $this->assertSame('inside', $dining['group']);
        $this->assertSame(array('zh' => '主餐厅', 'en' => 'Main Restaurant'), $dining['name']);
        $this->assertSame(array('zh' => 'Hall B 1F · 11:00-14:00', 'en' => 'Hall B 1F · 11:00-14:00'), $dining['meta']);
        $this->assertSame('🍜', $dining['icon']);
        $this->assertSame('orange', $dining['iconColor']);
        $this->assertTrue($dining['open']);
    }

    public function testDiningClosedFlagsAsGrayState(): void
    {
        // AC#2：关闭餐饮以灰态标识下发（open=false），仍返回（不删除）。
        $dining = VenuePresenter::diningToApi(array('dining_id' => 9, 'group_type' => 'outside', 'name' => array('zh' => '必胜客'), 'is_open' => 0));

        $this->assertSame('outside', $dining['group']);
        $this->assertFalse($dining['open']);
    }

    // ---- hotelToApi ----

    public function testHotelToApiBuildsContract(): void
    {
        $hotel = VenuePresenter::hotelToApi(array(
            'hotel_id'    => 3,
            'name'        => array('zh' => '北京国际饭店', 'en' => 'Beijing International Hotel'),
            'meta'        => array('zh' => '距会场 500m · 步行约7分钟', 'en' => '500m · 7 min walk'),
            'address'     => array('zh' => '朝阳区建国门内大街9号', 'en' => 'No.9 Jianguomennei St'),
            'nav_keyword' => '北京国际饭店',
        ));

        $this->assertSame('3', $hotel['id']);
        $this->assertSame(array('zh' => '北京国际饭店', 'en' => 'Beijing International Hotel'), $hotel['name']);
        $this->assertSame(array('zh' => '距会场 500m · 步行约7分钟', 'en' => '500m · 7 min walk'), $hotel['meta']);
        $this->assertSame(array('zh' => '朝阳区建国门内大街9号', 'en' => 'No.9 Jianguomennei St'), $hotel['address']);
        $this->assertSame('北京国际饭店', $hotel['navKeyword']);
    }

    // ---- serviceToApi ----

    public function testServiceToApiPrefersMetaIconThenColumn(): void
    {
        // meta.icon/iconColor 优先。
        $fromMeta = VenuePresenter::serviceToApi(array(
            'facility_id'  => 5,
            'facility_key' => 'medical',
            'name'         => array('zh' => '医疗急救', 'en' => 'Medical Aid'),
            'description'  => array('zh' => '急救站位于 Hall A 东侧', 'en' => 'First-aid at Hall A East'),
            'meta'         => array('icon' => '🏥', 'iconColor' => 'red'),
        ));

        $this->assertSame('5', $fromMeta['id']);
        $this->assertSame('medical', $fromMeta['type']);
        $this->assertSame(array('zh' => '医疗急救', 'en' => 'Medical Aid'), $fromMeta['name']);
        $this->assertSame(array('zh' => '急救站位于 Hall A 东侧', 'en' => 'First-aid at Hall A East'), $fromMeta['desc']);
        $this->assertSame('🏥', $fromMeta['icon']);
        $this->assertSame('red', $fromMeta['iconColor']);
    }

    public function testServiceToApiFallsBackToDedicatedColumns(): void
    {
        // meta 无 icon/iconColor 时回退专属列 icon / icon_color。
        $fromColumns = VenuePresenter::serviceToApi(array(
            'facility_id'  => 6,
            'facility_key' => 'lost',
            'name'         => array('zh' => '失物招领'),
            'description'  => array('zh' => '登记失物或查询认领'),
            'icon'         => '📦',
            'icon_color'   => 'yellow',
            'meta'         => array(),
        ));

        $this->assertSame('📦', $fromColumns['icon']);
        $this->assertSame('yellow', $fromColumns['iconColor']);
    }
}
