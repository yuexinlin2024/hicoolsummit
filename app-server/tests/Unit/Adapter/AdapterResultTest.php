<?php

declare(strict_types=1);

namespace App\Tests\Unit\Adapter;

use App\Common\Adapter\AdapterResult;
use PHPUnit\Framework\TestCase;

final class AdapterResultTest extends TestCase
{
    public function testSuccessIsOkAndNotDegraded(): void
    {
        $r = AdapterResult::success(array('a' => 1), 'done');

        $this->assertTrue($r->ok);
        $this->assertFalse($r->degraded);
        $this->assertSame(array('a' => 1), $r->data);
        $this->assertSame('done', $r->message);
    }

    public function testDegradedIsOkButFlaggedDegraded(): void
    {
        // 降级仍可继续主链路（ok=true），但标记 degraded=true 让调用方知晓为兜底数据
        $r = AdapterResult::degraded('未接入', array('mock' => true));

        $this->assertTrue($r->ok);
        $this->assertTrue($r->degraded);
        $this->assertSame(array('mock' => true), $r->data);
        $this->assertSame('未接入', $r->message);
    }

    public function testFailureIsNotOk(): void
    {
        $r = AdapterResult::failure('boom');

        $this->assertFalse($r->ok);
        $this->assertFalse($r->degraded);
        $this->assertSame(array(), $r->data);
        $this->assertSame('boom', $r->message);
    }

    public function testToArrayShape(): void
    {
        $r = AdapterResult::degraded('m', array('k' => 'v'));

        $this->assertSame(
            array('ok' => true, 'degraded' => true, 'data' => array('k' => 'v'), 'message' => 'm'),
            $r->toArray()
        );
    }
}
