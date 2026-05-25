<?php

declare(strict_types=1);

namespace App\Api;

use App\Common\BaseApi;
use App\Domain\Notice\NoticeService;

use function PhalApi\DI;

/**
 * 通知接口（通知域 · US-055）
 *
 * service=App.Notice.index  → \App\Api\Notice::index （前端 service：GET /notice/list）
 * service=App.Notice.detail → \App\Api\Notice::detail（前端 service：GET /notice/detail?id=）
 *
 * 受限接口（通知为 per-user 私有数据，未登录由 BaseApi::userCheck() 抛 401）：
 * 业务规则（列表倒序 / 详情归属校验 / 进详情更新已读）下沉纯类 {@see NoticeService}，本接口仅负责传输层。
 * 返回前端 `Notice` / `Notice[]` 契约（camelCase，可翻译字段保留 {zh,en}）。
 *
 * ⚠️ REST 路径（/notice/list、/notice/detail）→ service 映射由部署层（Nginx 重写）承载，
 *    与既有接口同口径，不在本 story 收口范围。
 */
class Notice extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'detail' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'require' => true, 'min' => 1),
            ),
        );
    }

    /**
     * 通知列表（按时间倒序，含未读标记）。
     *
     * @return array<int, array<string, mixed>> 前端 Notice[]
     */
    public function index(): array
    {
        return $this->service()->list($this->currentUserId());
    }

    /**
     * 通知详情（进详情更新已读）。
     *
     * @return array<string, mixed> 前端 Notice
     */
    public function detail(): array
    {
        return $this->service()->detail($this->currentUserId(), (int) $this->id);
    }

    private function service(): NoticeService
    {
        return new NoticeService(DI()->noticeRepository);
    }
}
