<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Notice\NoticePresenter;
use PHPUnit\Framework\TestCase;

final class NoticePresenterTest extends TestCase
{
    /** 完整行：核心字段映射 + camelCase + 多语言保留 {zh,en} + read 派生 + createdAt 分钟精度。 */
    public function testMapsCoreFields(): void
    {
        $api = NoticePresenter::toApi(array(
            'notice_id'  => 12,
            'user_id'    => 3001,
            'type'       => 'agenda',
            'title'      => array('zh' => '议程提醒', 'en' => 'Agenda Reminder'),
            'content'    => array('zh' => '将于 14:00 开始', 'en' => 'Starts at 14:00'),
            'is_read'    => 0,
            'created_at' => '2026-05-23 09:30:00',
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame('agenda', $api['type']);
        $this->assertSame(array('zh' => '议程提醒', 'en' => 'Agenda Reminder'), $api['title']);
        $this->assertSame(array('zh' => '将于 14:00 开始', 'en' => 'Starts at 14:00'), $api['content']);
        $this->assertFalse($api['read']);
        $this->assertSame('2026-05-23 09:30', $api['createdAt']);
        // user_id 不外泄。
        $this->assertArrayNotHasKey('userId', $api);
    }

    public function testReadDerivedFromIsReadOne(): void
    {
        $api = NoticePresenter::toApi(array('notice_id' => 1, 'is_read' => 1));

        $this->assertTrue($api['read']);
    }

    public function testUnknownTypeFallsBackToSystem(): void
    {
        $api = NoticePresenter::toApi(array('notice_id' => 1, 'type' => 'totally-unknown'));

        $this->assertSame('system', $api['type']);
    }

    public function testEmptyTypeFallsBackToSystem(): void
    {
        $api = NoticePresenter::toApi(array('notice_id' => 1, 'type' => ''));

        $this->assertSame('system', $api['type']);
    }

    /** 可选字段齐全：link/actionLabel/tone/icon/sender/related/tip 全输出。 */
    public function testRichOptionalFieldsOutput(): void
    {
        $api = NoticePresenter::toApi(array(
            'notice_id'    => 5,
            'type'         => 'card_request',
            'link'         => '/pages/social/message-detail?id=mc1',
            'action_label' => array('zh' => '前往处理', 'en' => 'Handle Request'),
            'tone'         => 'green',
            'icon'         => 'checkCircle',
            'sender'       => array('zh' => '商务连接系统', 'en' => 'Business Connect System'),
            'related'      => array(
                'target' => array('zh' => '联系记录', 'en' => 'Contact Records'),
                'object' => array('zh' => '王小明 / 交换名片申请', 'en' => 'Wang / Card Exchange'),
                'status' => array('zh' => '待处理', 'en' => 'Pending'),
            ),
            'tip'          => array('zh' => '处理入口在联系记录', 'en' => 'Handle under Contact Records'),
        ));

        $this->assertSame('/pages/social/message-detail?id=mc1', $api['link']);
        $this->assertSame(array('zh' => '前往处理', 'en' => 'Handle Request'), $api['actionLabel']);
        $this->assertSame('green', $api['tone']);
        $this->assertSame('checkCircle', $api['icon']);
        $this->assertSame(array('zh' => '商务连接系统', 'en' => 'Business Connect System'), $api['sender']);
        $this->assertSame('待处理', $api['related']['status']['zh']);
        $this->assertSame(array('zh' => '处理入口在联系记录', 'en' => 'Handle under Contact Records'), $api['tip']);
    }

    /** 可选字段缺失 / 空值：一律不输出该键。 */
    public function testOptionalFieldsOmittedWhenEmpty(): void
    {
        $api = NoticePresenter::toApi(array(
            'notice_id'    => 7,
            'type'         => 'system',
            'title'        => array('zh' => '系统公告', 'en' => ''),
            'content'      => array('zh' => '内容', 'en' => ''),
            'link'         => '',
            'action_label' => array('zh' => '', 'en' => ''),
            'tone'         => '',
            'icon'         => '',
            'sender'       => null,
            'related'      => null,
            'tip'          => array('zh' => '', 'en' => ''),
        ));

        foreach (array('link', 'actionLabel', 'tone', 'icon', 'sender', 'related', 'tip') as $key) {
            $this->assertArrayNotHasKey($key, $api, "应省略空字段 {$key}");
        }
    }

    /** related 仅保留非空子键；全空时省略 related。 */
    public function testRelatedKeepsOnlyNonEmptySubKeys(): void
    {
        $api = NoticePresenter::toApi(array(
            'notice_id' => 8,
            'related'   => array(
                'target' => array('zh' => '活动详情', 'en' => 'Activity Detail'),
                'object' => array('zh' => '', 'en' => ''),
                'status' => array('zh' => '已送达', 'en' => 'Delivered'),
            ),
        ));

        $this->assertArrayHasKey('target', $api['related']);
        $this->assertArrayNotHasKey('object', $api['related']);
        $this->assertArrayHasKey('status', $api['related']);
    }

    public function testRelatedOmittedWhenAllSubKeysEmpty(): void
    {
        $api = NoticePresenter::toApi(array(
            'notice_id' => 9,
            'related'   => array('target' => array('zh' => '', 'en' => '')),
        ));

        $this->assertArrayNotHasKey('related', $api);
    }

    /** 防御：JSON 字符串列（裸行 / 历史数据）应被解码后再映射。 */
    public function testDecodesJsonStringColumns(): void
    {
        $api = NoticePresenter::toApi(array(
            'notice_id' => 10,
            'title'     => '{"zh":"标题","en":"Title"}',
            'related'   => '{"object":{"zh":"对象","en":"Object"}}',
        ));

        $this->assertSame(array('zh' => '标题', 'en' => 'Title'), $api['title']);
        $this->assertSame(array('zh' => '对象', 'en' => 'Object'), $api['related']['object']);
    }
}
