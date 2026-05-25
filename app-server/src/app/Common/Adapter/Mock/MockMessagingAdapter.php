<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\MessagingAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 短信 / 邮件 Mock：视作已投递到 Mock 通道，开发期发码 / 通知不阻塞主链路。
 */
final class MockMessagingAdapter extends AbstractMockAdapter implements MessagingAdapter
{
    protected function key(): string
    {
        return FeatureFlags::MESSAGING;
    }

    public function sendSms(string $mobile, string $content, array $params = array()): AdapterResult
    {
        return $this->run('sendSms', static fn (): AdapterResult => AdapterResult::degraded(
            '短信网关未接入，已投递到 Mock 通道',
            array(
                'mobile'     => $mobile,
                'message_id' => 'mock-sms',
            )
        ));
    }

    public function sendEmail(string $to, string $subject, string $content): AdapterResult
    {
        return $this->run('sendEmail', static fn (): AdapterResult => AdapterResult::degraded(
            '邮件网关未接入，已投递到 Mock 通道',
            array(
                'to'         => $to,
                'message_id' => 'mock-email',
            )
        ));
    }
}
