<?php

declare(strict_types=1);

namespace App\Tests\Unit\Adapter;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\InMemoryAdapterLogger;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AbstractMockAdapterTest extends TestCase
{
    /**
     * 暴露受保护的 run() 以便测试日志 / 异常守卫行为。
     */
    private function makeAdapter(InMemoryAdapterLogger $logger, bool $enabled = false): object
    {
        return new class($logger, $enabled) extends AbstractMockAdapter {
            protected function key(): string
            {
                return 'demo';
            }

            public function callRun(string $action, callable $fn): AdapterResult
            {
                return $this->run($action, $fn);
            }
        };
    }

    public function testRunLogsInfoBeforeCall(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = $this->makeAdapter($logger, true);

        $result = $adapter->callRun('doThing', static fn (): AdapterResult => AdapterResult::degraded('ok'));

        $this->assertTrue($result->ok);
        $this->assertTrue($result->degraded);

        $infos = $logger->recordsByLevel('info');
        $this->assertCount(1, $infos);
        $this->assertSame('thirdparty.call', $infos[0]['message']);
        $this->assertSame('demo', $infos[0]['context']['adapter']);
        $this->assertSame('doThing', $infos[0]['context']['action']);
        $this->assertTrue($infos[0]['context']['enabled']);
        $this->assertSame('mock', $infos[0]['context']['impl']);
    }

    public function testRunCatchesExceptionLogsErrorAndReturnsFailure(): void
    {
        $logger  = new InMemoryAdapterLogger();
        $adapter = $this->makeAdapter($logger);

        // 业务回调抛异常：run() 不应向上抛，而应记 error 并返回 failure（不阻塞主链路）
        $result = $adapter->callRun('boom', static function (): AdapterResult {
            throw new RuntimeException('network down');
        });

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('network down', $result->message);

        $errors = $logger->recordsByLevel('error');
        $this->assertCount(1, $errors);
        $this->assertSame('thirdparty.error', $errors[0]['message']);
        $this->assertSame('demo', $errors[0]['context']['adapter']);
        $this->assertSame('boom', $errors[0]['context']['action']);
        $this->assertSame('network down', $errors[0]['context']['error']);
    }
}
