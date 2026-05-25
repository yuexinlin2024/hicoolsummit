<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\LiveAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 保利威直播 / 回放 Mock：返回降级的模拟房间 / 回放信息，不阻塞活动主链路。
 */
final class MockLiveAdapter extends AbstractMockAdapter implements LiveAdapter
{
    protected function key(): string
    {
        return FeatureFlags::POLYV;
    }

    public function getRoom(string $roomId): AdapterResult
    {
        return $this->run('getRoom', static fn (): AdapterResult => AdapterResult::degraded(
            '保利威未接入，返回模拟直播房间信息',
            array(
                'room_id'  => $roomId,
                'status'   => 'unknown',
                'play_url' => '',
            )
        ));
    }

    public function getPlayback(string $roomId): AdapterResult
    {
        return $this->run('getPlayback', static fn (): AdapterResult => AdapterResult::degraded(
            '保利威未接入，回放暂不可用',
            array(
                'room_id'    => $roomId,
                'replay_url' => '',
                'ready'      => false,
            )
        ));
    }
}
