<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 社交域【后台运营】仓储契约（hc_intention 处理写 + hc_audience_card 联系能力配置写 · US-109 / admin US-093）
 *
 * 与 C 端读写仓储分工（沿用 US-106 票务 TicketRepository vs TicketAdminRepository「读写同表、不同职责」拆法）：
 *  - {@see IntentionRepository}（{@see \App\Model\IntentionModel}）：C 端交流意向【提交】写（US-049/054）；
 *  - {@see AudienceCardRepository}（{@see \App\Model\AudienceCardModel}）：C 端 / 用户自助名片读写（US-048/104）；
 *  - SocialAdminRepository（后台）：交流意向处理池【全量 + 筛选】读、处理写（分配 / 状态 / 转达 / 关闭），
 *    以及联系能力统一配置（名片可见性 / 联系开关 / 身份标签 / 所属主体 / 关联展商）的读 + upsert 写。
 *  两者读 / 写同一批表（hc_intention / hc_audience_card）、职责不同，各自独立 Model + DI 闭包，互不耦合。
 *
 * 行形态约定（与活动 / 票务 / 展商 / 合作域对称）：契约层只承诺关联数组、列名 snake_case、JSON 列
 * （名片 identity_tags）已解码为 PHP 数组；写入「行属性」时数组列以【PHP 数组】传入，JSON 编解码只在实现
 * （{@see \App\Model\SocialAdminModel}）边界完成。业务 / 服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 *
 * ⚠️【状态口径】交流意向处理状态机统一 pending / delivered / completed / closed
 * （待处理/已转达/已完成/已关闭），与 {@see \App\Model\BusinessConnectionStatsModel} 的「被转达」KPI 集合
 * ('delivered','completed') 对齐——勿用建表注释里的 following/done。
 */
interface SocialAdminRepository
{
    // ───────────────────────── 交流意向处理池（hc_intention） ─────────────────────────

    /**
     * 按筛选读取交流意向列表（处理池）。
     *
     * 筛选与排序为查询关注点，由仓储承担（同 CooperationAdminModel::listApplications 口径）；
     * 上层 {@see SocialAdminService} 只负责序列化。按 created_at、intention_id 倒序。
     *
     * 支持的筛选键（均可选，缺省 / 空串 / 0 视作不过滤）：
     *  - targetType     (string)：目标对象类型（user/exhibitor/activity）精确匹配
     *  - targetId       (int)   ：目标对象 id（>0 才过滤）
     *  - intentionType  (string)：交流类型（cooperation/investment/media/other）精确匹配
     *  - status         (string)：处理状态（pending/delivered/completed/closed）精确匹配
     *  - name           (string)：提交人姓名（submitter_name 模糊匹配）
     *  - company        (string)：提交人公司（submitter_company 模糊匹配）
     *  - assigneeUserId (int)   ：跟进人 user_id（assignee_user_id 精确匹配，>0 才过滤）
     *  - dateFrom       (string)：提交时间下界（created_at >= 'YYYY-MM-DD' 或全时刻）
     *  - dateTo         (string)：提交时间上界（created_at <= ...）
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>> hc_intention 行
     */
    public function listIntentions(array $filters): array;

    /**
     * 单条交流意向详情行（供处理前存在性校验、序列化详情）。
     *
     * @param int $intentionId 交流意向 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回行，否则 null
     */
    public function findIntention(int $intentionId): ?array;

    /**
     * 更新交流意向（仅覆盖 $attributes 提供的列）。非正 id / 空属性不操作。
     *
     * @param int                  $intentionId 交流意向 id
     * @param array<string, mixed> $attributes  列属性（snake_case）
     */
    public function updateIntention(int $intentionId, array $attributes): void;

    // ───────────────────────── 联系能力统一配置（hc_audience_card） ─────────────────────────

    /**
     * 按用户 id 查名片配置行（供配置编辑回填、upsert 前判断存在性）。
     *
     * @param int $userId 名片归属用户 id（hc_user.user_id；非正视作不存在）
     * @return array<string, mixed>|null 命中返回完整行（identity_tags 已解码为数组），否则 null
     */
    public function findCardByUserId(int $userId): ?array;

    /**
     * 写入 / 更新一条名片联系能力配置（按 user_id upsert，uniq_user）。返回 upsert 后的完整行。
     *
     * 已存在同 user_id → 更新提供的列；不存在 → 新增（其余控制位走表默认）。数组列（identity_tags）
     * 以 PHP 数组传入，JSON 编解码在实现边界完成。
     *
     * @param int                  $userId     名片归属用户 id（非正不操作，返回空数组）
     * @param array<string, mixed> $attributes 列属性（snake_case；identity_tags 为 PHP 数组）
     * @return array<string, mixed> upsert 后的完整名片行（identity_tags 已解码）
     */
    public function saveCardConfig(int $userId, array $attributes): array;
}
