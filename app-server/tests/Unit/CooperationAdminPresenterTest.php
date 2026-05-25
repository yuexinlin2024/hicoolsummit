<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cooperation\CooperationAdminPresenter;
use PHPUnit\Framework\TestCase;

/**
 * US-108 合作域后台序列化单测（申请 / 时间线 / 入口配置；多语言不降维、始终输出键、id 空值规则）。
 */
final class CooperationAdminPresenterTest extends TestCase
{
    public function testApplicationSerializesAllFields(): void
    {
        $api = CooperationAdminPresenter::application(array(
            'application_id'   => 12,
            'application_type' => 'sponsor',
            'content_payload'  => array('company' => '某集团', 'message' => '希望赞助'),
            'contact_name'     => '林越',
            'contact_mobile'   => '13800138000',
            'contact_email'    => 'lin@example.com',
            'contact_company'  => '某集团',
            'submitter_user_id' => 2048,
            'audit_status'     => 'following',
            'reject_reason'    => null,
            'follow_remark'    => '已电话联系',
            'assignee_user_id' => 77,
            'first_contact_at' => '2026-05-20 10:00:00',
            'last_contact_at'  => '2026-05-21 11:00:00',
            'processed_at'     => '2026-05-21 11:00:00',
            'processed_by'     => 9,
            'created_at'       => '2026-05-19 09:00:00',
            'updated_at'       => '2026-05-21 11:00:00',
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame('sponsor', $api['applicationType']);
        $this->assertSame(array('company' => '某集团', 'message' => '希望赞助'), $api['contentPayload']);
        $this->assertSame('林越', $api['contactName']);
        $this->assertSame('某集团', $api['contactCompany']);
        $this->assertSame('2048', $api['submitterUserId']);
        $this->assertSame('following', $api['status']);
        $this->assertSame('', $api['rejectReason']);
        $this->assertSame('已电话联系', $api['followRemark']);
        $this->assertSame('77', $api['assigneeUserId']);
        $this->assertSame('2026-05-20 10:00:00', $api['firstContactAt']);
        $this->assertSame('9', $api['processedBy']);
    }

    public function testApplicationAlwaysOutputsKeysAndNormalizesEmptyIds(): void
    {
        // 最小行：游客提交、未分配、未处理。
        $api = CooperationAdminPresenter::application(array(
            'application_id'   => 3,
            'application_type' => 'roadshow',
            'content_payload'  => array(),
            'audit_status'     => 'pending',
        ));

        // 始终输出键（admin 表单双向绑定）。
        foreach (array(
            'contactName', 'contactMobile', 'contactEmail', 'contactCompany',
            'submitterUserId', 'rejectReason', 'followRemark', 'assigneeUserId',
            'firstContactAt', 'lastContactAt', 'processedAt', 'processedBy',
            'createdAt', 'updatedAt',
        ) as $key) {
            $this->assertArrayHasKey($key, $api, "缺少键 {$key}");
        }
        // 0 / null id → 空串。
        $this->assertSame('', $api['submitterUserId']);
        $this->assertSame('', $api['assigneeUserId']);
        $this->assertSame('', $api['processedBy']);
        $this->assertSame(array(), $api['contentPayload']);
    }

    public function testApplicationDecodesJsonStringPayload(): void
    {
        $api = CooperationAdminPresenter::application(array(
            'application_id'   => 1,
            'application_type' => 'product',
            'content_payload'  => '{"productName":"智能音箱"}',
            'audit_status'     => 'pending',
        ));

        $this->assertSame(array('productName' => '智能音箱'), $api['contentPayload']);
    }

    public function testFollowLogSerializes(): void
    {
        $api = CooperationAdminPresenter::followLog(array(
            'log_id'           => 5,
            'application_id'   => 12,
            'operator_user_id' => 9,
            'action'           => 'audit',
            'status_from'      => 'pending',
            'status_to'        => 'following',
            'remark'           => '进入跟进',
            'created_at'       => '2026-05-20 10:00:00',
        ));

        $this->assertSame(array(
            'id'             => '5',
            'applicationId'  => '12',
            'operatorUserId' => '9',
            'action'         => 'audit',
            'statusFrom'     => 'pending',
            'statusTo'       => 'following',
            'remark'         => '进入跟进',
            'createdAt'      => '2026-05-20 10:00:00',
        ), $api);
    }

    public function testFollowLogNullOperatorBecomesEmptyString(): void
    {
        $api = CooperationAdminPresenter::followLog(array(
            'log_id'           => 6,
            'application_id'   => 12,
            'operator_user_id' => null,
            'action'           => 'remark',
            'status_from'      => null,
            'status_to'        => null,
            'remark'           => '备注',
            'created_at'       => '2026-05-20 10:00:00',
        ));

        $this->assertSame('', $api['operatorUserId']);
        $this->assertSame('', $api['statusFrom']);
        $this->assertSame('', $api['statusTo']);
    }

    public function testEntryKeepsBilingualAndOutputsAllKeys(): void
    {
        $api = CooperationAdminPresenter::entry(array(
            'entry_id'   => 1,
            'entry_key'  => 'become_exhibitor',
            'title'      => array('zh' => '成为峰会展商', 'en' => 'Become an Exhibitor'),
            'subtitle'   => array('zh' => '申请展位'),
            'help_text'  => null,
            'icon'       => 'shop',
            'link'       => '/pages/cooperation/exhibitor',
            'visible'    => 1,
            'sort_order' => 2,
        ));

        $this->assertSame('1', $api['id']);
        $this->assertSame('become_exhibitor', $api['type']);
        // 多语言不降维保留 {zh,en}。
        $this->assertSame(array('zh' => '成为峰会展商', 'en' => 'Become an Exhibitor'), $api['title']);
        $this->assertSame(array('zh' => '申请展位', 'en' => ''), $api['subtitle']);
        // 始终输出键：helpText 即便缺省也给空 {zh,en}。
        $this->assertSame(array('zh' => '', 'en' => ''), $api['helpText']);
        $this->assertSame('shop', $api['icon']);
        $this->assertSame('/pages/cooperation/exhibitor', $api['link']);
        $this->assertTrue($api['visible']);
        $this->assertSame(2, $api['sortOrder']);
    }
}
