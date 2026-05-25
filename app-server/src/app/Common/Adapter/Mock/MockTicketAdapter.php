<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\TicketAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 票务 Mock：购票走降级提示、票状态返回模拟有效态，不阻塞本地主链路。
 */
final class MockTicketAdapter extends AbstractMockAdapter implements TicketAdapter
{
    protected function key(): string
    {
        return FeatureFlags::TICKET;
    }

    public function createOrder(array $payload): AdapterResult
    {
        return $this->run('createOrder', static fn (): AdapterResult => AdapterResult::degraded(
            '票务系统未接入，购票暂不可用',
            array(
                'order_no' => '',
                'pay_url'  => '',
                'payload'  => $payload,
            )
        ));
    }

    public function syncTicket(string $ticketNo): AdapterResult
    {
        return $this->run('syncTicket', static fn (): AdapterResult => AdapterResult::degraded(
            '票务系统未接入，返回模拟票状态',
            array(
                'ticket_no' => $ticketNo,
                'status'    => 'valid',
            )
        ));
    }
}
