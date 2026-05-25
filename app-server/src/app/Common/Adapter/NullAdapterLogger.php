<?php

declare(strict_types=1);

namespace App\Common\Adapter;

/**
 * 空日志实现：丢弃所有记录。
 *
 * 用于不需要观测适配层日志的场景（或显式关闭日志）。
 */
final class NullAdapterLogger implements AdapterLoggerInterface
{
    public function info(string $message, array $context = array()): void
    {
        // no-op
    }

    public function error(string $message, array $context = array()): void
    {
        // no-op
    }
}
