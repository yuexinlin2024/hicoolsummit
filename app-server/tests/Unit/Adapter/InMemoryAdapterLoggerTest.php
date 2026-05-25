<?php

declare(strict_types=1);

namespace App\Tests\Unit\Adapter;

use App\Common\Adapter\InMemoryAdapterLogger;
use App\Common\Adapter\NullAdapterLogger;
use PHPUnit\Framework\TestCase;

final class InMemoryAdapterLoggerTest extends TestCase
{
    public function testCollectsInfoAndErrorRecords(): void
    {
        $logger = new InMemoryAdapterLogger();
        $logger->info('hello', array('a' => 1));
        $logger->error('boom', array('b' => 2));

        $this->assertSame(2, $logger->count());

        $records = $logger->records();
        $this->assertSame('info', $records[0]['level']);
        $this->assertSame('hello', $records[0]['message']);
        $this->assertSame(array('a' => 1), $records[0]['context']);
        $this->assertSame('error', $records[1]['level']);
    }

    public function testRecordsByLevelFilters(): void
    {
        $logger = new InMemoryAdapterLogger();
        $logger->info('i1');
        $logger->info('i2');
        $logger->error('e1');

        $this->assertCount(2, $logger->recordsByLevel('info'));
        $this->assertCount(1, $logger->recordsByLevel('error'));
    }

    public function testClearResetsRecords(): void
    {
        $logger = new InMemoryAdapterLogger();
        $logger->info('x');
        $logger->clear();

        $this->assertSame(0, $logger->count());
    }

    public function testNullLoggerIsNoOp(): void
    {
        $logger = new NullAdapterLogger();
        $logger->info('x', array('y' => 1));
        $logger->error('z');

        // 仅验证不抛异常 / 无副作用
        $this->assertTrue(true);
    }
}
