<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Social\MessagePresenter;
use PHPUnit\Framework\TestCase;

final class MessagePresenterTest extends TestCase
{
    /** 完整名片申请行：核心字段 + camelCase + 多语言保留 + read 派生 + createdAt 分钟精度 + §3.9.1 contactType。 */
    public function testMapsCardRequestRecord(): void
    {
        $api = MessagePresenter::toApi(array(
            'message_id'         => 101,
            'owner_user_id'      => 3001,
            'category'           => 'card_request',
            'from_name'          => '王小明',
            'from_company'       => array('zh' => '北京智启科技', 'en' => 'Beijing Zhiqi'),
            'from_title'         => array('zh' => '联合创始人', 'en' => 'Co-founder'),
            'from_identity_tags' => array('entrepreneur'),
            'contact_type'       => 'email',
            'source'             => array('zh' => '嘉宾名片详情页', 'en' => 'Guest card detail'),
            'summary'            => array('zh' => '申请交换名片', 'en' => 'Requesting exchange'),
            'full_content'       => array('zh' => '希望进一步交流', 'en' => 'Like to discuss'),
            'status'             => 'pending',
            'is_read'            => 0,
            'contact'            => array('email' => 'wang@example.com', 'mobile' => '138 0013 9921'),
            'exchange_status'    => 'pending',
            'created_at'         => '2026-05-06 10:28:00',
        ));

        $this->assertSame('101', $api['id']);
        $this->assertSame('card_request', $api['category']);
        $this->assertSame('王小明', $api['fromName']);
        $this->assertSame(array('zh' => '北京智启科技', 'en' => 'Beijing Zhiqi'), $api['fromCompany']);
        $this->assertSame('email', $api['contactType']);
        $this->assertSame(array('zh' => '申请交换名片', 'en' => 'Requesting exchange'), $api['summary']);
        $this->assertSame('pending', $api['status']);
        $this->assertFalse($api['read']);
        $this->assertSame('2026-05-06 10:28', $api['createdAt']);
        $this->assertSame(array('entrepreneur'), $api['fromIdentityTags']);
        $this->assertSame('pending', $api['exchangeStatus']);
        // contact 子键按规范顺序输出（mobile/email/wechat），与输入顺序无关。
        $this->assertSame(array('mobile' => '138 0013 9921', 'email' => 'wang@example.com'), $api['contact']);
        // owner_user_id 不外泄。
        $this->assertArrayNotHasKey('ownerUserId', $api);
    }

    /** 必填多语言字段（fromCompany/summary）恒输出（即便缺失也归一为空 {zh,en}）。 */
    public function testRequiredLangFieldsAlwaysPresent(): void
    {
        $api = MessagePresenter::toApi(array('message_id' => 1, 'category' => 'audience'));

        $this->assertSame(array('zh' => '', 'en' => ''), $api['fromCompany']);
        $this->assertSame(array('zh' => '', 'en' => ''), $api['summary']);
    }

    public function testReadDerivedFromIsReadOne(): void
    {
        $api = MessagePresenter::toApi(array('message_id' => 1, 'is_read' => 1));

        $this->assertTrue($api['read']);
    }

    public function testUnknownCategoryFallsBackToAudience(): void
    {
        $api = MessagePresenter::toApi(array('message_id' => 1, 'category' => 'weird'));

        $this->assertSame('audience', $api['category']);
    }

    public function testUnknownStatusFallsBackToPending(): void
    {
        $api = MessagePresenter::toApi(array('message_id' => 1, 'status' => 'weird'));

        $this->assertSame('pending', $api['status']);
    }

    /** 已处理记录：resolvedAt 分钟精度 + handler 多语言 + status done。 */
    public function testResolvedRecordOutputsResolvedAtAndHandler(): void
    {
        $api = MessagePresenter::toApi(array(
            'message_id'  => 102,
            'category'    => 'card_request',
            'status'      => 'done',
            'handler'     => array('zh' => '本人', 'en' => 'You'),
            'resolved_at' => '2026-05-05 18:10:00',
            'is_read'     => 1,
        ));

        $this->assertSame('done', $api['status']);
        $this->assertSame(array('zh' => '本人', 'en' => 'You'), $api['handler']);
        $this->assertSame('2026-05-05 18:10', $api['resolvedAt']);
    }

    /** 可选字段缺失 / 空值：一律不输出该键。 */
    public function testOptionalFieldsOmittedWhenEmpty(): void
    {
        $api = MessagePresenter::toApi(array(
            'message_id'         => 5,
            'category'           => 'audience',
            'from_name'          => '李投资',
            'contact_type'       => '',
            'from_title'         => array('zh' => '', 'en' => ''),
            'from_identity_tags' => array(),
            'source'             => null,
            'full_content'       => array('zh' => '', 'en' => ''),
            'contact'            => array(),
            'exchange_status'    => '',
            'resolved_at'        => null,
            'handler'            => null,
        ));

        foreach (array('contactType', 'fromTitle', 'fromIdentityTags', 'source', 'fullContent', 'contact', 'exchangeStatus', 'resolvedAt', 'handler') as $key) {
            $this->assertArrayNotHasKey($key, $api, "应省略空字段 {$key}");
        }
    }

    /** contact 仅保留非空子字段；全空则省略 contact。 */
    public function testContactKeepsOnlyNonEmptySubFields(): void
    {
        $api = MessagePresenter::toApi(array(
            'message_id' => 6,
            'contact'    => array('mobile' => '137 0022 8866', 'email' => '', 'wechat' => '   '),
        ));

        $this->assertSame(array('mobile' => '137 0022 8866'), $api['contact']);
    }

    /** 防御：JSON 字符串列（裸行 / 历史数据）应被解码后再映射。 */
    public function testDecodesJsonStringColumns(): void
    {
        $api = MessagePresenter::toApi(array(
            'message_id'         => 7,
            'summary'            => '{"zh":"摘要","en":"Summary"}',
            'from_identity_tags' => '["investor","media"]',
            'contact'            => '{"wechat":"zhou-lab"}',
        ));

        $this->assertSame(array('zh' => '摘要', 'en' => 'Summary'), $api['summary']);
        $this->assertSame(array('investor', 'media'), $api['fromIdentityTags']);
        $this->assertSame(array('wechat' => 'zhou-lab'), $api['contact']);
    }
}
