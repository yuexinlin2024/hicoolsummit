<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Domain\Notice\NoticeRepository;

/**
 * 统一角标计数聚合服务（US-055 AC#4 · 单一口径）
 *
 * 聚合「未读通知数」与「联系记录待处理数」为单一接口，供 app『我的』页双卡角标（US-071：
 * 联系记录红色徽标 + 通知橙色徽标）与通知红点统一读取，避免各端各自统计导致角标不一致
 * （对应原始 PRD §3.9.5）。
 *
 * 跨域聚合：注入通知仓储（{@see NoticeRepository}）+ 联系记录仓储（{@see MessageRepository}），
 * 各自的计数定义（通知 is_read=0 / 联系记录 status=pending）下沉对应仓储，本服务只做组装、纯类可测。
 */
final class BadgeCountService
{
    public function __construct(
        private readonly NoticeRepository $notices,
        private readonly MessageRepository $messages,
    ) {
    }

    /**
     * 当前用户的统一角标计数。
     *
     * @param int $userId 当前用户 user_id（<=0 游客返回全 0）
     * @return array{noticeUnread: int, messagePending: int}
     */
    public function counts(int $userId): array
    {
        if ($userId <= 0) {
            return array('noticeUnread' => 0, 'messagePending' => 0);
        }

        return array(
            'noticeUnread'   => $this->notices->countUnread($userId),
            'messagePending' => $this->messages->countPending($userId),
        );
    }
}
