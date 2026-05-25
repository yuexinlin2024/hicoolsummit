<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\ExhibitorSyncAdapter;

/**
 * 老展商同步适配器 · 测试替身（返回预置 {@see AdapterResult}）
 *
 * 使 {@see \App\Domain\Exhibitor\ExhibitorSyncService} 无需 DI / 第三方真实接入即可单测各分支：
 *  - withSuccess()  ：真实成功，携带条目；
 *  - withDegraded() ：降级（未接入），空增量；
 *  - withFailure()  ：调用失败（ok=false）。
 * 记录最后一次 pull 的 cursor，供断言透传。
 */
final class StubExhibitorSyncAdapter implements ExhibitorSyncAdapter
{
    private ?string $lastCursor = null;

    private function __construct(
        private readonly AdapterResult $result,
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public static function withSuccess(array $items, ?string $nextCursor = null, string $message = ''): self
    {
        return new self(AdapterResult::success(
            array('items' => $items, 'next_cursor' => $nextCursor),
            $message,
        ));
    }

    public static function withDegraded(string $message = '未接入'): self
    {
        return new self(AdapterResult::degraded(
            $message,
            array('items' => array(), 'next_cursor' => null),
        ));
    }

    public static function withFailure(string $message = '调用失败'): self
    {
        return new self(AdapterResult::failure($message));
    }

    public function pull(?string $cursor = null): AdapterResult
    {
        $this->lastCursor = $cursor;

        return $this->result;
    }

    public function lastCursor(): ?string
    {
        return $this->lastCursor;
    }
}
