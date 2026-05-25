<?php

declare(strict_types=1);

namespace App\Domain\Activity;

/**
 * 活动域仓储契约（hc_stage / hc_activity / hc_activity_signup）
 *
 * 与 {@see \App\Domain\User\UserRepository}、{@see \App\Domain\Cms\HomeConfigRepository} 同口径：
 * 契约层只承诺「行形态」（关联数组、列名 snake_case、JSON 列已解码为 PHP 数组），怎么连库由实现
 * （{@see \App\Model\ActivityModel}）负责，业务/展示层永远拿到数组、不碰 JSON 字符串，便于以内存替身单测。
 *
 * 「过滤可见性」是查询关注点，下沉到仓储：
 *  - listEnabledStages() 只返回启用分舞台（enabled=1，按 sort_order 升序）；
 *  - listActivities() 只返回已开启活动（signup_enabled=1，关闭后观众不可见，§3.3 / 原型 schedule.html），
 *    按 activity_date、start_time 升序，供日程按日聚合。
 *
 * 三层状态【独立派生】：register_count 由 signupCounts() 聚合（不存冗余列），user_signup_status 由
 * signedActivityIds() + 活动 live_status 在 {@see ScheduleService} 应用层派生（不存列，见 002_create_activity.sql）。
 */
interface ActivityRepository
{
    /**
     * 已启用分舞台（enabled=1，按 sort_order 升序、再按 stage_id）。
     *
     * @return array<int, array<string, mixed>> 分舞台行（name 已解码为 {zh,en} 数组）
     */
    public function listEnabledStages(): array;

    /**
     * 已开启活动列表（signup_enabled=1），可选按日期 / 分舞台过滤，按 activity_date、start_time 升序。
     *
     * @param string|null $date    日期过滤 YYYY-MM-DD（null=不限）
     * @param int|null    $stageId 分舞台过滤（null=不限；非正值视作不限）
     * @return array<int, array<string, mixed>> 活动行（title/intro/location 已解码为 {zh,en} 数组）
     */
    public function listActivities(?string $date, ?int $stageId): array;

    /**
     * 指定活动的有效报名数（status=1）映射：activity_id => 报名数。
     *
     * @param int[] $activityIds 活动 id 列表（空数组返回空映射）
     * @return array<int, int> activity_id => 有效报名数（无报名的活动可不出现，调用方默认 0）
     */
    public function signupCounts(array $activityIds): array;

    /**
     * 当前用户在指定活动中已有有效报名（status=1）的活动 id 集合。
     *
     * @param int   $userId      当前用户 id（<=0 为游客，返回空数组）
     * @param int[] $activityIds 活动 id 列表（空数组返回空数组）
     * @return int[] 用户已报名的 activity_id 列表
     */
    public function signedActivityIds(int $userId, array $activityIds): array;

    // ───────────────────────── 活动详情（US-031） ─────────────────────────

    /**
     * 单个【可见】活动行（signup_enabled=1，关闭后观众不可见、不可达，与日程列表同口径）。
     *
     * @param int $activityId 活动 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回活动行（title/intro/location 已解码为 {zh,en} 数组），未命中 / 不可见返回 null
     */
    public function findVisibleActivity(int $activityId): ?array;

    /**
     * 累计活动浏览量（PV）：原子自增 view_count（UPDATE ... SET view_count = view_count + 1）。
     *
     * 进入详情即累计（FR-12：前台不展示，仅管理 / 运营统计读取）。非正 id 不操作。
     *
     * @param int $activityId 活动 id
     */
    public function incrementViewCount(int $activityId): void;

    /**
     * 已启用议程分类（enabled=1，按 sort_order、category_id 升序）。
     *
     * @return array<int, array<string, mixed>> 议程分类行（name 已解码为 {zh,en} 数组）
     */
    public function listAgendaCategories(): array;

    /**
     * 指定活动的嘉宾列表（按 sort_weight、speaker_id 升序）。
     *
     * @param int $activityId 活动 id（非正值返回空数组）
     * @return array<int, array<string, mixed>> 嘉宾行（name/company/title/bio 已解码为 {zh,en} 数组）
     */
    public function listSpeakers(int $activityId): array;

    /**
     * 指定活动的议程列表（按 start_time、agenda_id 升序，时间轴口径）。
     *
     * @param int $activityId 活动 id（非正值返回空数组）
     * @return array<int, array<string, mixed>> 议程行（title/description 已解码为 {zh,en}，speaker_ids 已解码为数组）
     */
    public function listAgendas(int $activityId): array;

