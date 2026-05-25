<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Adapter\FeatureFlags;
use App\Common\Adapter\InMemoryAdapterLogger;
use App\Common\Adapter\ThirdPartyManager;
use App\Domain\Notice\NotificationPushSender;
use App\Model\AdapterNotificationPushSender;
use PHPUnit\Framework\TestCase;

final class AdapterNotificationPushSenderTest extends TestCase
{
    private InMemoryAdapterLogger $logger;

    private AdapterNotificationPushSender $sender;

    protected function setUp(): void
    {
        // 全部第三方开关关闭（默认）→ 一律解析到 Mock，投递降级（视作已投递）。
        $this->logger = new InMemoryAdapterLogger();
        $manager = new ThirdPartyManager(new FeatureFlags(array()), $this->logger);
        $this->sender = new AdapterNotificationPushSender($manager);
    }

    private function payload(): array
    {
        return array(
            'type'    => 'system',
            'title'   => array('zh' => '系统公告', 'en' => 'Announcement'),
            'content' => array('zh' => '内容', 'en' => 'body'),
            'link'    => '/pages/home',
            'mobile'  => '+8613800000000',
            'openid'  => 'ox-123',
            'templateId' => 'tpl-1',
        );
    }

    public function testDeliverAllExternalChannelsDegradeWithoutThrowing(): void
    {
        $results = $this->sender->deliver(1, NotificationPushSender::EXTERNAL, $this->payload());

        $this->assertCount(3, $results);
        foreach ($results as $entry) {
            // 未配置真实通道 → degraded 但 ok=true（不阻塞主链路）。
            $this->assertTrue($entry['ok']);
            $this->assertTrue($entry['degraded']);
            $this->assertContains($entry['channel'], NotificationPushSender::EXTERNAL);
        }
    }

    public function testDeliverIgnoresNonExternalChannels(): void
    {
        $results = $this->sender->deliver(1, array('insite', 'push', 'bogus'), $this->payload());

        // 仅 push 是合法外部通道。
        $this->assertCount(1, $results);
        $this->assertSame('push', $results[0]['channel']);
    }

    public function testDeliverEmptyChannelsReturnsEmpty(): void
    {
        $this->assertSame(array(), $this->sender->deliver(1, array(), $this->payload()));
    }

    public function testDeliverWritesAdapterLogs(): void
    {
        $this->sender->deliver(1, array('push'), $this->payload());

        // 适配层解析 + 调用均记 info 日志（AC#3：调用有日志）。
        $this->assertNotEmpty($this->logger->recordsByLevel('info'));
    }
}
