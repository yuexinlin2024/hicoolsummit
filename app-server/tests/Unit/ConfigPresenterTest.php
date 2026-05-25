<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Config\ConfigPresenter;
use PHPUnit\Framework\TestCase;

final class ConfigPresenterTest extends TestCase
{
    public function testStageSerializesFullShapeWithRemark(): void
    {
        $api = ConfigPresenter::stage(array(
            'stage_id'   => 12,
            'name'       => array('zh' => '主舞台', 'en' => 'Main Stage'),
            'sort_order' => 3,
            'enabled'    => 1,
            'remark'     => '一层中庭',
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame(array('zh' => '主舞台', 'en' => 'Main Stage'), $api['name']);
        $this->assertSame(3, $api['sortOrder']);
        $this->assertTrue($api['enabled']);
        $this->assertSame('一层中庭', $api['remark']);
    }

    public function testStageDefaultsForMissingFields(): void
    {
        $api = ConfigPresenter::stage(array('stage_id' => 1, 'name' => null, 'enabled' => 0));

        $this->assertSame('1', $api['id']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['name']);
        $this->assertSame(0, $api['sortOrder']);
        $this->assertFalse($api['enabled']);
        $this->assertSame('', $api['remark']);
    }

    public function testAgendaCategorySerializesWithoutRemark(): void
    {
        $api = ConfigPresenter::agendaCategory(array(
            'category_id' => 4,
            'name'        => array('zh' => '圆桌', 'en' => 'Panel'),
            'sort_order'  => 2,
            'enabled'     => 1,
        ));

        $this->assertSame('4', $api['id']);
        $this->assertSame(array('zh' => '圆桌', 'en' => 'Panel'), $api['name']);
        $this->assertSame(2, $api['sortOrder']);
        $this->assertTrue($api['enabled']);
        $this->assertArrayNotHasKey('remark', $api);
    }
}
