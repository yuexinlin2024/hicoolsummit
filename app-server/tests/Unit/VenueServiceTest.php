<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Venue\VenueService;
use App\Tests\Support\InMemoryVenueRepository;
use PHPUnit\Framework\TestCase;

final class VenueServiceTest extends TestCase
{
    private InMemoryVenueRepository $venue;

    protected function setUp(): void
    {
        $this->venue = new InMemoryVenueRepository();
    }

    private function service(): VenueService
    {
        return new VenueService($this->venue);
    }

    public function testEmptyRepositoryYieldsEmptyConfigSections(): void
    {
        $config = $this->service()->config();

        $this->assertSame(array('maps' => array(), 'dining' => array(), 'hotels' => array(), 'services' => array()), $config);
    }

    public function testConfigAssemblesAllSections(): void
    {
        $this->venue->seedMap(array('facility_key' => 'overview', 'name' => array('zh' => '总览图', 'en' => 'Overview'), 'sort_order' => 1, 'meta' => array('image' => '/static/venue/zhaqu1.png')));
        $this->venue->seedMarker(array('facility_key' => 'entrance', 'parent_key' => 'overview', 'name' => array('zh' => '北1门'), 'sort_order' => 1, 'meta' => array('kind' => 'hotspot', 'icon' => '🚪', 'top' => 3, 'left' => 82)));
        $this->venue->seedDining(array('group_type' => 'inside', 'name' => array('zh' => '主餐厅'), 'sort_order' => 1, 'is_open' => 1));
        $this->venue->seedHotel(array('name' => array('zh' => '北京国际饭店'), 'nav_keyword' => '北京国际饭店', 'sort_order' => 1));
        $this->venue->seedService(array('facility_key' => 'medical', 'name' => array('zh' => '医疗急救'), 'sort_order' => 1, 'meta' => array('icon' => '🏥', 'iconColor' => 'red')));

        $config = $this->service()->config();

        $this->assertCount(1, $config['maps']);
        $this->assertCount(1, $config['dining']);
        $this->assertCount(1, $config['hotels']);
        $this->assertCount(1, $config['services']);
        $this->assertSame('overview', $config['maps'][0]['id']);
        $this->assertSame('medical', $config['services'][0]['type']);
    }

    public function testMarkersGroupedToOwningMapByParentKey(): void
    {
        $this->venue->seedMap(array('facility_key' => 'a1', 'name' => array('zh' => 'A1馆'), 'sort_order' => 1));
        $this->venue->seedMap(array('facility_key' => 'a2', 'name' => array('zh' => 'A2馆'), 'sort_order' => 2));
        $this->venue->seedMarker(array('facility_key' => 'main-hall', 'parent_key' => 'a1', 'sort_order' => 1, 'meta' => array('kind' => 'zone', 'color' => 'pink', 'top' => 18, 'left' => 53, 'width' => 28, 'height' => 64)));
        $this->venue->seedMarker(array('facility_key' => 'zone-vc', 'parent_key' => 'a2', 'name' => array('zh' => '国际创投'), 'sort_order' => 1, 'meta' => array('kind' => 'zone', 'color' => 'blue', 'top' => 48, 'left' => 8)));
        $this->venue->seedMarker(array('facility_key' => 'zone-tech', 'parent_key' => 'a2', 'name' => array('zh' => '科技集群'), 'sort_order' => 2, 'meta' => array('kind' => 'zone', 'color' => 'purple', 'top' => 48, 'left' => 27)));

        $config = $this->service()->config();

        $this->assertSame('a1', $config['maps'][0]['id']);
        $this->assertCount(1, $config['maps'][0]['markers']);
        $this->assertSame('main-hall', $config['maps'][0]['markers'][0]['type']);
        $this->assertSame('a2', $config['maps'][1]['id']);
        $this->assertCount(2, $config['maps'][1]['markers']);
        // 标记在图内按 sort_order 升序。
        $this->assertSame('zone-vc', $config['maps'][1]['markers'][0]['type']);
        $this->assertSame('zone-tech', $config['maps'][1]['markers'][1]['type']);
    }

