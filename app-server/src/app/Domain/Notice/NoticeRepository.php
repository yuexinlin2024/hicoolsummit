<?php

declare(strict_types=1);

namespace App\Domain\Notice;

/**
 * 通知仓储契约（hc_notice · per-user 单条，is_read 行级）
 *
 * 抽象「通知列表 / 详情读取 + 标记已读 + 未读计数」，使 {@see NoticeService} 与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\NoticeModel}（NotORM/MySQL），经 DI 单例 `noticeRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryNoticeRepository），无需数据库即可覆盖业务分支。
 *
 * 行数据约定（与 hc_notice 列对齐，沿用 {@see \App\Domain\Social\AudienceCardRepository} 单一形态口径）：
 *  - 关联数组以【数据库列名（snake_case）】为键：notice_id / user_id / type / title / content /
 *    is_read / link / action_label / tone / icon / sender / related / tip / created_at / updated_at。
 *  - JSON 列（title/content/action_label/sender/related/tip）在契约层一律为 PHP 数组
 *    （JSON 编解码只在 Model 边界完成）；is_read 为整数（1=已读 / 0=未读）。
 *
 * US-055 消费：通知列表（按时间倒序）/ 详情（进详情更新已读）/ 未读数（统一角标计数聚合）。
 */
interface NoticeRepository
{
    /**
     * 按用户 id 取全部通知，按创建时间、主键倒序（最新在前）。
     *
     * @param int $userId 通知归属用户 id（hc_user.user_id）
     * @return array<int, array<string, mixed>> 通知行列表（JSON 列已解码为数组；userId<=0 返回空数组）
     */
    public function listForUser(int $userId): array;

    /**
     * 按主键查找一条属于该用户的通知（归属校验：非本人通知返回 null）。
     *
     * @param int $noticeId 通知主键 notice_id
     * @param int $userId    通知归属用户 id（hc_user.user_id）
     * @return array<string, mixed>|null 命中且属于该用户返回完整行，否则返回 null
     */
    public function findForUser(int $noticeId, int $userId): ?array;

    /**
     * 标记一条属于该用户的通知为已读（幂等：已读再标记无副作用）。
     *
     * @param int $noticeId 通知主键 notice_id
     * @param int $userId    通知归属用户 id（限定本人，避免越权改他人通知）
     */
    public function markRead(int $noticeId, int $userId): void;

    /**
     * 该用户的未读通知数（is_read=0）。
     *
     * 供统一角标计数聚合（US-055 AC#4：通知红点 + 个人中心「通知」卡角标单一口径）。
     *
     * @param int $userId 通知归属用户 id（hc_user.user_id）
     * @return int 未读条数（userId<=0 返回 0）
     */
    public function countUnread(int $userId): int;

    /**
     * 创建一条通知（per-user 单条），返回新通知主键 notice_id。
     *
     * 通知创建/发送（US-101）的写入口：供 admin 通知推送（US-097）与各业务事件
     * （报名/直播/门票/邀请成功/交流意向被转达/名片交换结果/系统公告）经
     * {@see NotificationService} 调用。写入后即可被通知列表/详情（US-055）与
     * 前端通知页（US-057）消费（无需新增读接口，沿用既有读路径，US-055 AC#4）。
     *
     * @param array<string, mixed> $attributes 通知列覆盖，键为数据库列名（snake_case），至少含
     *        user_id/type/title/content；JSON 列（title/content/action_label/sender/related/tip）
     *        在契约层一律传 PHP 数组，JSON 编码只在 Model 边界完成（同 {@see create} 之外的读取口径）。
     * @return int 新通知 notice_id（写入失败返回 0）
     */
    public function create(array $attributes): int;
}
