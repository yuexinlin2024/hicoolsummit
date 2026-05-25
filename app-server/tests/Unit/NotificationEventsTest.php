<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Notice\NotificationEvents;
use PHPUnit\Framework\TestCase;

final class NotificationEventsTest extends TestCase
{
    public function testKnownEventsMapToExpectedTypes(): void
    {
        $cases = array(
            NotificationEvents::SIGNUP_RESULT        => 'signup',
            NotificationEvents::LIVE_START           => 'live',
            NotificationEvents::TICKET               => 'ticket',
            NotificationEvents::INVITE_SUCCESS       => 'invite',
            NotificationEvents::INTENTION_DELIVERED  => 'connect',
            NotificationEvents::CARD_EXCHANGE_RESULT => 'card_request',
            NotificationEvents::SYSTEM_ANNOUNCEMENT  => 'system',
        );

        foreach ($cases as $event => $expectedType) {
            $draft = NotificationEvents::build($event, array('content' => array('zh' => '内容', 'en' => 'body')));
            $this->assertSame($expectedType, $draft['type'], "event {$event}");
            // 默认标题非空、默认 tone 已补。
            $this->assertNotSame('', $draft['title']['zh']);
            $this->assertNotSame('', $draft['tone']);
            $this->assertSame(array('zh' => '内容', 'en' => 'body'), $draft['content']);
        }
    }

    public function testIsKnown(): void
    {
        $this->assertTrue(NotificationEvents::isKnown(NotificationEvents::TICKET));
        $this->assertTrue(NotificationEvents::isKnown('  live_start '));
        $this->assertFalse(NotificationEvents::isKnown('nope'));
    }

    public function testUnknownEventThrows(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        NotificationEvents::build('nope', array('content' => '内容'));
    }

    public function testEmptyContentThrows(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        NotificationEvents::build(NotificationEvents::SIGNUP_RESULT, array('content' => array('zh' => '', 'en' => '')));
    }

    public function testContentAcceptsScalarAsZh(): void
    {
        $draft = NotificationEvents::build(NotificationEvents::TICKET, array('content' => '已出票'));
        $this->assertSame(array('zh' => '已出票', 'en' => ''), $draft['content']);
    }

    public function testContextOverridesTitleAndAddsLink(): void
    {
        $draft = NotificationEvents::build(NotificationEvents::LIVE_START, array(
            'content' => array('zh' => '主论坛已开播', 'en' => 'Main forum is live'),
            'title'   => array('zh' => '直播来了', 'en' => 'Live'),
            'link'    => '/pages/activity/detail?id=9',
            'tone'    => 'red',
        ));

        $this->assertSame(array('zh' => '直播来了', 'en' => 'Live'), $draft['title']);
        $this->assertSame('/pages/activity/detail?id=9', $draft['link']);
        $this->assertSame('red', $draft['tone']);
    }

    public function testChannelsPassThroughWhenProvided(): void
    {
        $draft = NotificationEvents::build(NotificationEvents::SYSTEM_ANNOUNCEMENT, array(
            'content'  => '系统维护公告',
            'channels' => array('insite', 'push'),
        ));

        $this->assertSame(array('insite', 'push'), $draft['channels']);
    }
}