    public function testDisabledFacilitiesAndHotelsFilteredOut(): void
    {
        $this->venue->seedMap(array('facility_key' => 'overview', 'name' => array('zh' => '总览图'), 'sort_order' => 1, 'enabled' => 1));
        $this->venue->seedMap(array('facility_key' => 'hidden', 'name' => array('zh' => '隐藏图'), 'sort_order' => 2, 'enabled' => 0));
        $this->venue->seedService(array('facility_key' => 'medical', 'name' => array('zh' => '医疗'), 'enabled' => 1));
        $this->venue->seedService(array('facility_key' => 'off', 'name' => array('zh' => '停用服务'), 'enabled' => 0));
        $this->venue->seedHotel(array('name' => array('zh' => '在用酒店'), 'enabled' => 1));
        $this->venue->seedHotel(array('name' => array('zh' => '下架酒店'), 'enabled' => 0));

        $config = $this->service()->config();

        $this->assertCount(1, $config['maps']);
        $this->assertSame('overview', $config['maps'][0]['id']);
        $this->assertCount(1, $config['services']);
        $this->assertSame('medical', $config['services'][0]['type']);
        $this->assertCount(1, $config['hotels']);
        $this->assertSame(array('zh' => '在用酒店', 'en' => ''), $config['hotels'][0]['name']);
    }

    public function testDisabledMarkerNotAttachedToMap(): void
    {
        $this->venue->seedMap(array('facility_key' => 'overview', 'name' => array('zh' => '总览图'), 'sort_order' => 1));
        $this->venue->seedMarker(array('facility_key' => 'entrance', 'parent_key' => 'overview', 'sort_order' => 1, 'enabled' => 1, 'meta' => array('kind' => 'hotspot', 'top' => 3, 'left' => 82)));
        $this->venue->seedMarker(array('facility_key' => 'ghost', 'parent_key' => 'overview', 'sort_order' => 2, 'enabled' => 0, 'meta' => array('kind' => 'hotspot', 'top' => 5, 'left' => 5)));

        $config = $this->service()->config();

        $this->assertCount(1, $config['maps'][0]['markers']);
        $this->assertSame('entrance', $config['maps'][0]['markers'][0]['type']);
    }

    public function testDiningReturnsAllIncludingClosedSortedInsideBeforeOutside(): void
    {
        // 餐饮无 enabled 过滤：关闭项仍返回（open=false 灰态，AC#2）；按 group_type、sort_order 升序。
        $this->venue->seedDining(array('group_type' => 'outside', 'name' => array('zh' => '馆外1'), 'sort_order' => 1, 'is_open' => 0));
        $this->venue->seedDining(array('group_type' => 'inside', 'name' => array('zh' => '馆内2'), 'sort_order' => 2, 'is_open' => 1));
        $this->venue->seedDining(array('group_type' => 'inside', 'name' => array('zh' => '馆内1'), 'sort_order' => 1, 'is_open' => 1));

        $dining = $this->service()->config()['dining'];

        $this->assertCount(3, $dining);
        // inside（按 sort_order 升序）在前，outside 在后。
        $this->assertSame(array('zh' => '馆内1', 'en' => ''), $dining[0]['name']);
        $this->assertSame(array('zh' => '馆内2', 'en' => ''), $dining[1]['name']);
        $this->assertSame('outside', $dining[2]['group']);
        $this->assertFalse($dining[2]['open']);
    }

    public function testMapsSortedBySortOrder(): void
    {
        $this->venue->seedMap(array('facility_key' => 'a2', 'name' => array('zh' => 'A2馆'), 'sort_order' => 3));
        $this->venue->seedMap(array('facility_key' => 'overview', 'name' => array('zh' => '总览图'), 'sort_order' => 1));
        $this->venue->seedMap(array('facility_key' => 'a1', 'name' => array('zh' => 'A1馆'), 'sort_order' => 2));

        $maps = $this->service()->config()['maps'];

        $this->assertSame(array('overview', 'a1', 'a2'), array_map(static fn (array $m): string => $m['id'], $maps));
    }
}
