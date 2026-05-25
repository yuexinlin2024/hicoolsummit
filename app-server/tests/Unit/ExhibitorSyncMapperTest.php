<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exhibitor\ExhibitorSyncMapper;
use PHPUnit\Framework\TestCase;

final class ExhibitorSyncMapperTest extends TestCase
{
    public function testMapsFullItem(): void
    {
        $attrs = ExhibitorSyncMapper::map(array(
            'source_id'     => 'OLD-1',
            'name'          => array('zh' => '星河', 'en' => 'Galaxy'),
            'logo'          => 'https://cdn/logo.png',
            'description'   => '简介',
            'category'      => 'startup',
            'venue'         => 'A 馆',
            'booth'         => 'A-1',
            'status'        => 'published',
            'website'       => 'https://galaxy.example',
            'video'         => 'https://cdn/v.mp4',
            'email'         => 'hi@galaxy.example',
            'contact'       => '王经理',
            'phone'         => '+8613800000000',
        ));

        $this->assertNotNull($attrs);
        $this->assertSame('OLD-1', $attrs['source_exhibitor_id']);
        $this->assertSame(array('zh' => '星河', 'en' => 'Galaxy'), $attrs['name']);
        $this->assertSame('https://cdn/logo.png', $attrs['logo']);
        $this->assertSame(array('zh' => '简介', 'en' => ''), $attrs['intro']);
        $this->assertSame('startup', $attrs['category']);
        $this->assertSame('A-1', $attrs['booth_no']);
        $this->assertSame('approved', $attrs['audit_status']);
        $this->assertSame(1, $attrs['publish_status']);
        $this->assertSame('https://galaxy.example', $attrs['website']);
        $this->assertSame('+8613800000000', $attrs['contact_phone']);
    }

    public function testReturnsNullWhenMissingSourceId(): void
    {
        $this->assertNull(ExhibitorSyncMapper::map(array('name' => '甲')));
    }

    public function testReturnsNullWhenMissingName(): void
    {
        $this->assertNull(ExhibitorSyncMapper::map(array('source_id' => 'OLD-1')));
    }

    public function testReturnsNullForNonArray(): void
    {
        $this->assertNull(ExhibitorSyncMapper::map('not-an-array'));
    }

    public function testStatusConversionRejected(): void
    {
        $attrs = ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲', 'status' => 'disabled'));
        $this->assertSame('rejected', $attrs['audit_status']);
        $this->assertSame(0, $attrs['publish_status']);
    }

    public function testStatusConversionUnknownDefaultsToPending(): void
    {
        $attrs = ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲', 'status' => 'whatever'));
        $this->assertSame('pending', $attrs['audit_status']);
        $this->assertSame(0, $attrs['publish_status']);
    }

    public function testApprovedButNotPublishedKeepsPublishZero(): void
    {
        // approved 同义词但非「已上线」→ publish_status=0（需运营手动发布）。
        $attrs = ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲', 'status' => 'approved'));
        $this->assertSame('approved', $attrs['audit_status']);
        $this->assertSame(0, $attrs['publish_status']);
    }

    public function testCategoryAliasMapping(): void
    {
        $this->assertSame('investor', ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲', 'category' => 'VC'))['category']);
        $this->assertSame('leading', ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲', 'category' => 'enterprise'))['category']);
        $this->assertNull(ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲', 'category' => 'mystery'))['category']);
    }

    public function testNameZhFallsBackToEnWhenZhMissing(): void
    {
        $attrs = ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => array('en' => 'OnlyEn')));
        $this->assertSame(array('zh' => 'OnlyEn', 'en' => 'OnlyEn'), $attrs['name']);
    }

    public function testSingleLangKeyFallback(): void
    {
        $attrs = ExhibitorSyncMapper::map(array(
            'source_id' => 'X',
            'name_zh'   => '中文名',
            'name_en'   => 'English Name',
        ));
        $this->assertSame(array('zh' => '中文名', 'en' => 'English Name'), $attrs['name']);
    }

    public function testEmptyOptionalFieldsBecomeNull(): void
    {
        $attrs = ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '甲'));
        $this->assertNull($attrs['logo']);
        $this->assertNull($attrs['intro']);
        $this->assertNull($attrs['category']);
        $this->assertNull($attrs['website']);
        $this->assertNull($attrs['contact_name']);
    }

    public function testJsonStringMultilangName(): void
    {
        $attrs = ExhibitorSyncMapper::map(array('source_id' => 'X', 'name' => '{"zh":"中","en":"EN"}'));
        $this->assertSame(array('zh' => '中', 'en' => 'EN'), $attrs['name']);
    }
}
