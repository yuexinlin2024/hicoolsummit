<?php

declare(strict_types=1);

namespace App\Common\Adapter;

use PhalApi\Logger;

/**
 * PhalApi 日志桥接：把适配层日志写入框架统一文件日志（runtime/log）。
 *
 * 生产装配（src/bootstrap.php 的 $di->thirdParty）使用本桥接，
 * 使适配层调用与异常落入与全站一致的日志通道。
 */
final class PhalApiAdapterLogger implements AdapterLoggerInterface
{
    public function __construct(private readonly Logger $logger)
    {
    }

    public function info(string $message, array $context = array()): void
    {
        $this->logger->info($message, $context);
    }

    public function error(string $message, array $context = array()): void
    {
        $this->logger->error($message, $context);
    }
}
