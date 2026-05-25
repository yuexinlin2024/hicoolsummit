<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Venue\VenueAdminPresenter;
use PHPUnit\Framework\TestCase;

/**
 * US-111 场馆域后台序列化单测（DB 行 → admin 编辑契约：始终输出键、可翻译不降维、两类 meta 语义）。
 */
final class VenueAdminPresenterTest extends TestCase
{
    public function testMapSerializesBadgeImageLegendsAndFlags(): void
    {
        $api = VenueAdminPresenter::map(array(
            'facility_id'  => 12,
            'facility_key' => 'overview',
            'name'         => array('zh' => '总览', 'en' => 'Overview'),
            'meta'         => array(
                'badge'   => array('text' => array('zh' => '全景', 'en' => 'Pano'), 'color' => 'blue'),
                'image'   => 'https://cdn/o.png',
                'legends' => array(
                    array('filter' => 'entrance', 'label' => array('zh' => '入口', 'en' => 'Entrance')),
                ),
            ),
            'sort_order'   => 2,
            'enabled'      => 1,
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame('overview', $api['mapKey']);
        $this->assertSame(array('zh' => '总览', 'en' => 'Overview'), $api['title']);
        $this->assertSame(array('zh' => '全景', 'en' => 'Pano'), $api['badgeText']);
        $this->assertSame('blue', $api['badgeColor']);
        $this->assertSame('https://cdn/o.png', $api['image']);
        $this->assertCount(1, $api['legends']);
        $this->assertSame('entrance', $api['legends'][0]['filter']);
        $this->assertSame('入口', $api['legends'][0]['label']['zh']);
        $this->assertSame(2, $api['sortOrder']);
        $this->assertTrue($api['enabled']);
    }

    public function testMapEmitsAllKeysWhenMetaMissing(): void
    {
        $api = VenueAdminPresenter::map(array('facility_key' => 'bare'));

        $this->assertSame('', $api['id']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['title']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['badgeText']);
        $this->assertSame('', $api['badgeColor']);
        $this->assertSame('', $api['image']);
        $this->assertSame(array(), $api['legends']);
        $this->assertSame(0, $api['sortOrder']);
        $this->assertFalse($api['enabled']);
    }

    public function testMarkerSerializesMetaPreferredIconAndDimensions(): void
    {
        $api = VenueAdminPresenter::marker(array(
            'facility_id'  => 30,
            'facility_key' => 'zone-vc',
            'parent_key'   => 'overview',
            'name'         => array('zh' => '创投区', 'en' => 'VC'),
            'meta'         => array('kind' => 'zone', 'icon' => '🏢', 'color' => 'blue', 'top' => 12.5, 'left' => 30, 'width' => 20, 'height' => 15),
            'enabled'      => 1,
        ));

        $this->assertSame('zone-vc', $api['markerKey']);
        $this->assertSame('overview', $api['parentKey']);
        $this->assertSame('zone', $api['kind']);
        $this->assertSame(array('zh' => '创投区', 'en' => 'VC'), $api['label']);
        $this->assertSame('🏢', $api['icon']);
        $this->assertSame('blue', $api['color']);
        $this->assertSame(12.5, $api['top']);
        $this->assertSame(30, $api['left']);
        $this->assertSame(20, $api['width']);
        $this->assertSame(15, $api['height']);
        $this->assertTrue($api['enabled']);
    }

    public function testMarkerFallsBackToColumnIconAndDefaultKind(): void
    {
        $api = VenueAdminPresenter::marker(array(
            'facility_key' => 'gate',
            'parent_key'   => 'a1',
            'icon'         => '🚪',
            'icon_color'   => 'green',
            'meta'         => array('top' => 5, 'left' => 5),
        ));

        // kind 缺失 → hotspot；icon/color 回退专属列。
        $this->assertSame('hotspot', $api['kind']);
        $this->assertSame('🚪', $api['icon']);
        $this->assertSame('green', $api['color']);
        $this->assertSame(5, $api['top']);
        $this->assertSame(0, $api['width']);
        $this->assertSame(0, $api['height']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['label']);
    }

    public function testServiceSerializesNameDescAndIcon(): void
    {
        $api = VenueAdminPresenter::service(array(
            'facility_id'  => 40,
            'facility_key' => 'medical',
            'name'         => array('zh' => '医疗', 'en' => 'Medical'),
            'description'  => array('zh' => '一层', 'en' => 'F1'),
            'meta'         => array('icon' => '🚑', 'iconColor' => 'red'),
            'sort_order'   => 1,
            'enabled'      => 0,
        ));

        $this->assertSame('40', $api['id']);
        $this->assertSame('medical', $api['serviceKey']);
        $this->assertSame(array('zh' => '医疗', 'en' => 'Medical'), $api['name']);
        $this->assertSame(array('zh' => '一层', 'en' => 'F1'), $api['desc']);
        $this->assertSame('🚑', $api['icon']);
        $this->assertSame('red', $api['iconColor']);
        $this->assertSame(1, $api['sortOrder']);
        $this->assertFalse($api['enabled']);
    }

    public function testDiningSerializesGroupOpenAndMeta(): void
    {
        $api = VenueAdminPresenter::dining(array(
            'dining_id'  => 50,
            'group_type' => 'outside',
            'name'       => array('zh' => '咖啡', 'en' => 'Cafe'),
            'meta'       => array('zh' => '步行 5 分钟', 'en' => '5 min walk'),
            'icon'       => '☕',
            'icon_color' => 'orange',
            'is_open'    => 0,
            'sort_order' => 3,
        ));

        $this->assertSame('50', $api['id']);
        $this->assertSame('outside', $api['group']);
        $this->assertSame(array('zh' => '咖啡', 'en' => 'Cafe'), $api['name']);
        $this->assertSame('步行 5 分钟', $api['meta']['zh']);
        $this->assertSame('☕', $api['icon']);
        $this->assertSame('orange', $api['iconColor']);
        $this->assertFalse($api['open']);
        $this->assertSame(3, $api['sortOrder']);
    }

    public function testHotelSerializesAddressAndNavKeyword(): void
    {
        $api = VenueAdminPresenter::hotel(array(
            'hotel_id'    => 60,
            'name'        => array('zh' => '国际饭店', 'en' => 'Intl Hotel'),
            'meta'        => array('zh' => '1.2km', 'en' => '1.2km'),
            'address'     => array('zh' => '朝阳区', 'en' => 'Chaoyang'),
            'nav_keyword' => '国际饭店',
            'sort_order'  => 1,
            'enabled'     => 1,
        ));

        $this->assertSame('60', $api['id']);
        $this->assertSame(array('zh' => '国际饭店', 'en' => 'Intl Hotel'), $api['name']);
        $this->assertSame('朝阳区', $api['address']['zh']);
        $this->assertSame('国际饭店', $api['navKeyword']);
        $this->assertSame(1, $api['sortOrder']);
        $this->assertTrue($api['enabled']);
    }

    public function testHotelEmitsKeysWhenOptionalFieldsMissing(): void
    {
        $api = VenueAdminPresenter::hotel(array('name' => array('zh' => '酒店', 'en' => '')));

        $this->assertSame('', $api['id']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['address']);
        $this->assertSame('', $api['navKeyword']);
        $this->assertFalse($api['enabled']);
    }
}
