<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

/**
 * 展商主体仓储契约（hc_exhibitor / hc_product）
 *
 * 展商域仓储契约。使业务规则（{@see \App\Domain\Social\FavoriteService} 收藏校验、
 * {@see ExhibitorService} 列表 / 详情）与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\ExhibitorModel}（NotORM/MySQL），经 DI 单例 `exhibitorRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryExhibitorRepository）。
 *
 * 与 {@see \App\Domain\Activity\ActivityRepository} 同口径：契约层只承诺「行形态」（关联数组、列名
 * snake_case、JSON 列已解码为 PHP 数组），怎么连库由实现负责，业务/展示层永远拿数组、不碰 JSON 字符串。
 *
 * 「过滤可见性」是查询关注点，下沉到仓储：listVisible() / findVisible() 只返回
 * 【审核通过（audit_status=approved）且前台发布开启（publish_status=1）】的展商（AC#1/#4）；
 * 搜索（关键词）与分类筛选为业务过滤，下沉到 {@see ExhibitorService}（关键词需在解码后的 {zh,en} 名称上匹配）。
 *
 * 后续展商域（US-059 展商活动、US-107 运营写）在本仓储扩方法，勿另起仓储（同域读写复用同一仓储）。
 */
interface ExhibitorRepository
{
    /**
     * 展商主体是否存在（按 exhibitor_id）。
     *
     * @param int $exhibitorId 展商主体 id
     * @return bool 存在返回 true
     */
    public function exists(int $exhibitorId): bool;

    /**
     * 前台可见展商列表（audit_status=approved AND publish_status=1），按 sort_order、exhibitor_id 升序。
     *
     * 搜索与分类筛选不在此（业务过滤下沉 service），本方法只负责「可见性过滤 + 排序」。
     *
     * @return array<int, array<string, mixed>> 展商行（name/intro/venue_name/contact_name/qr_code/setup_guide_doc 已解码为数组）
     */
    public function listVisible(): array;

    /**
     * 单个【前台可见】展商行（audit_status=approved AND publish_status=1，下架/未审核通过返回 null，AC#4）。
     *
     * @param int $exhibitorId 展商 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回展商行（JSON 列已解码），未命中 / 不可见返回 null
     */
    public function findVisible(int $exhibitorId): ?array;

    /**
     * 指定展商的展品列表（hc_product，按 sort_order、product_id 升序）。
     *
     * @param int $exhibitorId 展商 id（非正值返回空数组）
     * @return array<int, array<string, mixed>> 展品行（name/description 已解码为 {zh,en} 数组）
     */
    public function listProducts(int $exhibitorId): array;

    // —— 展商现场活动（US-059，hc_exhibitor_activity）——

    /**
     * 前台可见展商活动列表（audit_status=approved AND enabled=1），按 sort_order、id 升序。
     *
     * 前台「展商活动」Tab 与展商详情嵌入活动共用：仅返回审核通过且已开启的活动（AC#1）。
     * 关键词搜索为业务过滤，下沉到 {@see ExhibitorService}。
     *
     * @param int|null $exhibitorId 限定某展商（详情嵌入用）；null 表示全部展商（频道活动列表）
     * @return array<int, array<string, mixed>> 活动行（title/summary/gallery_images/location 已解码为数组）
     */
    public function listVisibleActivities(?int $exhibitorId = null): array;

    /**
     * 某展商名下【全部状态】活动列表（管理视图，按 sort_order、id 升序）。
     *
     * 含 待审核/已开启/已关闭/审核驳回 全状态（前台状态由 audit_status + enabled 在展示层派生）。
     *
     * @param int $exhibitorId 展商 id（非正值返回空数组）
     * @return array<int, array<string, mixed>>
     */
    public function listActivitiesByExhibitor(int $exhibitorId): array;

    /**
     * 单条展商活动行（任意状态，未命中返回 null）。
     *
     * @param int $activityId 展商活动 id（非正值视作不存在）
     * @return array<string, mixed>|null 活动行（JSON 列已解码），未命中返回 null
     */
    public function findActivity(int $activityId): ?array;

    /**
     * 按绑定用户查其展商主体行（hc_exhibitor.bound_user_id，一账号至多绑定一主体；FR-24）。
     *
     * 不做前台可见性过滤（管理侧即使未发布也需操作自己的主体）。
     *
     * @param int $userId 用户 id（非正值返回 null）
     * @return array<string, mixed>|null 绑定的展商行（JSON 列已解码），未绑定返回 null
     */
    public function findByBoundUser(int $userId): ?array;

    /**
     * 指定展商 id 的名称映射（前台活动列表展示 exhibitorName 用）。
     *
     * @param array<int, int|string> $exhibitorIds 展商 id 列表（去重/非正值由实现忽略）
     * @return array<int, array<string, mixed>> exhibitor_id => 名称 {zh,en} 数组
     */
    public function exhibitorNames(array $exhibitorIds): array;

    /**
     * 新建展商活动，返回创建后的完整行（JSON 列已解码）。
     *
     * @param array<string, mixed> $attributes 列名 => 值（多语言列以 {zh,en} 数组传入，由实现负责编码）
     * @return array<string, mixed>
     */
    public function createActivity(array $attributes): array;

    /**
     * 更新展商活动指定字段，返回更新后的完整行（未命中返回 null）。
     *
     * @param int                  $activityId 活动 id
     * @param array<string, mixed> $attributes 待更新列（多语言列以 {zh,en} 数组传入）
     * @return array<string, mixed>|null
     */
    public function updateActivity(int $activityId, array $attributes): ?array;

    /**
     * 删除展商活动，返回是否删除成功。
     *
     * @param int $activityId 活动 id（非正值返回 false）
     */
    public function deleteActivity(int $activityId): bool;
}
