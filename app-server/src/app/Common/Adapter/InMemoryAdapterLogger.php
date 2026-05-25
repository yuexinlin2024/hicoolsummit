<?php

declare(strict_types=1);

namespace App\Common\Adapter;

/**
 * 内存日志实现：把记录收集到数组，供测试断言「调用有日志、异常有记录」。
 *
 * 每条记录形如 ['level' => 'info'|'error', 'message' => string, 'context' => array]。
 */
final class InMemoryAdapterLogger implements AdapterLoggerInterface
{
    /** @var array<int, array{level: string, message: string, context: array<string, mixed>}> */
    private array $records = array();

    public function info(string $message, array $context = array()): void
    {
        $this->records[] = array('level' => 'info', 'message' => $message, 'context' => $context);
    }

    public function error(string $message, array $context = array()): void
    {
        $this->records[] = array('level' => 'error', 'message' => $message, 'context' => $context);
    }

    /**
     * 全部记录。
     *
     * @return array<int, array{level: string, message: string, context: array<string, mixed>}>
     */
    public function records(): array
    {
        return $this->records;
    }

    /**
     * 按级别过滤记录。
     *
     * @return array<int, array{level: string, message: string, context: array<string, mixed>}>
     */
    public function recordsByLevel(string $level): array
    {
        return array_values(array_filter(
            $this->records,
            static fn (array $r): bool => $r['level'] === $level
        ));
    }

    public function count(): int
    {
        return count($this->records);
    }

    public function clear(): void
    {
        $this->records = array();
    }
}
