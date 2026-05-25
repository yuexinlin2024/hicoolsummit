<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\ExhibitorSyncAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 老展商同步 Mock：返回空增量，同步任务静默跳过，本地展商数据不变。
 */
final class MockExhibitorSyncAdapter extends AbstractMockAdapter implements ExhibitorSyncAdapter
{
    protected function key(): string
    {
        return FeatureFlags::EXHIBITOR_SYNC;
    }

    public function pull(?string $cursor = null): AdapterResult
    {
        return $this->run('pull', static fn (): AdapterResult => AdapterResult::degraded(
            '老展商系统未接入，跳过同步',
            array(
                'items'       => array(),
                'next_cursor' => $cursor,
            )
        ));
    }
}
