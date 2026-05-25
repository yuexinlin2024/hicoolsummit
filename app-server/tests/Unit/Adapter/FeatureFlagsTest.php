<?php

declare(strict_types=1);

namespace App\Tests\Unit\Adapter;

use App\Common\Adapter\FeatureFlags;
use PHPUnit\Framework\TestCase;

final class FeatureFlagsTest extends TestCase
{
    public function testKnownListCoversTenIntegrations(): void
    {
        $this->assertCount(10, FeatureFlags::KNOWN);
        $this->assertSame(
            array('polyv', 'ticket', 'exhibitor_sync', 'messaging', 'captcha', 'oauth', 'push', 'wechat_subscribe', 'doc_parse', 'storage'),
            FeatureFlags::KNOWN
        );
    }

    public function testIsEnabledReadsConfig(): void
    {
        $flags = new FeatureFlags(array(
            'polyv'  => array('enabled' => true, 'app_id' => 'x'),
            'ticket' => array('enabled' => false),
        ));

        $this->assertTrue($flags->isEnabled(FeatureFlags::POLYV));
        $this->assertFalse($flags->isEnabled(FeatureFlags::TICKET));
    }

    public function testUnconfiguredKeyDefaultsToDisabled(): void
    {
        $flags = new FeatureFlags(array());

        // 未配置 / 缺省 → 关闭（走 Mock 兜底）
        $this->assertFalse($flags->isEnabled(FeatureFlags::MESSAGING));
        $this->assertFalse($flags->isEnabled('not_a_real_key'));
    }

    public function testEnabledDefaultsToFalseWhenKeyMissing(): void
    {
        $flags = new FeatureFlags(array('captcha' => array('provider' => 'foo')));

        // 有配置子数组但缺 enabled 字段 → 关闭
        $this->assertFalse($flags->isEnabled(FeatureFlags::CAPTCHA));
    }

    public function testSettingsReturnsSubArrayOrEmpty(): void
    {
        $flags = new FeatureFlags(array('oauth' => array('enabled' => true, 'wechat_app_id' => 'wx')));

        $this->assertSame(array('enabled' => true, 'wechat_app_id' => 'wx'), $flags->settings(FeatureFlags::OAUTH));
        $this->assertSame(array(), $flags->settings('missing'));
    }

    public function testIsKnown(): void
    {
        $flags = new FeatureFlags(array());

        $this->assertTrue($flags->isKnown(FeatureFlags::PUSH));
        $this->assertFalse($flags->isKnown('unknown'));
    }

    public function testAllReturnsStatusMapForKnownKeys(): void
    {
        $flags = new FeatureFlags(array(
            'polyv'            => array('enabled' => true),
            'wechat_subscribe' => array('enabled' => true),
        ));

        $all = $flags->all();

        $this->assertCount(10, $all);
        $this->assertTrue($all['polyv']);
        $this->assertTrue($all['wechat_subscribe']);
        $this->assertFalse($all['ticket']);
        $this->assertFalse($all['doc_parse']);
        $this->assertFalse($all['storage']);
        $this->assertSame(FeatureFlags::KNOWN, array_keys($all));
    }
}
