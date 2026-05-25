<?php

declare(strict_types=1);

namespace App\Domain\Notice;

use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 通知读取服务（notification-list / notification-detail · US-055）
 *
 * 收口通知读取的业务规则（与存储解耦、纯类可测）：
 *  - 列表：当前用户全部通知，按创建时间倒序（仓储职责），逐行经 {@see NoticePresenter} 序列化；
 *  - 详情：按归属取一条（非本人通知 → 404），进详情更新已读（AC#2「进详情更新已读」）后返回。
 *
 * 鉴权由接口层 loginRequired() 保证（通知为 per-user 私有数据），本服务按 userId 收口业务，可独立单测。
 */
final class NoticeService
{
    public function __construct(private readonly NoticeRepository $notices)
    {
    }

    /**
     * 当前用户的通知列表（按时间倒序，含未读标记）。
     *
     * @param int $userId 当前用户 user_id
     * @return array<int, array<string, mixed>> 前端 Notice[] 契约
     */
    public function list(int $userId): array
    {
        $rows = $this->notices->listForUser($userId);

        return array_map(static fn (array $row): array => NoticePresenter::toApi($row), $rows);
    }

    /**
     * 通知详情（进详情更新已读）。
     *
     * @param int $userId   当前用户 user_id
     * @param int $noticeId 通知主键 notice_id
     * @return array<string, mixed> 前端 Notice 契约（read=true）
     * @throws BizException 通知不存在或不属于当前用户（404）
     */
    public function detail(int $userId, int $noticeId): array
    {
        $row = $this->notices->findForUser($noticeId, $userId);
        if ($row === null) {
            throw new BizException('通知不存在', Code::NOT_FOUND);
        }

        // 进详情更新已读：未读才落库（幂等），并令出参反映已读态。
        if ((int) ($row['is_read'] ?? 0) !== 1) {
            $this->notices->markRead($noticeId, $userId);
            $row['is_read'] = 1;
        }

        return NoticePresenter::toApi($row);
    }
}
