<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

/**
 * 展商域【后台运营】仓储契约（US-107 / admin US-088~091）
 *
 * 与 C 端读写仓储 {@see ExhibitorRepository}（{@see \App\Model\ExhibitorModel}）分工
 * （沿用 US-105 ConfigRepository vs ActivityRepository、US-106 TicketAdminRepository vs TicketRepository
 * 的「读写同表、不同职责」拆法）：
 *  - {@see ExhibitorRepository}（C 端）：前台可见过滤读（listVisible/findVisible）+ 展商主体自管活动写（US-062/063）；
 *  - 本契约（后台运营）：展商主体【全量】读 + 主体编辑（含审核/发布/推荐位/排序/绑定）、成为展商申请审核 + 账号绑定、
 *    展商活动审核状态流转、老展商一键同步 upsert + 同步日志。
 *  两者读 / 写同一批表（hc_exhibitor / hc_exhibitor_application / hc_exhibitor_activity）、职责不同，
 *  各自独立 Model + DI 闭包，互不耦合（勿把 admin 运营写塞进 C 端读写 Model / 勿污染 C 端契约）。
 *
 * 行形态约定（与活动 / 票务 / 配置域对称）：契约层只承诺关联数组、列名 snake_case、JSON 列
 * （name/intro/venue_name/contact_name/qr_code/benefit_list/setup_guide_doc 及活动 title/summary/gallery_images/location）
 * 已解码为 PHP 数组；写入「行属性」时多语言 / 列表字段以 PHP 数组传入，JSON 编解码只在实现
 * （{@see \App\Model\ExhibitorAdminModel}）边界完成。业务 / 服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 */
interface ExhibitorAdminRepository
{
    // ───────────────────────── 展商主体（hc_exhibitor） ─────────────────────────

    /**
     * 全部展商主体（含未审核 / 未发布，按 sort_order、exhibitor_id 升序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 展商行（JSON 列已解码）
     */
    public function listExhibitors(): array;

    /**
     * 单个展商主体行（任意状态，供更新 / 审核 / 绑定前存在性校验）。
     *
     * @param int $exhibitorId 展商 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回行（JSON 列已解码），否则 null
     */
    public function findExhibitor(int $exhibitorId): ?array;

    /**
     * 按老系统同步源 ID 查展商主体（一键同步 upsert 映射用；空串视作不存在）。
     *
     * @param string $sourceExhibitorId 老展商系统同步源 ID
     * @return array<string, mixed>|null 命中返回行（JSON 列已解码），否则 null
     */
    public function findBySourceId(string $sourceExhibitorId): ?array;

    /**
     * 按绑定用户查其展商主体（hc_exhibitor.bound_user_id，校验「一账号一主体」唯一约束；非正值返回 null）。
     *
     * @param int $userId 用户 id
     * @return array<string, mixed>|null 绑定的展商行（JSON 列已解码），未绑定返回 null
     */
    public function findByBoundUser(int $userId): ?array;

    /**
     * 新增展商主体，返回新 exhibitor_id。
     *
     * @param array<string, mixed> $attributes 列属性（snake_case；多语言 / 列表列为 PHP 数组）
     * @return int 新展商 id
     */
    public function createExhibitor(array $attributes): int;

    /**
     * 更新展商主体（仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $exhibitorId 展商 id
     * @param array<string, mixed> $attributes  列属性（snake_case；JSON 列为 PHP 数组）
     */
    public function updateExhibitor(int $exhibitorId, array $attributes): void;

    /**
     * 设置 / 解除「用户账号 ↔ 展商主体」绑定（写 hc_exhibitor.bound_user_id）。
     *
     * @param int      $exhibitorId 展商 id
     * @param int|null $userId      绑定用户 id（null = 解绑）
     */
    public function setBoundUser(int $exhibitorId, ?int $userId): void;

    // ───────────────────────── 成为展商申请（hc_exhibitor_application） ─────────────────────────

    /**
     * 全部成为展商申请（按 created_at 倒序、application_id 倒序）——后台审核列表。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listApplications(): array;

    /**
     * 单条申请行（供审核 / 绑定前存在性校验）。
     *
     * @param int $applicationId 申请 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回行，否则 null
     */
    public function findApplication(int $applicationId): ?array;

    /**
     * 更新申请（审核状态 / 驳回原因 / 绑定展商 id 等；仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $applicationId 申请 id
     * @param array<string, mixed> $attributes    列属性（snake_case）
     */
    public function updateApplication(int $applicationId, array $attributes): void;

    // ───────────────────────── 展商活动（hc_exhibitor_activity） ─────────────────────────

    /**
     * 全部展商活动（含全状态，按 created_at 倒序、id 倒序）——后台审核队列。
     *
     * @return array<int, array<string, mixed>> 活动行（JSON 列已解码）
     */
    public function listActivities(): array;

    /**
     * 单条展商活动行（任意状态，供审核前存在性校验）。
     *
     * @param int $activityId 展商活动 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回行（JSON 列已解码），否则 null
     */
    public function findActivity(int $activityId): ?array;

    /**
     * 更新展商活动审核（audit_status / enabled；仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $activityId 展商活动 id
     * @param array<string, mixed> $attributes 列属性（snake_case）
     */
    public function updateActivity(int $activityId, array $attributes): void;

    // ───────────────────────── 一键同步日志（hc_exhibitor_sync_log） ─────────────────────────

    /**
     * 记录一次同步运行日志，返回新 sync_log_id。
     *
     * @param array<string, mixed> $attributes 列属性（cursor_from/next_cursor/status/各计数/message）
     * @return int 新日志 id
     */
    public function recordSyncLog(array $attributes): int;

    /**
     * 同步日志列表（按 created_at 倒序、sync_log_id 倒序）——后台查看同步历史。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSyncLogs(): array;
}
