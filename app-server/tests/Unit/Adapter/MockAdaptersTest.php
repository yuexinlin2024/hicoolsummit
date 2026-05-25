<?php

declare(strict_types=1);

namespace App\Tests\Unit\Adapter;

use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\OAuthAdapter;
use App\Common\Adapter\InMemoryAdapterLogger;
use App\Common\Adapter\Mock\MockCaptchaAdapter;
use App\Common\Adapter\Mock\MockDocParseAdapter;
use App\Common\Adapter\Mock\MockExhibitorSyncAdapter;
use App\Common\Adapter\Mock\MockLiveAdapter;
use App\Common\Adapter\Mock\MockMessagingAdapter;
use App\Common\Adapter\Mock\MockOAuthAdapter;
use App\Common\Adapter\Mock\MockPushAdapter;
use App\Common\Adapter\Mock\MockStorageAdapter;
use App\Common\Adapter\Mock\MockTicketAdapter;
use App\Common\Adapter\Mock\MockWechatSubscribeAdapter;
use PHPUnit\Framework\TestCase;

final class MockAdaptersTest extends TestCase
{
    private function assertDegradedAndLogged(AdapterResult $r, InMemoryAdapterLogger $logger): void
    {
        // 兜底降级：ok=true（不阻塞主链路）+ degraded=true
        $this->assertTrue($r->ok);
        $this->assertTrue($r->degraded);
        $this->assertNotSame('', $r->message);
        // 每次调用都有 info 日志（AC#3）
        $this->assertNotEmpty($logger->recordsByLevel('info'));
    }

    public function testMockLiveAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockLiveAdapter($logger);

        $room = $adapter->getRoom('room-1');
        $this->assertDegradedAndLogged($room, $logger);
        $this->assertSame('room-1', $room->data['room_id']);

        $replay = $adapter->getPlayback('room-1');
        $this->assertTrue($replay->degraded);
        $this->assertFalse($replay->data['ready']);
    }

    public function testMockTicketAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockTicketAdapter($logger);

        $order = $adapter->createOrder(array('ticket_type_id' => 1));
        $this->assertDegradedAndLogged($order, $logger);
        $this->assertSame('', $order->data['pay_url']);

        $sync = $adapter->syncTicket('TK-001');
        $this->assertSame('TK-001', $sync->data['ticket_no']);
        $this->assertSame('valid', $sync->data['status']);
    }

    public function testMockExhibitorSyncAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockExhibitorSyncAdapter($logger);

        $pull = $adapter->pull('cursor-9');
        $this->assertDegradedAndLogged($pull, $logger);
        $this->assertSame(array(), $pull->data['items']);
        $this->assertSame('cursor-9', $pull->data['next_cursor']);
    }

    public function testMockMessagingAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockMessagingAdapter($logger);

        $sms = $adapter->sendSms('13800000000', '验证码 1234');
        $this->assertDegradedAndLogged($sms, $logger);
        $this->assertSame('13800000000', $sms->data['mobile']);

        $email = $adapter->sendEmail('a@b.com', '主题', '正文');
        $this->assertSame('a@b.com', $email->data['to']);
    }

    public function testMockCaptchaAdapterDefaultsToPass(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockCaptchaAdapter($logger);

        $r = $adapter->verify('any-token');
        $this->assertDegradedAndLogged($r, $logger);
        // 开发期默认放行，不阻塞需人机校验的主链路
        $this->assertTrue($r->data['passed']);
    }

    public function testMockOAuthAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockOAuthAdapter($logger);

        $r = $adapter->authorize(OAuthAdapter::PROVIDER_WECHAT, 'code-x');
        $this->assertDegradedAndLogged($r, $logger);
        $this->assertSame('wechat', $r->data['provider']);
    }

    public function testMockPushAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockPushAdapter($logger);

        $r = $adapter->push(42, array('title' => 'hi'));
        $this->assertDegradedAndLogged($r, $logger);
        $this->assertSame(42, $r->data['user_id']);
    }

    public function testMockWechatSubscribeAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockWechatSubscribeAdapter($logger);

        $r = $adapter->send('openid-1', 'tmpl-1', array('thing1' => array('value' => 'x')));
        $this->assertDegradedAndLogged($r, $logger);
        $this->assertSame('openid-1', $r->data['open_id']);
        $this->assertSame('tmpl-1', $r->data['template_id']);
    }

    public function testMockDocParseAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockDocParseAdapter($logger);

        $r = $adapter->parse('agenda.docx');
        $this->assertDegradedAndLogged($r, $logger);
        // 返回示例初稿（人工校对态）：4 位嘉宾覆盖联系方式边界 + 5 条议程。
        $this->assertCount(4, $r->data['speakers']);
        $this->assertCount(5, $r->data['agendas']);
        $this->assertSame('陈刚', $r->data['speakers'][0]['name']);
        // 李明（第 3 位）手机邮箱皆无 → 确认导入时仅建资料。
        $this->assertSame('', $r->data['speakers'][2]['phone']);
        $this->assertSame('', $r->data['speakers'][2]['email']);
    }

    public function testMockStorageAdapter(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = new MockStorageAdapter($logger);

        $r = $adapter->upload('avatar.png', 'image/png', '/tmp/php_upload_x');
        $this->assertDegradedAndLogged($r, $logger);
        // 返回开发期占位 URL（可访问），保留原文件名与 MIME。
        $this->assertStringStartsWith('https://', $r->data['url']);
        $this->assertStringEndsWith('.png', $r->data['url']);
        $this->assertSame('avatar.png', $r->data['name']);
        $this->assertSame('image/png', $r->data['mime']);
        $this->assertStringStartsWith('uploads/', $r->data['path']);

        // 相同入参产出稳定占位 URL（对象 key 由 文件名 + MIME 推导）。
        $again = $adapter->upload('avatar.png', 'image/png', '/tmp/another');
        $this->assertSame($r->data['url'], $again->data['url']);
    }
}
