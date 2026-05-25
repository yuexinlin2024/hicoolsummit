<?php

declare(strict_types=1);

namespace App\Tests\Unit\Adapter;

use App\Common\Adapter\Contract\CaptchaAdapter;
use App\Common\Adapter\Contract\DocParseAdapter;
use App\Common\Adapter\Contract\ExhibitorSyncAdapter;
use App\Common\Adapter\Contract\LiveAdapter;
use App\Common\Adapter\Contract\MessagingAdapter;
use App\Common\Adapter\Contract\OAuthAdapter;
use App\Common\Adapter\Contract\PushAdapter;
use App\Common\Adapter\Contract\StorageAdapter;
use App\Common\Adapter\Contract\TicketAdapter;
use App\Common\Adapter\Contract\WechatSubscribeAdapter;
use App\Common\Adapter\FeatureFlags;
use App\Common\Adapter\InMemoryAdapterLogger;
use App\Common\Adapter\ThirdPartyManager;
use PHPUnit\Framework\TestCase;

final class ThirdPartyManagerTest extends TestCase
{
    private function manager(array $config = array(), ?InMemoryAdapterLogger $logger = null): ThirdPartyManager
    {
        return new ThirdPartyManager(new FeatureFlags($config), $logger ?? new InMemoryAdapterLogger());
    }

    public function testEachAccessorReturnsContractType(): void
    {
        $m = $this->manager();

        $this->assertInstanceOf(LiveAdapter::class, $m->live());
        $this->assertInstanceOf(TicketAdapter::class, $m->ticket());
        $this->assertInstanceOf(ExhibitorSyncAdapter::class, $m->exhibitorSync());
        $this->assertInstanceOf(MessagingAdapter::class, $m->messaging());
        $this->assertInstanceOf(CaptchaAdapter::class, $m->captcha());
        $this->assertInstanceOf(OAuthAdapter::class, $m->oauth());
        $this->assertInstanceOf(PushAdapter::class, $m->push());
        $this->assertInstanceOf(WechatSubscribeAdapter::class, $m->wechatSubscribe());
        $this->assertInstanceOf(DocParseAdapter::class, $m->docParse());
        $this->assertInstanceOf(StorageAdapter::class, $m->storage());
    }

    public function testResolveLogsInfoWithEnabledState(): void
    {
        $logger = new InMemoryAdapterLogger();
        $m      = $this->manager(array('polyv' => array('enabled' => true)), $logger);

        $m->live();

        $infos = $logger->recordsByLevel('info');
        $this->assertCount(1, $infos);
        $this->assertSame('thirdparty.resolve', $infos[0]['message']);
        $this->assertSame('polyv', $infos[0]['context']['adapter']);
        $this->assertTrue($infos[0]['context']['enabled']);
        $this->assertSame('mock', $infos[0]['context']['impl']);
    }

    public function testResolvedMockStillWorksWhenEnabledButRealNotReady(): void
    {
        // 开关打开但真实适配器未就绪：当前一律落到 Mock，仍能降级返回，不阻塞主链路
        $m      = $this->manager(array('ticket' => array('enabled' => true)));
        $result = $m->ticket()->createOrder(array('ticket_type_id' => 1));

        $this->assertTrue($result->ok);
        $this->assertTrue($result->degraded);
    }

    public function testIsEnabledPassthrough(): void
    {
        $m = $this->manager(array('messaging' => array('enabled' => true)));

        $this->assertTrue($m->isEnabled(FeatureFlags::MESSAGING));
        $this->assertFalse($m->isEnabled(FeatureFlags::PUSH));
    }

    public function testStatusReturnsTenFlags(): void
    {
        $m      = $this->manager(array('oauth' => array('enabled' => true)));
        $status = $m->status();

        $this->assertCount(10, $status);
        $this->assertTrue($status['oauth']);
        $this->assertFalse($status['polyv']);
        $this->assertFalse($status['doc_parse']);
        $this->assertFalse($status['storage']);
    }
}
