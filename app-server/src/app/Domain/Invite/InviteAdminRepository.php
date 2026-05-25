<?php

declare(strict_types=1);

namespace App\Domain\Invite;

/**
 * 邀请域【后台运营】仓储契约（hc_staff_account_relation 关联写 + hc_invite_record 全量查询 · US-110 / admin US-095/096）
 *
 * 与 C 端读写仓储 {@see InviteRepository}（{@see \App\Model\InviteModel}）分工
 * （沿用 US-106 票务 / US-108 合作「读写同表、不同职责」拆法）：
 *  - InviteRepository（C 端）：员工关联【状态读】（控制邀请入口显隐 US-044）+ 邀请记录【生成写】/【本人查询】（US-045）；
 *  - InviteAdminRepository（后台）：内部员工账号关联【全量读 + 增改】（运营维护）+ 邀请记录【跨用户全量 + 多维筛选读】（供查询 / 导出）。
 *  两者读 / 写同一批表、职责不同，各自独立 Model + DI 闭包，互不耦合。
 *
 * 行形态约定（与活动 / 票务 / 展商 / 合作域对称）：契约层只承诺关联数组、列名 snake_case（本域两表均无 JSON 列，
 * 员工姓名 / 部门 / 工号为单语言纯文本 VARCHAR）。业务 / 服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 */
interface InviteAdminRepository
{
    // ───────────────────────── 内部员工账号关联（hc_staff_account_relation） ─────────────────────────

    /**
     * 按筛选读取内部员工账号关联列表（运营管理，【含禁用项】，按 id 升序）。
     *
     * 区别于 C 端 {@see InviteRepository::findActiveStaffRelation}（仅 status=1 单条命中）：后台需见全部以维护。
     *
     * 支持的筛选键（均可选，缺省 / 空串视作不过滤）：
     *  - name       (string) ：员工姓名（staff_name 模糊匹配）
     *  - department (string) ：部门（department 模糊匹配）
     *  - mobile     (string) ：手机号（mobile 模糊匹配）
     *  - status     (string) ：关联状态（'0'/'1' 精确匹配；空串不过滤）
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>> hc_staff_account_relation 行
     */
    public function listStaffRelations(array $filters): array;

    /**
     * 按主键查关联行（供 update 前存在性校验、序列化）。
     *
     * @param int $id 关联 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中行，否则 null
     */
    public function findStaffRelation(int $id): ?array;

    /**
     * 按手机号查关联行（mobile 唯一键，供 upsert 前唯一性校验）。
     *
     * @param string $mobile 手机号（空串视作不存在）
     * @return array<string, mixed>|null 命中行，否则 null
     */
    public function findStaffRelationByMobile(string $mobile): ?array;

    /**
     * 按 user_id 查关联行（user_id 唯一键，供回写前唯一性校验）。
     *
     * @param int $userId 统一 user_id（非正值视作不存在）
     * @return array<string, mixed>|null 命中行，否则 null
     */
    public function findStaffRelationByUserId(int $userId): ?array;

    /**
     * 创建一条内部员工账号关联并返回生成的主键 id。
     *
     * @param array<string, mixed> $attributes 列属性（snake_case：staff_name/department/staff_no/mobile/user_id/status/remark）
     * @return int 关联主键 id（创建失败返 0）
     */
    public function createStaffRelation(array $attributes): int;

    /**
     * 更新一条内部员工账号关联（仅覆盖 $attributes 提供的列）。非正 id / 空属性不操作。
     *
     * @param int                  $id         关联 id
     * @param array<string, mixed> $attributes 列属性（snake_case）
     */
    public function updateStaffRelation(int $id, array $attributes): void;

    // ───────────────────────── 邀请记录全量（hc_invite_record） ─────────────────────────

    /**
     * 按筛选读取【全量】邀请记录（不受单邀请人限制，跨用户）——供运营查询 / 导出（US-096/110）。
     *
     * 区别于 C 端 {@see InviteRepository::listInviteRecords}（仅本人 inviter_user_id）：本方法按归因维度多条件筛选。
     * 按 created_at、id 倒序。
     *
     * 支持的筛选键（均可选，缺省 / 空串视作不过滤）：
     *  - successFrom    (string) ：成功时间下界（success_at >= 'YYYY-MM-DD' 或全时刻）
     *  - successTo      (string) ：成功时间上界（success_at <= ...；仅日期补当日 23:59:59）
     *  - dateFrom       (string) ：发起时间下界（created_at >= ...）
     *  - dateTo         (string) ：发起时间上界（created_at <= ...）
     *  - inviterUserId  (int)    ：邀请人账号 user_id（inviter_user_id 精确匹配，>0 才过滤）
     *  - isInternalStaff(string) ：是否内部员工（'0'/'1' 精确匹配；空串不过滤）
     *  - staffName      (string) ：员工姓名（staff_name 模糊匹配）
     *  - department     (string) ：员工部门（staff_department 模糊匹配）
     *  - pageType       (string) ：页面类型（page_type 精确匹配）
     *  - lang           (string) ：语种（lang 精确匹配）
     *  - visitStatus    (string) ：被邀请状态（visit_status 精确匹配）
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>> hc_invite_record 行
     */
    public function listAllInviteRecords(array $filters): array;
}
