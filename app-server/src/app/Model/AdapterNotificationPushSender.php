<?php

declare(strict_types=1);

namespace App\Model;

use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\ThirdPartyManager;
use App\Common\I18n\Lang;
use App\Domain\Notice\NotificationPushSender;
use Throwable;

/**
 * 外部推送投递的生产实现（US-101 AC#3 · 经第三方适配层）
 *
 * {@see NotificationPushSender} 的生产实现：把通道映射到 {@see ThirdPartyManager} 的对应适配器
 * （push → App Push、wechat_subscribe → 微信订阅消息、sms → 短信），走 feature flag + Mock 兜底。
 * 适配器本身已保证不抛异常（统一返回 {@see AdapterResult}），本类再以 try/catch 兜底确保「绝不抛、
 * 不阻塞主链路」：任一通道异常仅收敛为 ok=false 的结果项，站内通知写入不受影响。
 *
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致：本类逻辑薄，单测以「全关开关 →
 * 全降级、不抛」覆盖（{@see \App\Tests\Unit\AdapterNotificationPushSenderTest}），DI 装配靠运行时 smoke。
 */
final class AdapterNotificationPushSender implements NotificationPushSender
{
    public function __construct(private readonly ThirdPartyManager $thirdParty)
    {
    }

    public function deliver(int $userId, array $channels, array $payload): array
    {
        $results = array();
        foreach ($channels as $channel) {
            $channel = trim((string) $channel);
            if (!in_array($channel, self::EXTERNAL, true)) {
                continue;
            }

            $result = $this->send($channel, $userId, $payload);
            $results[] = array(
                'channel'  => $channel,
                'ok'       => $result->ok,
                'degraded' => $result->degraded,
                'message'  => $result->message,
            );
        }

        return $results;
    }

    /**
     * 投递单个通道；适配器异常已被适配层收敛，此处再兜底一层（绝不抛）。
     *
     * @param array<string, mixed> $payload
     */
    private function send(string $channel, int $userId, array $payload): AdapterResult
    {
        try {
            return match ($channel) {
                self::CHANNEL_PUSH   => $this->thirdParty->push()->push($userId, $payload),
                self::CHANNEL_WECHAT => $this->thirdParty->wechatSubscribe()->send(
                    (string) ($payload['openid'] ?? ''),
                    (string) ($payload['templateId'] ?? ''),
                    $payload
                ),
                self::CHANNEL_SMS    => $this->thirdParty->messaging()->sendSms(
                    (string) ($payload['mobile'] ?? ''),
                    $this->plainText($payload)
                ),
                default => AdapterResult::failure('未知推送通道：' . $channel),
            };
        } catch (Throwable $e) {
            // 旁路通知：异常收敛为失败结果（不抛、不阻塞站内通知主链路）。
            return AdapterResult::failure('推送通道异常已降级：' . $e->getMessage());
        }
    }

    /**
     * 把多语言通知降维为短信纯文本（标题 + 内容，中文优先）。
     *
     * @param array<string, mixed> $payload
     */
    private function plainText(array $payload): string
    {
        $title = Lang::pick($payload['title'] ?? null);
        $content = Lang::pick($payload['content'] ?? null);

        return trim($title . ' ' . $content);
    }
}
