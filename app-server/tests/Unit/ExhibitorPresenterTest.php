<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exhibitor\ExhibitorPresenter;
use PHPUnit\Framework\TestCase;

/**
 * {@see ExhibitorPresenter} 序列化单测：DB 行 → 前端 Exhibitor / ExhibitorDetail / Product 契约。
 *
 * 覆盖：camelCase 映射、多语言不降维（{zh,en} 保留）、可选字段空值省略键、分类/审核状态归一、
 * 二维码/展品列表、布展须知门控与收藏态键的输出条件。
 */
final class ExhibitorPresenterTest extends TestCase
{
    /** 信息齐全的展商行（JSON 列以解码后的 PHP 数组提供，同生产 decodeJsonColumns 边界）。 */
    private function fullRow(): array
    {
        return array(
            'exhibitor_id'    => 7,
            'name'            => array('zh' => '智造未来', 'en' => 'SmartMfg'),
            'logo'            => 'https://cdn/logo.png',
            'intro'           => array('zh' => '工业智能方案', 'en' => 'Industrial AI'),
            'category'        => 'leading',
            'venue_name'      => array('zh' => 'A 馆', 'en' => 'Hall A'),
            'booth_no'        => 'A02',
            'audit_status'    => 'approved',
            'publish_status'  => 1,
            'sort_order'      => 3,
            'bound_user_id'   => 88,
            'video_url'       => 'https://cdn/v.mp4',
            'video_cover'     => 'https://cdn/cover.jpg',
            'website'         => 'https://example.com',
            'public_email'    => 'contact@example.com',
            'contact_name'    => array('zh' => '展务对接', 'en' => 'Liaison'),
            'contact_phone'   => '400-100-2026',
            'qr_code'         => array(
                array('label' => array('zh' => '微信公众号', 'en' => 'WeChat'), 'image' => 'https://cdn/qr1.png'),
                array('label' => array('zh' => '小程序', 'en' => 'Mini')),
            ),
            'setup_guide_doc' => array('zh' => 'https://cdn/guide-zh.pdf', 'en' => 'https://cdn/guide-en.pdf'),
        );
    }

    // ---- summary（列表项 / 公司头部公共字段） ----

    public function testSummaryMapsCoreFieldsCamelCase(): void
    {
        $api = ExhibitorPresenter::summary($this->fullRow());

        $this->assertSame('7', $api['id']);
        $this->assertSame(array('zh' => '智造未来', 'en' => 'SmartMfg'), $api['name']);
        $this->assertSame('https://cdn/logo.png', $api['logo']);
        $this->assertSame('leading', $api['category']);
        $this->assertSame('approved', $api['auditStatus']);
        $this->assertTrue($api['publishStatus']);
        $this->assertSame(3, $api['sortOrder']);
        $this->assertSame(array('zh' => '工业智能方案', 'en' => 'Industrial AI'), $api['intro']);
        $this->assertSame('A02', $api['boothNo']);
        $this->assertSame(array('zh' => 'A 馆', 'en' => 'Hall A'), $api['venueName']);
    }

    public function testSummaryOmitsEmptyOptionalFields(): void
    {
        $api = ExhibitorPresenter::summary(array(
            'exhibitor_id'   => 2,
            'name'           => array('zh' => '绿能科技', 'en' => 'GreenEnergy'),
            'logo'           => '',
            'category'       => 'startup',
            'audit_status'   => 'approved',
            'publish_status' => 1,
            'sort_order'     => 2,
        ));

        $this->assertSame('', $api['logo']);
        $this->assertArrayNotHasKey('intro', $api);
        $this->assertArrayNotHasKey('boothNo', $api);
        $this->assertArrayNotHasKey('venueName', $api);
    }

    public function testSummaryCategoryFallbackForUnknown(): void
    {
        $row = $this->fullRow();
        $row['category'] = 'unknown_cat';
        $this->assertSame('startup', ExhibitorPresenter::summary($row)['category']);

        $row['category'] = null;
        $this->assertSame('startup', ExhibitorPresenter::summary($row)['category']);
    }

    public function testSummaryPreservesLangTextNotDowngraded(): void
    {
        // 多语言不降维：name 始终是 {zh,en} 对象，不被序列化为单语言串。
        $api = ExhibitorPresenter::summary($this->fullRow());
        $this->assertIsArray($api['name']);
        $this->assertArrayHasKey('zh', $api['name']);
        $this->assertArrayHasKey('en', $api['name']);
    }

    // ---- detail（视频/官网/联系方式 + 展品 + 收藏 + 布展须知门控） ----

