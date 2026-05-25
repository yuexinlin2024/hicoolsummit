<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\WechatSubscribeAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 微信订阅消息 Mock：视作已投递到 Mock 通道；为旁路通知，失败不影响主链路。
 */
final class MockWechatSubscribeAdapter extends AbstractMockAdapter implements WechatSubscribeAdapter
{
    protected function key(): string
    {
        return FeatureFlags::WECHAT_SUBSCRIBE;
    }

    public function send(string $openid, string $templateId, array $data): AdapterResult
    {
        return $this->run('send', static fn (): AdapterResult => AdapterResult::degraded(
            '微信订阅消息未接入，已投递到 Mock 通道',
            array(
                'open_id'     => $openid,
                'template_id' => $templateId,
                'message_id'  => 'mock-wx-subscribe',
            )
        ));
    }
}
