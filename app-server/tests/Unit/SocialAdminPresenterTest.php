<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Social\SocialAdminPresenter;
use PHPUnit\Framework\TestCase;

/**
 * US-109 社交域后台序列化单测（交流意向处理契约 / 联系能力配置契约）。
 */
final class SocialAdminPresenterTest extends TestCase
{
    public function testIntentionMapsAllFields(): void
    {
        $api = SocialAdminPresenter::intention(array(
            'intention_id'      => 12,
            'target_type'       => 'exhibitor',
            'target_id'         => 88,
            'intention_type'    => 'cooperation',
            'submitter_user_id' => 501,
            'submitter_name'    => '林越',
            'submitter_company' => '某科技',
            'submitter_title'   => '创始人',
            'submitter_email'   => 'lin@example.com',
            'submitter_mobile'  => '13800138000',
            'message'           => '希望合作',
            'purpose'           => '商务对接',
            'process_status'    => 'delivered',
            'assignee_user_id'  => 77,
            'delivered_at'      => '2026-05-21 10:00:00',
            'process_remark'    => '已电话联系',
            'close_reason'      => null,
            'processed_at'      => '2026-05-21 10:00:00',
            'processed_by'      => 9,
            'created_at'        => '2026-05-20 09:00:00',
            'updated_at'        => '2026-05-21 10:00:00',
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame('exhibitor', $api['targetType']);
        $this->assertSame('88', $api['targetId']);
        $this->assertSame('cooperation', $api['intentionType']);
        $this->assertSame('501', $api['submitterUserId']);
        $this->assertSame('林越', $api['submitterName']);
        $this->assertSame('某科技', $api['submitterCompany']);
        $this->assertSame('创始人', $api['submitterTitle']);
        // 处理池后台跟进：提交人联系方式不脱敏。
        $this->assertSame('lin@example.com', $api['submitterEmail']);
        $this->assertSame('13800138000', $api['submitterMobile']);
        $this->assertSame('希望合作', $api['message']);
        $this->assertSame('商务对接', $api['purpose']);
        $this->assertSame('delivered', $api['status']);
        $this->assertSame('77', $api['assigneeUserId']);
        $this->assertSame('2026-05-21 10:00:00', $api['deliveredAt']);
        $this->assertSame('已电话联系', $api['processRemark']);
        $this->assertSame('', $api['closeReason']);
        $this->assertSame('9', $api['processedBy']);
    }

    public function testIntentionUnknownStatusFallsBackToPending(): void
    {
        $this->assertSame('pending', SocialAdminPresenter::intention(array('process_status' => 'weird'))['status']);
        $this->assertSame('pending', SocialAdminPresenter::intention(array())['status']);
    }

    public function testIntentionEmptyIdsBecomeBlankString(): void
    {
        $api = SocialAdminPresenter::intention(array('intention_id' => 3, 'submitter_user_id' => 0, 'assignee_user_id' => null));

        $this->assertSame('3', $api['id']);
        // 游客提交 / 未分配 → 空串（前端据空判断）。
        $this->assertSame('', $api['submitterUserId']);
        $this->assertSame('', $api['assigneeUserId']);
    }

    public function testCardMapsConfigFields(): void
    {
        $api = SocialAdminPresenter::card(array(
            'user_id'              => 301,
            'public_email'         => 'vip@example.com',
            'allow_message'        => 1,
            'allow_contact'        => 0,
            'publish_status'       => 1,
            'card_status'          => 'active',
            'card_visibility_scope' => 'public',
            'identity_tags'        => array('投资机构', '媒体'),
            'affiliated_entity'    => '某基金',
            'related_exhibitor_id' => 42,
        ));

        $this->assertSame('301', $api['userId']);
        $this->assertSame('vip@example.com', $api['publicEmail']);
        $this->assertTrue($api['allowMessage']);
        $this->assertFalse($api['allowContact']);
        $this->assertTrue($api['publishStatus']);
        $this->assertSame('active', $api['cardStatus']);
        $this->assertSame('public', $api['cardVisibilityScope']);
        $this->assertSame(array('投资机构', '媒体'), $api['identityTags']);
        $this->assertSame('某基金', $api['affiliatedEntity']);
        $this->assertSame('42', $api['relatedExhibitorId']);
    }

    public function testCardDefaultsWhenColumnsMissing(): void
    {
        $api = SocialAdminPresenter::card(array('user_id' => 305));

        $this->assertSame('305', $api['userId']);
        $this->assertSame('', $api['publicEmail']);
        $this->assertFalse($api['allowMessage']);
        $this->assertFalse($api['publishStatus']);
        // 始终输出键（admin 表单双向绑定）。
        $this->assertSame('active', $api['cardStatus']);
        $this->assertSame('public', $api['cardVisibilityScope']);
        $this->assertSame(array(), $api['identityTags']);
        $this->assertSame('', $api['affiliatedEntity']);
        $this->assertSame('', $api['relatedExhibitorId']);
    }

    public function testCardIdentityTagsSanitizesNonStringAndDuplicates(): void
    {
        $api = SocialAdminPresenter::card(array(
            'user_id'       => 306,
            'identity_tags' => array('创业者', '创业者', ' ', 123, '媒体'),
        ));

        // 去重 + 去空白空项 + 标量转字符串（123→'123'）。
        $this->assertSame(array('创业者', '123', '媒体'), $api['identityTags']);
    }
}
