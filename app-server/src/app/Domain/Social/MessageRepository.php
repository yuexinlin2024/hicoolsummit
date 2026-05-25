<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 联系记录仓储契约（hc_message · 非会话式联系记录）
 *
 * 抽象「联系记录列表（按归属 + 分类 + 状态过滤、倒序）/ 详情读取 + 标记已读 + 待处理计数」，使
 * {@see MessageService} 与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\MessageModel}（NotORM/MySQL），经 DI 单例 `messageRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryMessageRepository），无需数据库即可覆盖业务分支。
 *
 * 行数据约定（与 hc_message 列对齐，沿用既有单一形态口径）：
 *  - 关联数组以【数据库列名（snake_case）】为键：message_id / owner_user_id / category / from_user_id /
 *    from_name / from_company / from_title / from_identity_tags / contact_type / summary / full_content /
 *    source / status / is_read / contact / exchange_request_id / exchange_status / resolved_at / handler /
 *    created_at / updated_at。
 *  - JSON 列（from_company/from_title/from_identity_tags/summary/full_content/source/contact/handler）
 *    在契约层一律为 PHP 数组（JSON 编解码只在 Model 边界完成）；is_read 为整数（1/0）。
 *  - owner_user_id = 记录归属/接收方；嘉宾在此承载收到的名片交换申请（category=card_request）。
 *
 * US-055 消费：联系记录列表 / 详情 / 待处理数（status=pending 的统一角标计数聚合）。
 */
interface MessageRepository
{
    /**
     * 取某接收方（owner）的联系记录，可按分类 / 处理状态过滤，按创建时间、主键倒序（最新在前）。
     *
     * @param int         $ownerUserId 记录归属/接收方用户 id（hc_user.user_id）
     * @param string|null $category    分类过滤：guest|audience|card_request（null=全部）
     * @param string|null $status      处理状态过滤：pending|following|done|closed（null=全部）
     * @return array<int, array<string, mixed>> 联系记录行列表（JSON 列已解码为数组；ownerUserId<=0 返回空数组）
     */
    public function listForOwner(int $ownerUserId, ?string $category, ?string $status): array;

    /**
     * 按主键查找一条属于该接收方的联系记录（归属校验：非本人记录返回 null）。
     *
     * @param int $messageId   记录主键 message_id
     * @param int $ownerUserId 记录归属/接收方用户 id
     * @return array<string, mixed>|null 命中且属于该接收方返回完整行，否则返回 null
     */
    public function findForOwner(int $messageId, int $ownerUserId): ?array;

    /**
     * 标记一条属于该接收方的联系记录为已读（幂等：已读再标记无副作用）。
     *
     * @param int $messageId   记录主键 message_id
     * @param int $ownerUserId 记录归属/接收方用户 id（限定本人，避免越权改他人记录）
     */
    public function markRead(int $messageId, int $ownerUserId): void;

    /**
     * 该接收方的待处理联系记录数（status=pending）。
     *
     * 供统一角标计数聚合（US-055 AC#4：个人中心「联系记录」卡红色徽标单一口径）。
     *
     * @param int $ownerUserId 记录归属/接收方用户 id
     * @return int 待处理条数（ownerUserId<=0 返回 0）
     */
    public function countPending(int $ownerUserId): int;
}
