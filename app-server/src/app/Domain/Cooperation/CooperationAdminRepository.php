<?php

declare(strict_types=1);

namespace App\Domain\Cooperation;

/**
 * 合作域【后台运营】仓储契约（hc_cooperation_application 处理写 + hc_cooperation_follow_log 时间线 +
 * hc_cooperation_entry_config 配置写 · US-108 / admin US-092）
 *
 * 与 C 端读写仓储 {@see CooperationRepository}（{@see \App\Model\CooperationModel}）分工
 * （沿用 US-106 票务 TicketRepository vs TicketAdminRepository「读写同表、不同职责」拆法）：
 *  - CooperationRepository（C 端）：合作入口【可见】读 + 四类申请【提交】写（US-064/065）；
 *  - CooperationAdminRepository（后台）：申请处理池【全量 + 筛选】读、审核 / 分配 / 跟进 / 联系写、
 *    操作日志时间线读写，以及合作入口配置【全量】读 + upsert 写（供 US-092 后台管理、US-064 前台读取）。
 *  两者读 / 写同一批表、职责不同，各自独立 Model + DI 闭包，互不耦合。
 *
 * 行形态约定（与活动 / 票务 / 展商域对称）：契约层只承诺关联数组、列名 snake_case、JSON 列
 * （申请 content_payload、入口 title/subtitle/help_text）已解码为 PHP 数组；写入「行属性」时可翻译
 * 字段以【PHP 数组】传入、其余标量原样，JSON 编解码只在实现（{@see \App\Model\CooperationAdminModel}）
 * 边界完成。业务 / 服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 */
interface CooperationAdminRepository
{
    // ───────────────────────── 合作申请处理池（hc_cooperation_application） ─────────────────────────

    /**
     * 按筛选读取合作申请列表（处理池）。
     *
     * 筛选与排序为查询关注点，由仓储承担（同 ExhibitorAdminModel::listApplications 口径）；
     * 上层 {@see CooperationAdminService} 只负责序列化。按 created_at、application_id 倒序。
     *
     * 支持的筛选键（均可选，缺省 / 空串 / null 视作不过滤）：
     *  - applicationType (string) ：申请类型（become_exhibitor/roadshow/product/sponsor）
     *  - status          (string) ：审核状态（pending/following/approved/rejected/closed）
     *  - name            (string) ：联系人姓名（contact_name 模糊匹配）
     *  - mobile          (string) ：联系人手机号（contact_mobile 模糊匹配）
     *  - company         (string) ：联系人公司（contact_company 模糊匹配）
     *  - assigneeUserId  (int)    ：跟进人 user_id（assignee_user_id 精确匹配，>0 才过滤）
     *  - dateFrom        (string) ：提交时间下界（created_at >= 'YYYY-MM-DD' 或全时刻）
     *  - dateTo          (string) ：提交时间上界（created_at <= ...）
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>> hc_cooperation_application 行（content_payload 已解码）
     */
    public function listApplications(array $filters): array;

    /**
     * 单条合作申请详情行（供处理前存在性校验、序列化详情）。
     *
     * @param int $applicationId 申请 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回行（content_payload 已解码），否则 null
     */
    public function findApplication(int $applicationId): ?array;

    /**
     * 更新合作申请（仅覆盖 $attributes 提供的列）。非正 id / 空属性不操作。
     *
     * @param int                  $applicationId 申请 id
     * @param array<string, mixed> $attributes    列属性（snake_case）
     */
    public function updateApplication(int $applicationId, array $attributes): void;

    // ───────────────────────── 跟进记录 / 操作日志（hc_cooperation_follow_log） ─────────────────────────

    /**
     * 追加一条跟进记录 / 操作日志（时间线明细，append-only）。
     *
     * @param array<string, mixed> $entry 列属性（application_id/operator_user_id/action/status_from/status_to/remark）
     */
    public function appendFollowLog(array $entry): void;

    /**
     * 某申请的全部跟进记录 / 操作日志（按 log_id 升序，即时间线顺序）。
     *
     * @param int $applicationId 申请 id
     * @return array<int, array<string, mixed>> hc_cooperation_follow_log 行
     */
    public function listFollowLogs(int $applicationId): array;

    // ───────────────────────── 合作入口配置（hc_cooperation_entry_config） ─────────────────────────

    /**
     * 全部合作入口配置（含隐藏项，按 sort_order、entry_id 升序）——后台管理列表。
     *
     * 区别于 C 端 {@see CooperationRepository::listVisibleEntries}（仅 visible=1）：后台需见到隐藏入口以编辑。
     *
     * @return array<int, array<string, mixed>> 入口行（JSON 列 title/subtitle/help_text 已解码）
     */
    public function listAllEntries(): array;

    /**
     * 按入口键查配置行（供 upsert 前判断存在性）。
     *
     * @param string $entryKey 入口键（become_exhibitor/roadshow/product/sponsor；空串视作不存在）
     * @return array<string, mixed>|null 命中行（JSON 列已解码），否则 null
     */
    public function findEntryByKey(string $entryKey): ?array;

    /**
     * 写入 / 更新一条入口配置（按 entry_key upsert）。返回 entry_id。
     *
     * 已存在同 key → 更新提供的列；不存在 → 新增。可翻译列（title/subtitle/help_text）以 PHP 数组传入。
     *
     * @param string               $entryKey   入口键（非空，调用方已校验）
     * @param array<string, mixed> $attributes 列属性（snake_case；JSON 列为 PHP 数组）
     * @return int 入口配置主键 entry_id
     */
    public function saveEntry(string $entryKey, array $attributes): int;
}
