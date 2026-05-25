<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Notice\NotificationPushSender;

/**
 * 外部推送投递 · 记录式测试替身
 *
 * 仅供单元测试使用，记录每次投递调用（userId / channels / payload），并按构造参数模拟成功或失败结果，
 * 用于断言 {@see \App\Domain\Notice\NotificationService} 的「先写站内、再按通道旁路推送、推送失败不阻塞」行为。
 * 与生产实现 {@see \App\Model\AdapterNotificationPushSender} 一样【绝不抛异常】。
 */
final class RecordingNotificationPushSender implements NotificationPushSender
{
    /** @var array<int, array{userId: int, channels: string[], payload: array<string, mixed>}> */
    public array $calls = array();

    public function __construct(private readonly bool $simulateFailure = false)
    {
    }

    public function deliver(int $userId, array $channels, array $payload): array
    {
        $this->calls[] = array('userId' => $userId, 'channels' => $channels, 'payload' => $payload);

        $results = array();
        foreach ($channels as $channel) {
            $results[] = array(
                'channel'  => (string) $channel,
                'ok'       => !$this->simulateFailure,
                'degraded' => !$this->simulateFailure,
                'message'  => $this->simulateFailure ? '模拟推送失败' : '已投递到 Mock 通道',
            );
        }

        return $results;
    }

    /** 投递调用总次数（有外部通道时每个目标用户一次）。 */
    public function callCount(): int
    {
        return count($this->calls);
    }
}