    public function testDetailIncludesContactVideoAndQrs(): void
    {
        $api = ExhibitorPresenter::detail($this->fullRow(), array(), false, false);

        $this->assertSame('https://cdn/v.mp4', $api['video']);
        $this->assertSame('https://cdn/cover.jpg', $api['videoCover']);
        $this->assertSame('https://example.com', $api['website']);
        $this->assertSame('contact@example.com', $api['email']);
        $this->assertSame(array('zh' => '展务对接', 'en' => 'Liaison'), $api['contactName']);
        $this->assertSame('400-100-2026', $api['contactPhone']);
        $this->assertCount(2, $api['qrs']);
        $this->assertSame(array('zh' => '微信公众号', 'en' => 'WeChat'), $api['qrs'][0]['label']);
        $this->assertSame('https://cdn/qr1.png', $api['qrs'][0]['image']);
        // 第二个二维码无 image → 省略该键。
        $this->assertArrayNotHasKey('image', $api['qrs'][1]);
    }

    public function testDetailOmitsOptionalContactFieldsWhenEmpty(): void
    {
        $row = array(
            'exhibitor_id'   => 2,
            'name'           => array('zh' => '绿能科技', 'en' => 'GreenEnergy'),
            'logo'           => 'https://cdn/l2.png',
            'category'       => 'startup',
            'audit_status'   => 'approved',
            'publish_status' => 1,
            'sort_order'     => 2,
        );

        $api = ExhibitorPresenter::detail($row, array(), false, null);

        $this->assertArrayNotHasKey('video', $api);
        $this->assertArrayNotHasKey('videoCover', $api);
        $this->assertArrayNotHasKey('website', $api);
        $this->assertArrayNotHasKey('email', $api);
        $this->assertArrayNotHasKey('contactName', $api);
        $this->assertArrayNotHasKey('contactPhone', $api);
        $this->assertArrayNotHasKey('qrs', $api);
        $this->assertArrayNotHasKey('products', $api);
    }

    public function testDetailSetupGuideGatedByCanSee(): void
    {
        // 不可见 → 即便配置了文档也不输出 setupGuideDoc。
        $hidden = ExhibitorPresenter::detail($this->fullRow(), array(), false, false);
        $this->assertArrayNotHasKey('setupGuideDoc', $hidden);

        // 可见 + 已配置 → 输出 {zh,en} 链接（不降维）。
        $shown = ExhibitorPresenter::detail($this->fullRow(), array(), true, false);
        $this->assertSame(
            array('zh' => 'https://cdn/guide-zh.pdf', 'en' => 'https://cdn/guide-en.pdf'),
            $shown['setupGuideDoc'],
        );
    }

    public function testDetailSetupGuideOmittedWhenConfigEmptyEvenIfCanSee(): void
    {
        $row = $this->fullRow();
        unset($row['setup_guide_doc']);

        $api = ExhibitorPresenter::detail($row, array(), true, false);
        $this->assertArrayNotHasKey('setupGuideDoc', $api);
    }

    public function testDetailIsFollowedKeyOnlyWhenNotNull(): void
    {
        $guest = ExhibitorPresenter::detail($this->fullRow(), array(), false, null);
        $this->assertArrayNotHasKey('isFollowed', $guest);

        $followed = ExhibitorPresenter::detail($this->fullRow(), array(), false, true);
        $this->assertTrue($followed['isFollowed']);

        $notFollowed = ExhibitorPresenter::detail($this->fullRow(), array(), false, false);
        $this->assertFalse($notFollowed['isFollowed']);
    }

    public function testDetailProductsMappedWithOptionalOmission(): void
    {
        $products = array(
            array(
                'product_id'  => 11,
                'name'        => array('zh' => '智能产线 X1', 'en' => 'Smart Line X1'),
                'image'       => 'https://cdn/p1.png',
                'description' => array('zh' => '一体化质检', 'en' => 'Integrated QC'),
            ),
            // 可选字段缺失：无 image、无 description。
            array('product_id' => 12, 'name' => array('zh' => '边缘盒', 'en' => 'Edge Box')),
        );

        $api = ExhibitorPresenter::detail($this->fullRow(), $products, false, false);

        $this->assertCount(2, $api['products']);
        $this->assertSame('11', $api['products'][0]['id']);
        $this->assertSame('https://cdn/p1.png', $api['products'][0]['image']);
        $this->assertSame(array('zh' => '一体化质检', 'en' => 'Integrated QC'), $api['products'][0]['description']);
        $this->assertArrayNotHasKey('image', $api['products'][1]);
        $this->assertArrayNotHasKey('description', $api['products'][1]);
    }

    public function testDetailDropsQrWithEmptyLabel(): void
    {
        $row = $this->fullRow();
        $row['qr_code'] = array(
            array('label' => array('zh' => '', 'en' => ''), 'image' => 'https://cdn/x.png'),
            array('label' => array('zh' => '公众号', 'en' => '')),
        );

        $api = ExhibitorPresenter::detail($row, array(), false, false);
        $this->assertCount(1, $api['qrs']);
        $this->assertSame('公众号', $api['qrs'][0]['label']['zh']);
    }
}
