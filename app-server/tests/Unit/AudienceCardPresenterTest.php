<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Social\AudienceCardPresenter;
use PHPUnit\Framework\TestCase;

/**
 * 名片序列化器单测（US-048）：DB 行 → 前端 AudienceCard 映射、{zh,en} 不降维、可选字段省略、meta 拼接。
 */
final class AudienceCardPresenterTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function userRow(array $overrides = array()): array
    {
        return array_merge(array(
            'user_id'             => 3001,
            'real_name'           => '张未来',
            'avatar_url'          => 'https://cdn/a.png',
            'organization'        => '某科技集团',
            'position'            => '董事长',
            'bio'                 => '深耕硬科技二十年。',
            'mobile'              => '13800138000',
            'email'               => 'zhang@example.com',
            'identity_tags'       => array('entrepreneur'),
            'effective_role_code' => 'guest',
        ), $overrides);
    }

    public function testMapsHeaderFieldsAndControlFields(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(),
            array('allow_message' => 1, 'identity_tags' => array()),
            'public',
            true,
            array(),
            'none',
            null,
        );

        $this->assertSame('3001', $api['userId']);
        $this->assertSame('张未来', $api['name']);
        $this->assertSame('https://cdn/a.png', $api['avatar']);
        // 单语言资料列包成 {zh,en}（不降维）
        $this->assertSame(array('zh' => '某科技集团', 'en' => ''), $api['company']);
        $this->assertSame(array('zh' => '董事长', 'en' => ''), $api['title']);
        $this->assertSame(array('entrepreneur'), $api['identityTags']);
        $this->assertTrue($api['isGuest']);
        $this->assertSame('public', $api['visibilityScope']);
        $this->assertFalse($api['favorited']);
        $this->assertTrue($api['allowMessage']);
        $this->assertSame('none', $api['exchangeStatus']);
        // bio 非空 → 携带 {zh,en}
        $this->assertSame(array('zh' => '深耕硬科技二十年。', 'en' => ''), $api['bio']);
    }

    public function testOmitsBioWhenEmpty(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(array('bio' => '  ')),
            array(),
            'public',
            false,
            array(),
            null,
            null,
        );

        $this->assertArrayNotHasKey('bio', $api);
        // 非嘉宾 / 非公开嘉宾名片 → 不携带 exchangeStatus
        $this->assertArrayNotHasKey('exchangeStatus', $api);
        $this->assertArrayNotHasKey('contact', $api);
        $this->assertArrayNotHasKey('agendaRefs', $api);
    }

    public function testAllowMessageDefaultsTrueWithoutCardRowAndFalseWhenDisabled(): void
    {
        $on = AudienceCardPresenter::toApi($this->userRow(), array(), 'public', false, array(), null, null);
        $this->assertTrue($on['allowMessage']);

        $off = AudienceCardPresenter::toApi($this->userRow(), array('allow_message' => 0), 'public', false, array(), null, null);
        $this->assertFalse($off['allowMessage']);
    }

    public function testCardIdentityTagsPreferredOverUserTags(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(array('identity_tags' => array('entrepreneur'))),
            array('identity_tags' => array('investor', 'media')),
            'public',
            false,
            array(),
            null,
            null,
        );

        $this->assertSame(array('investor', 'media'), $api['identityTags']);
    }

    public function testFallsBackToUserTagsWhenCardTagsEmpty(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(array('identity_tags' => array('university'))),
            array('identity_tags' => array()),
            'signed_only',
            true,
            array(),
            'none',
            null,
        );

        $this->assertSame(array('university'), $api['identityTags']);
    }

    public function testBuildsAgendaRefsWithTimeAndMeta(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(),
            array(),
            'public',
            true,
            array(
                array(
                    'activity_id'   => 1,
                    'agenda_title'  => array('zh' => '大模型应用实践', 'en' => 'Large Model Practice'),
                    'start_time'    => '14:00',
                    'activity_date' => '2026-09-17',
                    'stage_name'    => array('zh' => '主论坛', 'en' => 'Main Forum'),
                ),
            ),
            'none',
            null,
        );

        $this->assertCount(1, $api['agendaRefs']);
        $ref = $api['agendaRefs'][0];
        $this->assertSame('1', $ref['activityId']);
        $this->assertSame(array('zh' => '大模型应用实践', 'en' => 'Large Model Practice'), $ref['agendaTitle']);
        $this->assertSame('14:00', $ref['time']);
        $this->assertSame(array('zh' => '9月17日 · 主论坛', 'en' => 'Sep 17 · Main Forum'), $ref['meta']);
    }

    public function testAgendaRefOmitsTimeAndMetaWhenAbsent(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(),
            array(),
            'public',
            true,
            array(
                array(
                    'activity_id'   => 5,
                    'agenda_title'  => array('zh' => '圆桌', 'en' => ''),
                    'start_time'    => null,
                    'activity_date' => null,
                    'stage_name'    => null,
                ),
            ),
            'none',
            null,
        );

        $ref = $api['agendaRefs'][0];
        $this->assertArrayNotHasKey('time', $ref);
        $this->assertArrayNotHasKey('meta', $ref);
    }

    public function testMetaUsesDateOnlyWhenStageMissing(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(),
            array(),
            'public',
            true,
            array(
                array(
                    'activity_id'   => 7,
                    'agenda_title'  => array('zh' => '演讲', 'en' => 'Talk'),
                    'start_time'    => '10:30',
                    'activity_date' => '2026-09-18',
                    'stage_name'    => null,
                ),
            ),
            'none',
            null,
        );

        $this->assertSame(array('zh' => '9月18日', 'en' => 'Sep 18'), $api['agendaRefs'][0]['meta']);
    }

    public function testContactFiltersEmptySubfields(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(),
            array(),
            'public',
            true,
            array(),
            'agreed',
            array('mobile' => '13800138000', 'email' => '', 'wechat' => '  '),
        );

        $this->assertSame(array('mobile' => '13800138000'), $api['contact']);
    }

    public function testContactOmittedWhenAllSubfieldsEmpty(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(),
            array(),
            'public',
            false,
            array(),
            null,
            array('email' => ''),
        );

        $this->assertArrayNotHasKey('contact', $api);
    }

    public function testContactIncludesEmailForNonGuest(): void
    {
        $api = AudienceCardPresenter::toApi(
            $this->userRow(array('effective_role_code' => 'audience')),
            array(),
            'public',
            false,
            array(),
            null,
            array('email' => 'wang@example.com'),
        );

        $this->assertSame(array('email' => 'wang@example.com'), $api['contact']);
    }
}
