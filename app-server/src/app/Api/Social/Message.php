<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\BaseApi;
use App\Domain\Social\MessageService;

use function PhalApi\DI;

/**
 * 联系记录接口（商务连接域 · US-055）
 *
 * service=App.Social_Message.index  → \App\Api\Social\Message::index （前端 service：GET /social/messages）
 * service=App.Social_Message.detail → \App\Api\Social\Message::detail（前端 service：GET /social/message?id=）
 *
 * 受限接口（联系记录为 per-user 私有数据，未登录由 BaseApi::userCheck() 抛 401）：
 * 业务规则（搜索 + 全部/嘉宾/观众/名片申请 Tab + 状态 + 倒序、详情归属校验 + 进详情更新已读）下沉纯类
 * {@see MessageService}，本接口仅负责传输层（取过滤参数 + 注入当前接收方 id）。
 * 返回前端 `MessageRecord` / `MessageRecord[]` 契约（camelCase）；嘉宾收到的「交换名片申请」即
 * category=card_request 记录随列表/详情天然承载。
 *
 * 列表过滤参数为前端契约【超集】（前端 getMessageList() 当前不传参 → 缺省返回全部，按需暴露）。
 *
 * ⚠️ REST 路径（/social/messages、/social/message）→ service 映射由部署层（Nginx 重写）承载，
 *    与既有接口同口径，不在本 story 收口范围。
 */
class Message extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'index' => array(
                // 全部/嘉宾/观众/名片申请 Tab + 状态 + 搜索（缺省=全部，非白名单值由 service 忽略）。
                'category' => array('name' => 'category', 'type' => 'string', 'default' => ''),
                'status'   => array('name' => 'status', 'type' => 'string', 'default' => ''),
                'keyword'  => array('name' => 'keyword', 'type' => 'string', 'default' => ''),
            ),
            'detail' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'require' => true, 'min' => 1),
            ),
        );
    }

    /**
     * 联系记录列表（搜索 + Tab + 状态 + 倒序）。
     *
     * @return array<int, array<string, mixed>> 前端 MessageRecord[]
     */
    public function index(): array
    {
        return $this->service()->list($this->currentUserId(), array(
            'category' => (string) $this->category,
            'status'   => (string) $this->status,
            'keyword'  => (string) $this->keyword,
        ));
    }

    /**
     * 联系记录详情（进详情更新已读）。
     *
     * @return array<string, mixed> 前端 MessageRecord
     */
    public function detail(): array
    {
        return $this->service()->detail($this->currentUserId(), (int) $this->id);
    }

    private function service(): MessageService
    {
        return new MessageService(DI()->messageRepository);
    }
}
