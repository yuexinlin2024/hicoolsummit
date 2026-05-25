<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cooperation\CooperationEntryPresenter;
use PHPUnit\Framework\TestCase;

final class CooperationEntryPresenterTest extends TestCase
{
    public function testMapsRowToCamelCaseContractKeepingLangText(): void
    {
        $entry = CooperationEntryPresenter::toApi(array(
            'entry_key'  => 'become_exhibitor',
            'title'      => array('zh' => '成为峰会展商', 'en' => 'Become an Exhibitor'),
            'subtitle'   => array('zh' => '申请展位', 'en' => 'Apply for a booth'),
            'help_text'  => array('zh' => '审核约 3 个工作日', 'en' => 'Reviewed soon'),
            'icon'       => 'briefcase',
            'link'       => '/pages/cooperation/exhibitor',
            'visible'    => 1,
            'sort_order' => 2,
        ));

        $this->assertSame('become_exhibitor', $entry['type']);
        $this->assertSame(array('zh' => '成为峰会展商', 'en' => 'Become an Exhibitor'), $entry['title']);
        $this->assertSame(array('zh' => '申请展位', 'en' => 'Apply for a booth'), $entry['desc']);
        $this->assertSame(array('zh' => '审核约 3 个工作日', 'en' => 'Reviewed soon'), $entry['helpText']);
        $this->assertSame('briefcase', $entry['icon']);
        $this->assertSame('/pages/cooperation/exhibitor', $entry['link']);
        $this->assertTrue($entry['visible']);
        $this->assertSame(2, $entry['sortOrder']);
    }

    public function testDecodesJsonStringLangTextColumns(): void
    {
        // DB 边界未解码时（裸 JSON 串）也应归一为 {zh,en}（Lang::normalize 兜底）。
        $entry = CooperationEntryPresenter::toApi(array(
            'entry_key'  => 'roadshow',
            'title'      => '{"zh":"参加项目路演","en":"Join the Roadshow"}',
            'link'       => '/r',
            'visible'    => 1,
            'sort_order' => 0,
        ));

        $this->assertSame(array('zh' => '参加项目路演', 'en' => 'Join the Roadshow'), $entry['title']);
    }

    public function testOmitsOptionalKeysWhenEmpty(): void
    {
        $entry = CooperationEntryPresenter::toApi(array(
            'entry_key'  => 'sponsor',
            'title'      => array('zh' => '成为合作伙伴', 'en' => 'Become a Partner'),
            'subtitle'   => null,
            'help_text'  => null,
            'icon'       => '',
            'link'       => '/s',
            'visible'    => 0,
            'sort_order' => 5,
        ));

        $this->assertArrayNotHasKey('desc', $entry);
        $this->assertArrayNotHasKey('helpText', $entry);
        $this->assertArrayNotHasKey('icon', $entry);
        $this->assertFalse($entry['visible']);
        $this->assertSame(5, $entry['sortOrder']);
    }

    public function testVisibleAndSortOrderTypeCoercion(): void
    {
        $entry = CooperationEntryPresenter::toApi(array(
            'entry_key'  => 'product',
            'title'      => array('zh' => '发布新产品'),
            'link'       => '/p',
            'visible'    => '1',
            'sort_order' => '3',
        ));

        $this->assertTrue($entry['visible']);
        $this->assertSame(3, $entry['sortOrder']);
    }
}
