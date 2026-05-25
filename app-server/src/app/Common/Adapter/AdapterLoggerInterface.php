<?php

declare(strict_types=1);

namespace App\Common\Adapter;

/**
 * 适配层日志契约（AC#3「适配层调用有日志与异常记录」）
 *
 * 适配器不直接耦合具体日志实现（PhalApi FileLogger）便于单测：
 *  - 生产：{@see PhalApiAdapterLogger} 桥接 PhalApi 统一文件日志；
 *  - 测试：{@see InMemoryAdapterLogger} 收集记录后断言；
 *  - 静默：{@see NullAdapterLogger} 空实现。
 */
interface AdapterLoggerInterface
{
    /**
     * 记录普通调用信息（如：解析到哪个适配器、发起调用）。
     *
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = array()): void;

    /**
     * 记录异常 / 错误（如：适配器调用抛出异常）。
     *
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = array()): void;
}
