<?php

declare(strict_types=1);

namespace App\Api\Ticket;

use App\Common\BaseApi;
use App\Domain\Ticket\StampService;

use function PhalApi\DI;

/**
 * 展台集章接口（集章进度查询 + 打卡 · 票务域 · US-040）
 *
 * service=App.Ticket_Stamp.progress → \App\Api\Ticket\Stamp::progress（前端 service：GET /ticket/stamps）
 * service=App.Ticket_Stamp.stamp    → \App\Api\Ticket\Stamp::stamp   （前端 service：POST /ticket/stamp）
 *
 * 受限接口（loginRequired()=true）：集章为本人数据，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则下沉纯类 {@see StampService}（进度派生 / 每展台仅一次 / 集齐生成兑换码），本接口仅负责传输层。
 * 返回前端 `StampProgress` / `{success}` 契约（camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * ⚠️ REST 路径（/ticket/stamps、/ticket/stamp）→ service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Stamp extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'stamp' => array(
                'boothId' => array('name' => 'boothId', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 集章进度（前端 StampProgress）。
     *
     * @return array<string, mixed>
     */
    public function progress(): array
    {
        return $this->service()->progress($this->currentUserId());
    }

    /**
     * 展台打卡（每个展台仅一次；前端 {success}）。
     *
     * @return array{success: bool}
     */
    public function stamp(): array
    {
        return $this->service()->stamp($this->currentUserId(), trim((string) $this->boothId));
    }

    private function service(): StampService
    {
        return new StampService(DI()->ticketRepository);
    }
}
