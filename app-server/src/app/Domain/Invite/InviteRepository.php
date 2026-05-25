<?php

declare(strict_types=1);

namespace App\Domain\Invite;

/**
 * 邀请域仓储契约（hc_staff_account_relation 读 + hc_invite_record 写）
 *
 * 抽象「内部员工关联查询 + 邀请记录创建」，使 {@see InviteService} 的业务规则与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\InviteModel}（NotORM/MySQL），经 DI 单例 `inviteRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryInviteRepository），无需数据库即可覆盖业务分支。
 *
 * 行数据约定（与 hc_staff_account_relation / hc_invite_record 列对齐，沿用 {@see \App\Domain\User\UserRepository}
 * 单一形态口径）：关联数组以【数据库列名（snake_case）】为键，JSON/编解码（本域暂无 JSON 列）只在 Model 边界完成。
 */
interface InviteRepository
{
    /**
     * 查询当前账号命中的【有效（status=1）】内部员工关联（控制观众邀请入口显隐，US-044）。
     *
     * 匹配策略与 hc_staff_account_relation 的「user_id 最终回写 / mobile 过渡键」设计对齐：
     *  - 优先按已回写的 user_id 命中（账号创建后由后台回写）；
     *  - 未命中再按 mobile 过渡键命中（员工尚未回写 user_id 时仍可识别）。
     * 仅返回 status=1 的有效关联，禁用（status=0）视作未命中。
     *
     * @param int         $userId 当前登录用户 id（hc_user.user_id）
     * @param string|null $mobile 当前用户手机号（过渡键回退匹配；为空则只按 user_id 匹配）
     * @return array<string, mixed>|null 命中返回完整关联行，未命中返回 null
     */
    public function findActiveStaffRelation(int $userId, ?string $mobile): ?array;

    /**
     * 创建邀请记录并返回持久化后的完整行（含生成的自增 id 与数据库默认时间戳）。
     *
     * @param array<string, mixed> $attributes 以 hc_invite_record 列名为键
     *                                         （invite_code/inviter_user_id/is_internal_staff/staff_name/
     *                                          staff_department/page_type/lang/target_page/visit_status/remark）
     * @return array<string, mixed> 完整行
     */
    public function createInviteRecord(array $attributes): array;

    /**
     * 查询某邀请人的全部邀请记录（『我的邀请记录』US-045），按发起时间（created_at）倒序、同刻按 id 倒序。
     *
     * 仅返回 inviter_user_id 命中的本人记录（不跨用户）；归因字段（is_internal_staff/staff_name/
     * staff_department）为生成时快照，随行原样返回，序列化交由 {@see InvitePresenter}。
     *
     * @param int $userId 邀请人 user_id（hc_invite_record.inviter_user_id）
     * @return array<int, array<string, mixed>> 邀请记录行列表（snake_case 列名）；无记录返回空数组
     */
    public function listInviteRecords(int $userId): array;
}