    /**
     * 指定活动的报名观众列表（有效报名 status=1，JOIN 用户账号资料），按报名时间升序。
     *
     * 行形态为【报名表单字段 + 账号资料字段】合并：报名表单与账号同名字段（name/company/title/email）
     * 以 `signup_` 前缀消歧（报名表单优先、缺省回退账号资料由展示层 {@see ActivityPresenter::audience} 决定）：
     *   signup_name / signup_company / signup_title / signup_email（VARCHAR 单语，可空）；
     *   real_name / avatar_url / organization / position / bio / email（账号列）；
     *   effective_role_code（派生 isGuest）；identity_tags（已解码数组，派生身份徽标）。
     * 「仅返回已填写姓名的报名用户」由展示层按解析后的姓名过滤（report 层不丢弃，便于派生与测试）。
     *
     * @param int $activityId 活动 id（非正值返回空数组）
     * @return array<int, array<string, mixed>> 报名观众合并行
     */
    public function listSignupAudiences(int $activityId): array;

    // ───────────────────────── 报名提交（US-032） ─────────────────────────

    /**
     * 报名（幂等 upsert）：对 (activity_id, user_id) 唯一约束写入一条有效报名（status=1）。
     *
     * 「加入我的日程」即派生自此报名记录（不存独立表）。幂等语义：
     *  - 已有报名 → 重新激活（status=1）并以本次报名表单字段【按提供项】覆盖（缺省不动）；
     *  - 无报名 → 新增（status=1）。
     * 报名表单字段以列名为键（name/phone/identity_tag/company/title/email，单语，缺省回退账号资料由展示层决定）。
     * 非正 id 不操作。购票校验等业务规则在 {@see SignupService} 层完成，本方法只负责落库。
     *
     * @param int                  $activityId 活动 id
     * @param int                  $userId     报名用户 id
     * @param array<string, string> $form       报名表单字段（列名键；调用方已清洗，仅含非空值）
     */
    public function upsertSignup(int $activityId, int $userId, array $form): void;

    // ───────────────────────── 名片参与议程（US-048 名片读取复用） ─────────────────────────

    /**
     * 某用户「参与议程」列表：该用户作为嘉宾（hc_speaker.user_id）关联的议程，供名片读取展示参与议程。
     *
     * 跨表装配 hc_speaker → hc_agenda（speaker_ids 命中）→ hc_activity（日期）→ hc_stage（分舞台名称），
     * 按活动日期、议程开始时间升序。行形态为【名片参与议程展示行】（与展示层 {@see \App\Domain\Social\AudienceCardPresenter} 对齐）：
     *   activity_id（int）/ agenda_title（{zh,en} 数组）/ start_time（HH:mm，可空）/
     *   activity_date（YYYY-MM-DD，可空，供 meta 日期）/ stage_name（{zh,en} 数组，可空，供 meta 分舞台）。
     *
     * @param int $userId 名片归属用户 id（非正值返回空数组）
     * @return array<int, array<string, mixed>> 参与议程展示行（无关联返回空数组）
     */
    public function listAgendaRefsForUser(int $userId): array;

    // ───────────────────────── 活动管理首页（US-073） ─────────────────────────

    /**
     * 当前用户【负责】的活动行（hc_activity_owner 命中 (activity_id, user_id)）。
     *
     * 与 {@see findVisibleActivity} 不同：管理视图不过滤 signup_enabled（负责人可见 / 可管理【已关闭】活动，
     * signup_enabled 作为「活动是否开启」开关字段透传给管理端）。非负责人 / 活动不存在返回 null
     * （门控态：前端据 null 渲染「仅活动负责人可访问」，不可越权访问他人活动）。
     *
     * @param int $activityId 活动 id（非正值视作不存在）
     * @param int $userId     当前用户 id（非正值视作未登录 → null）
     * @return array<string, mixed>|null 命中返回活动行（title/intro/location 已解码为 {zh,en} 数组），否则 null
     */
    public function findOwnedActivity(int $activityId, int $userId): ?array;

    /**
     * 当前用户负责的【首个】活动 id（按 activity_date、start_time、activity_id 升序的第一个）。
     *
     * 供管理首页未指定 id 时取默认活动（「列表默认只返回本人负责的活动」）。用户不负责任何活动返回 null（门控态）。
     *
     * @param int $userId 当前用户 id（非正值返回 null）
     * @return int|null 首个负责活动 id，无则 null
     */
    public function firstOwnedActivityId(int $userId): ?int;

    /**
     * 指定活动的嘉宾数（hc_speaker 计数，管理概览「嘉宾数」）。
     *
     * @param int $activityId 活动 id（非正值返回 0）
     * @return int 嘉宾数
     */
    public function speakerCount(int $activityId): int;

    /**
     * 指定活动的议程数（hc_agenda 计数，管理概览「议程数」）。
     *
     * @param int $activityId 活动 id（非正值返回 0）
     * @return int 议程数
     */
    public function agendaCount(int $activityId): int;

    // ───────────────────────── 活动 / 嘉宾 / 议程管理写（US-074） ─────────────────────────
    //
    // 写入「行属性」约定（与读取的「行形态」对称）：调用方（管理服务层）传入 snake_case 列名的关联数组，
    // 可翻译字段以【PHP {zh,en} 数组】传入、数组列（speaker_ids）以【PHP int 数组】传入、其余标量原样；
    // JSON 编码只在实现（{@see \App\Model\ActivityModel}）边界完成，业务/服务层永远只摆弄 PHP 数组。
    // 归属 / 负责人鉴权是【服务层】关注点（见 {@see ActivityManageGuard}），仓储只负责落库，不做权限判断。

