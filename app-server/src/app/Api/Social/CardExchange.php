<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Social\CardExchangeService;

use function PhalApi\DI;

/**
 * 名片交换接口（发起 / 撤回 / 同意·拒绝 · 商务连接域 · US-050）
 *
 *  - request  → service=App.Social_CardExchange.request   （前端 requestCardExchange：POST /social/card-exchange）
 *  - respond  → service=App.Social_CardExchange.respond   （前端 respondCardExchange：POST /social/card-exchange/respond）
 *  - withdraw → service=App.Social_CardExchange.withdraw   （撤回；前端按需暴露，后端为 AC「已撤回」态完整性提供）
 *
 * 受限接口（loginRequired()=true）：发起/撤回/处理均为本人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则（已公开嘉宾校验 / 幂等 / 归属校验 / 授权生成）下沉纯类 {@see CardExchangeService}，
 * 本接口仅负责传输层（鉴权 / 取参）。返回前端契约 `{status: CardExchangeStatus}`。
 *
 * ⚠️ REST 路径（/social/card-exchange[/respond]）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class CardExchange extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'request' => array(
                'targetUserId' => array('name' => 'targetUserId', 'type' => 'string', 'require' => true, 'min' => 1),
                'applyMessage' => array('name' => 'applyMessage', 'type' => 'string', 'default' => ''),
            ),
            'withdraw' => array(
                'targetUserId' => array('name' => 'targetUserId', 'type' => 'string', 'require' => true, 'min' => 1),
            ),
            'respond' => array(
                // 申请 id（前端 respondCardExchange 入参名为 id），decision=agree|reject。
                'requestId' => array('name' => 'id', 'type' => 'string', 'require' => true, 'min' => 1),
                'decision'  => array('name' => 'decision', 'type' => 'string', 'require' => true),
            ),
        );
    }

    /**
     * 发起名片交换申请（前端 requestCardExchange({targetUserId})）。
     *
     * @return array{status: string} 前端契约
     * @throws BizException 目标非已公开嘉宾 / 向自己发起等（400/404/422）
     */
    public function request(): array
    {
        $message = trim((string) $this->applyMessage);

        return $this->service()->request(
            $this->currentUserId(),
            (int) $this->targetUserId,
            $message === '' ? null : $message,
        );
    }

    /**
     * 撤回我发起的待处理申请。
     *
     * @return array{status: string} 前端契约
     * @throws BizException 无待处理申请可撤回（422）
     */
    public function withdraw(): array
    {
        return $this->service()->withdraw(
            $this->currentUserId(),
            (int) $this->targetUserId,
        );
    }

    /**
     * 处理名片交换申请（前端 respondCardExchange({id, decision})）。
     *
     * @return array{status: string} 前端契约
     * @throws BizException 申请不存在 / 非本人申请 / 已处理（404/403/422）
     */
    public function respond(): array
    {
        return $this->service()->respond(
            $this->currentUserId(),
            (int) $this->requestId,
            (string) $this->decision,
        );
    }

    private function service(): CardExchangeService
    {
        return new CardExchangeService(DI()->userRepository, DI()->audienceCardRepository);
    }
}
