<?php

declare(strict_types=1);

namespace App\Api\Ticket;

use App\Common\Auth\Permission;
use App\Common\BaseApi;
use App\Domain\Ticket\GiftVerifyService;

use function PhalApi\DI;

/**
 * 礼品核验 / 发放接口（工作人员 · 票务域 · US-040）
 *
 * service=App.Ticket_Gift.verify  → \App\Api\Ticket\Gift::verify （前端 service：GET /ticket/gift/verify）
 * service=App.Ticket_Gift.deliver → \App\Api\Ticket\Gift::deliver（前端 service：POST /ticket/gift/deliver）
 *
 * 受限接口（loginRequired()=true）+ 工作人员权限（{@see Permission::STAFF_GIFT_VERIFY}）：
 * 未登录由 {@see BaseApi::userCheck()} 抛 401；登录但非工作人员经 PermissionGuard 抛 403（gift-verify 页仅工作人员可见）。
 * 业务规则下沉纯类 {@see GiftVerifyService}（核验查询 / 发放校验防重），本接口仅负责传输层（鉴权 / 取参）。
 * 返回前端 `GiftVerifyResult` / `{delivered}` 契约（camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * ⚠️ REST 路径（/ticket/gift/verify、/ticket/gift/deliver）→ service 的映射由部署层（Nginx 重写）承载。
 */
class Gift extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'verify' => array(
                'redeemCode' => array('name' => 'redeemCode', 'type' => 'string', 'default' => ''),
            ),
            'deliver' => array(
                'redeemCode' => array('name' => 'redeemCode', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 礼品核验查询（前端 GiftVerifyResult）。
     *
     * @return array<string, mixed>
     */
    public function verify(): array
    {
        $this->access()->requirePermission(Permission::STAFF_GIFT_VERIFY);

        return $this->service()->verify(trim((string) $this->redeemCode));
    }

    /**
     * 确认发放礼品（记录时间与状态 + 防重；前端 {delivered}）。
     *
     * @return array{delivered: bool}
     */
    public function deliver(): array
    {
        $this->access()->requirePermission(Permission::STAFF_GIFT_VERIFY);

        return $this->service()->deliver(trim((string) $this->redeemCode), $this->currentUserId());
    }

    private function service(): GiftVerifyService
    {
        return new GiftVerifyService(DI()->ticketRepository);
    }
}
