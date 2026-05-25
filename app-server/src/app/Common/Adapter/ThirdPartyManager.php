<?php

declare(strict_types=1);

namespace App\Common\Adapter;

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

/**
 * 第三方适配层统一入口（工厂）
 *
 * 各域 API 经本类按集成 key 取适配器，无需关心开关与实现细节：
 *  - 集成「已启用」且未来注册了真实实现 → 返回真实适配器；
 *  - 否则（关闭 / 未配置 / 真实实现未就绪）→ 返回对应 Mock（兜底降级，不阻塞主链路，AC#2）。
 *
 * 本 story 仅落地「接口 + 开关 + Mock」，真实适配器均为后续接入，故当前一律解析到 Mock。
 * 每次解析记 info 日志（含集成 key、启用状态、实现来源），配合 Mock 内的调用 / 异常日志，
 * 满足 AC#3「适配层调用有日志与异常记录」。
 */
final class ThirdPartyManager
{
    public function __construct(
        private readonly FeatureFlags $flags,
        private readonly AdapterLoggerInterface $logger
    ) {
    }

    /** 保利威直播 / 回放。 */
    public function live(): LiveAdapter
    {
        return $this->resolve(
            FeatureFlags::POLYV,
            fn (bool $enabled, array $settings): LiveAdapter
                => new MockLiveAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 票务。 */
    public function ticket(): TicketAdapter
    {
        return $this->resolve(
            FeatureFlags::TICKET,
            fn (bool $enabled, array $settings): TicketAdapter
                => new MockTicketAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 老展商同步。 */
    public function exhibitorSync(): ExhibitorSyncAdapter
    {
        return $this->resolve(
            FeatureFlags::EXHIBITOR_SYNC,
            fn (bool $enabled, array $settings): ExhibitorSyncAdapter
                => new MockExhibitorSyncAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 短信 / 邮件。 */
    public function messaging(): MessagingAdapter
    {
        return $this->resolve(
            FeatureFlags::MESSAGING,
            fn (bool $enabled, array $settings): MessagingAdapter
                => new MockMessagingAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 滑动验证。 */
    public function captcha(): CaptchaAdapter
    {
        return $this->resolve(
            FeatureFlags::CAPTCHA,
            fn (bool $enabled, array $settings): CaptchaAdapter
                => new MockCaptchaAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 第三方登录（Google / 微信）。 */
    public function oauth(): OAuthAdapter
    {
        return $this->resolve(
            FeatureFlags::OAUTH,
            fn (bool $enabled, array $settings): OAuthAdapter
                => new MockOAuthAdapter($this->logger, $enabled, $settings)
        );
    }

    /** App Push 推送。 */
    public function push(): PushAdapter
    {
        return $this->resolve(
            FeatureFlags::PUSH,
            fn (bool $enabled, array $settings): PushAdapter
                => new MockPushAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 微信订阅消息。 */
    public function wechatSubscribe(): WechatSubscribeAdapter
    {
        return $this->resolve(
            FeatureFlags::WECHAT_SUBSCRIBE,
            fn (bool $enabled, array $settings): WechatSubscribeAdapter
                => new MockWechatSubscribeAdapter($this->logger, $enabled, $settings)
        );
    }

    /** AI 文档解析（AI 智能导入 US-075）。 */
    public function docParse(): DocParseAdapter
    {
        return $this->resolve(
            FeatureFlags::DOC_PARSE,
            fn (bool $enabled, array $settings): DocParseAdapter
                => new MockDocParseAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 对象存储 / CDN（统一文件 / 图片上传 US-100）。 */
    public function storage(): StorageAdapter
    {
        return $this->resolve(
            FeatureFlags::STORAGE,
            fn (bool $enabled, array $settings): StorageAdapter
                => new MockStorageAdapter($this->logger, $enabled, $settings)
        );
    }

    /** 某集成是否启用（透传 FeatureFlags，供调用方按需短路）。 */
    public function isEnabled(string $key): bool
    {
        return $this->flags->isEnabled($key);
    }

    /**
     * 十个集成的启用状态映射（供健康检查 / 运维概览）。
     *
     * @return array<string, bool>
     */
    public function status(): array
    {
        return $this->flags->all();
    }

    /**
     * 解析单个集成的适配器：记录解析日志，按开关选实现。
     *
     * 当前真实适配器均未就绪，故 $mockFactory 总被采用（impl=mock）。
     * 未来注册真实实现时，在此按 $enabled 切换并记 impl=real。
     *
     * @template T
     * @param callable(bool, array<string, mixed>): T $mockFactory
     * @return T
     */
    private function resolve(string $key, callable $mockFactory)
    {
        $enabled  = $this->flags->isEnabled($key);
        $settings = $this->flags->settings($key);

        $this->logger->info('thirdparty.resolve', array(
            'adapter' => $key,
            'enabled' => $enabled,
            'impl'    => 'mock',
        ));

        return $mockFactory($enabled, $settings);
    }
}
