<?php

declare(strict_types=1);

namespace App\Domain\Notice;

/**
 * 外部推送通道投递契约（US-101 AC#3）
 *
 * 抽象「站外系统推送」（App Push / 微信订阅消息 / 短信），使 {@see NotificationService} 与第三方适配层
 * 解耦、可测：
 *  - 生产实现 {@see \App\Model\AdapterNotificationPushSender}（经 {@see \App\Common\Adapter\ThirdPartyManager}
 *    走 feature flag + Mock 兜底）；未配置即降级到 Mock（视作已投递），不阻塞主链路；
 *  - 测试用 {@see \App\Tests\Support\RecordingNotificationPushSender}（记录投递、可模拟失败），无需第三方。
 *
 * ⚠️ 实现【绝不抛异常】：推送为旁路通知，任何通道异常都收敛为返回结果中的 ok=false（已记日志），
 *    站内通知（hc_notice）写入仍是主链路（由 {@see NotificationService} 保证先写后推）。
 */
interface NotificationPushSender
{
    /** 站内通知（hc_notice 行；非外部推送，由 {@see NotificationService} 直接写库）。 */
    public const CHANNEL_INSITE = 'insite';

    /** App Push 推送。 */
    public const CHANNEL_PUSH = 'push';

    /** 微信订阅消息。 */
    public const CHANNEL_WECHAT = 'wechat_subscribe';

    /** 短信。 */
    public const CHANNEL_SMS = 'sms';

    /**
     * 外部推送通道集合（不含站内）。
     *
     * @var string[]
     */
    public const EXTERNAL = array(self::CHANNEL_PUSH, self::CHANNEL_WECHAT, self::CHANNEL_SMS);

    /**
     * 向用户投递若干外部推送通道。绝不抛异常。
     *
     * @param int      $userId   接收用户 id
     * @param string[] $channels 外部通道子集（取值见 CHANNEL_PUSH / CHANNEL_WECHAT / CHANNEL_SMS；
     *                           非外部通道一律忽略）
     * @param array<string, mixed> $payload 推送载荷（title/content 为 {zh,en}，可含 link/type/mobile/openid/templateId）
     * @return array<int, array{channel: string, ok: bool, degraded: bool, message: string}> 每通道投递结果
     */
    public function deliver(int $userId, array $channels, array $payload): array;
}
