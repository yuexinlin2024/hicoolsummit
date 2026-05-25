<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\PushAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * App Push Mock：视作已投递到 Mock 通道；推送为旁路通知，失败不影响主链路。
 */
final class MockPushAdapter extends AbstractMockAdapter implements PushAdapter
{
    protected function key(): string
    {
        return FeatureFlags::PUSH;
    }

    public function push(int $userId, array $payload): AdapterResult
    {
        return $this->run('push', static fn (): AdapterResult => AdapterResult::degraded(
            'Push 通道未接入，已投递到 Mock 通道',
            array(
                'user_id'    => $userId,
                'message_id' => 'mock-push',
            )
        ));
    }
}