    /**
     * 活动负责人候选用户列表（编辑活动页「负责人」多选源 US-077）。
     *
     * @return array<int, array<string, mixed>> 候选用户行（含 user_id / real_name / organization / position）
     */
    public function listOwnerCandidates(): array;

    /**
     * 指定活动的负责人 user_id 列表（hc_activity_owner，供编辑回填 ownerIds）。
     *
     * @param int $activityId 活动 id（非正值返回空数组）
     * @return int[] 负责人 user_id 列表
     */
    public function listActivityOwnerIds(int $activityId): array;

    /**
     * 新增活动，返回新 activity_id（signup_enabled 默认开启，由后续 toggle 控制）。
     *
     * @param array<string, mixed> $attributes 活动列属性（snake_case，多语言为 {zh,en} 数组）
     * @return int 新活动 id
     */
    public function createActivity(array $attributes): int;

    /**
     * 更新活动可编辑字段（仅覆盖 $attributes 提供的列；signup_enabled 由 {@see setSignupEnabled} 单独控制，
     * 不在此重置）。非正 id 不操作。
     *
     * @param int                  $activityId 活动 id
     * @param array<string, mixed> $attributes 活动列属性（snake_case，多语言为 {zh,en} 数组）
     */
    public function updateActivity(int $activityId, array $attributes): void;

    /**
     * 重置活动负责人关联（hc_activity_owner）：删除旧关联、写入新 $userIds（去重、过滤非正值）。非正活动 id 不操作。
     *
     * @param int   $activityId 活动 id
     * @param int[] $userIds    负责人 user_id 列表
     */
    public function setActivityOwners(int $activityId, array $userIds): void;

    /**
     * 设置活动是否开启（报名开关 signup_enabled，US-076 toggle）。非正 id 不操作。
     *
     * @param int  $activityId 活动 id
     * @param bool $enabled    true=开启，false=关闭
     */
    public function setSignupEnabled(int $activityId, bool $enabled): void;

    /**
     * 单个嘉宾行（含 activity_id 供服务层判定归属）。
     *
     * @param int $speakerId 嘉宾 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回嘉宾行（name/company/title/topic/bio 已解码为数组），否则 null
     */
    public function findSpeaker(int $speakerId): ?array;

    /**
     * 新增嘉宾（归属 $activityId 不可转移），返回新 speaker_id。
     *
     * @param int                  $activityId 所属活动 id
     * @param array<string, mixed> $attributes 嘉宾列属性（snake_case，多语言为 {zh,en} 数组）
     * @return int 新嘉宾 id
     */
    public function createSpeaker(int $activityId, array $attributes): int;

    /**
     * 更新嘉宾（仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $speakerId  嘉宾 id
     * @param array<string, mixed> $attributes 嘉宾列属性（snake_case，多语言为 {zh,en} 数组）
     */
    public function updateSpeaker(int $speakerId, array $attributes): void;

    /**
     * 删除嘉宾。非正 id 不操作。
     *
     * @param int $speakerId 嘉宾 id
     */
    public function deleteSpeaker(int $speakerId): void;

    /**
     * 按 $orderedSpeakerIds 顺序重写该活动嘉宾 sort_weight（下标即权重，从 0 递增）。
     * 仅更新【属于该活动】的嘉宾（防越权改他活动嘉宾）；非正活动 id / 空序列不操作。
     *
     * @param int   $activityId        活动 id
     * @param int[] $orderedSpeakerIds 拖动后的完整嘉宾 id 序列
     */
    public function reorderSpeakers(int $activityId, array $orderedSpeakerIds): void;

    /**
     * 单个议程行（含 activity_id 供服务层判定归属）。
     *
     * @param int $agendaId 议程 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回议程行（title/description 已解码、speaker_ids 已解码为数组），否则 null
     */
    public function findAgenda(int $agendaId): ?array;

    /**
     * 新增议程（归属 $activityId），返回新 agenda_id。
     *
     * @param int                  $activityId 所属活动 id
     * @param array<string, mixed> $attributes 议程列属性（snake_case，多语言为 {zh,en} 数组、speaker_ids 为 int 数组）
     * @return int 新议程 id
     */
    public function createAgenda(int $activityId, array $attributes): int;

    /**
     * 更新议程（仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $agendaId   议程 id
     * @param array<string, mixed> $attributes 议程列属性（snake_case，多语言为 {zh,en} 数组、speaker_ids 为 int 数组）
     */
    public function updateAgenda(int $agendaId, array $attributes): void;

    /**
     * 删除议程。非正 id 不操作。
     *
     * @param int $agendaId 议程 id
     */
    public function deleteAgenda(int $agendaId): void;
}
