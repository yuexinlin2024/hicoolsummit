<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;
use App\Domain\Social\FavoriteRepository;
use App\Domain\Social\FavoriteService;

/**
 * 展商列表 / 详情读取服务（US-058）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - list()  ：前台可见展商列表（仓储已过滤 审核通过+发布开启 + 排序），叠加关键词搜索（name {zh,en}）
 *              与分类筛选；返回前端 `Exhibitor[]`。
 *  - detail()：单个可见展商详情（前端 `ExhibitorDetail`）；下架/未审核通过 → 404（AC#4）；
 *              收藏态按当前用户读取；布展须知下载链接仅【绑定本展商主体 + 展商权限本人】且文档已配置才返回（AC#3）。
 *
 * 多语言【不降维】保留 {zh,en}（前端 Exhibitor/ExhibitorDetail 可翻译字段为 LangText，由 pickText 客户端取值）。
 */
final class ExhibitorService
{
    /** 「全部」分类哨兵（与前端 ExhibitorListQuery.category='all' 对齐，不参与过滤）。 */
    private const CATEGORY_ALL = 'all';

    public function __construct(
        private readonly ExhibitorRepository $exhibitors,
        private readonly FavoriteRepository $favorites,
    ) {
    }

    /**
     * 前台可见展商列表（前端 Exhibitor[]）。
     *
     * 仓储 listVisible() 负责「审核通过 + 发布开启」可见性过滤与排序；本方法叠加业务过滤：
     *  - 分类筛选：category 为合法分类时按之过滤（'all' / 空 = 不限）；
     *  - 关键词搜索：在解码后的名称 {zh,en} 上不区分大小写匹配（与前端 mock 同口径）。
     *
     * @param string|null $keyword  搜索关键词（空 = 不限）
     * @param string|null $category 分类筛选（'all' / 空 = 不限）
     * @return array<int, array<string, mixed>>
     */
    public function list(?string $keyword, ?string $category): array
    {
        $kw = $keyword !== null ? strtolower(trim($keyword)) : '';
        $cat = $category !== null ? trim($category) : '';
        $filterByCategory = $cat !== '' && $cat !== self::CATEGORY_ALL;

        $list = array();
        foreach ($this->exhibitors->listVisible() as $row) {
            if ($filterByCategory && (string) ($row['category'] ?? '') !== $cat) {
                continue;
            }
            if ($kw !== '' && !$this->matchesKeyword($row, $kw)) {
                continue;
            }
            $list[] = ExhibitorPresenter::summary($row);
        }

        return $list;
    }

    /**
     * 单个可见展商详情（前端 ExhibitorDetail）。
     *
     * @param int    $exhibitorId            展商 id
     * @param int    $viewerUserId           当前查看者用户 id（游客为 0）
     * @param bool   $viewerHasExhibitorRole 当前查看者是否具备展商（或更高）角色
     * @return array<string, mixed>
     * @throws BizException 展商不存在 / 下架 / 未审核通过 → 404（AC#4）
     */
    public function detail(int $exhibitorId, int $viewerUserId, bool $viewerHasExhibitorRole): array
    {
        $row = $this->exhibitors->findVisible($exhibitorId);
        if ($row === null) {
            throw new BizException('展商不存在或已下架', Code::NOT_FOUND);
        }

        // 布展须知门控：查看者须为本展商绑定账号本人（bound_user_id）且具备展商权限（AC#3 / FR-24 一账号一主体）。
        $boundUserId = (int) ($row['bound_user_id'] ?? 0);
        $isBoundOwner = $viewerUserId > 0 && $viewerUserId === $boundUserId;
        $canSeeSetupGuide = $isBoundOwner && $viewerHasExhibitorRole;

        // 收藏态：登录用户读真实收藏态，游客不返回该键。
        $isFollowed = $viewerUserId > 0
            ? $this->favorites->isFavorited($viewerUserId, FavoriteService::TARGET_TYPE_EXHIBITOR, $exhibitorId)
            : null;

        $products = $this->exhibitors->listProducts($exhibitorId);
        // 嵌入前台可见现场活动（审核通过 + 已开启）；无活动则前端隐藏「现场活动」Tab（US-059）。
        $activities = $this->exhibitors->listVisibleActivities($exhibitorId);

        return ExhibitorPresenter::detail($row, $products, $canSeeSetupGuide, $isFollowed, $activities);
    }

    /**
     * 前台展商活动列表（前端 ExhibitorActivity[]，US-059 AC#1）。
     *
     * 仅返回 审核通过 + 已开启 的活动（仓储过滤），按排序值升序；可按关键词在标题 {zh,en} 上过滤。
     * 不报名、不购票校验，前台不返回状态文字以外的管理字段。
     *
     * @param string|null $keyword 搜索关键词（空 = 不限）
     * @return array<int, array<string, mixed>>
     */
    public function activities(?string $keyword): array
    {
        $kw = $keyword !== null ? strtolower(trim($keyword)) : '';

        $rows = $this->exhibitors->listVisibleActivities(null);

        $exhibitorIds = array();
        foreach ($rows as $row) {
            $exhibitorIds[] = (int) ($row['exhibitor_id'] ?? 0);
        }
        $names = $this->exhibitors->exhibitorNames($exhibitorIds);

        $list = array();
        foreach ($rows as $row) {
            if ($kw !== '' && !$this->matchesActivityKeyword($row, $kw)) {
                continue;
            }
            $exhibitorName = $names[(int) ($row['exhibitor_id'] ?? 0)] ?? array('zh' => '', 'en' => '');
            $list[] = ExhibitorPresenter::activity($row, $exhibitorName);
        }

        return $list;
    }

    /**
     * 当前用户绑定的展商主体行（未绑定返回 null；FR-24 一账号一主体）。
     *
     * 供 API 在调用 access()->requireExhibitorManage() 前取绑定态，并据此限定管理操作的归属主体。
     *
     * @param int $userId 当前用户 id
     * @return array<string, mixed>|null
     */
    public function boundExhibitor(int $userId): ?array
    {
        return $this->exhibitors->findByBoundUser($userId);
    }

    /**
     * 当前用户绑定的展商主体详情（前端 ExhibitorDetail；未登录 / 未绑定主体 → null）。
     *
     * 「我的」页展商卡数据源（US-117 §3.10.1 / FR-24 一账号一主体）：按 bound_user_id 取本人绑定的展商行
     * （含未发布/待审核态——本人始终可见自己的主体，不走前台可见性过滤），返回展位信息（venueName/boothNo
     * 公开字段）与布展须知下载链接（setupGuideDoc）。绑定本人按 bound_user_id 查得即满足 isBoundOwner，
     * 布展须知再要求【具备展商权限】（$viewerHasExhibitorRole）且文档已配置才下发（AC#3）；
     * 自有主体不计收藏态（isFollowed=null → 不输出该键）。
     *
     * @param int  $userId                 当前用户 id（游客为 0）
     * @param bool $viewerHasExhibitorRole 当前查看者是否具备展商（或更高）角色
     * @return array<string, mixed>|null
     */
    public function mine(int $userId, bool $viewerHasExhibitorRole): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $row = $this->exhibitors->findByBoundUser($userId);
        if ($row === null) {
            return null;
        }

        $exhibitorId = (int) ($row['exhibitor_id'] ?? 0);
        $products = $this->exhibitors->listProducts($exhibitorId);
        $activities = $this->exhibitors->listVisibleActivities($exhibitorId);

        return ExhibitorPresenter::detail($row, $products, $viewerHasExhibitorRole, null, $activities);
    }

    /**
     * 管理：当前展商名下【全部状态】现场活动列表（前端 ExhibitorActivity[]，US-062）。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行（由 boundExhibitor 取得）
     * @return array<int, array<string, mixed>>
     */
    public function myActivities(array $exhibitorRow): array
    {
        $exhibitorId = (int) ($exhibitorRow['exhibitor_id'] ?? 0);
        $name = Lang::normalize($exhibitorRow['name'] ?? null);
        $rows = $this->exhibitors->listActivitiesByExhibitor($exhibitorId);

        return ExhibitorPresenter::activities($rows, $name);
    }

    /**
     * 管理：当前展商名下单条活动（US-063 编辑回填）；不存在或不属于本主体 → 404。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行
     * @param int                  $activityId   活动 id
     * @return array<string, mixed>
     * @throws BizException 活动不存在 / 不属于当前展商 → 404
     */
    public function myActivity(array $exhibitorRow, int $activityId): array
    {
        $row = $this->requireOwnedActivity($exhibitorRow, $activityId);

        return ExhibitorPresenter::activity($row, Lang::normalize($exhibitorRow['name'] ?? null));
    }

    /**
     * 管理：新建现场活动（提交进待审核 pending，AC#3）。归属当前展商主体，不可转移（AC#2）。
     *
     * @param array<string, mixed> $exhibitorRow    当前用户绑定的展商行
     * @param int                  $publisherUserId 发布者用户 id
     * @param array<string, mixed> $input           前端 ExhibitorActivityInput
     * @return array<string, mixed> 创建后的活动
     * @throws BizException 必填校验失败 → 400
     */
    public function createActivity(array $exhibitorRow, int $publisherUserId, array $input): array
    {
        $attributes = $this->buildActivityAttributes($exhibitorRow, $input);
        $attributes['exhibitor_id'] = (int) ($exhibitorRow['exhibitor_id'] ?? 0);
        $attributes['publisher_user_id'] = $publisherUserId > 0 ? $publisherUserId : null;
        $attributes['audit_status'] = 'pending';

        $row = $this->exhibitors->createActivity($attributes);

        return ExhibitorPresenter::activity($row, Lang::normalize($exhibitorRow['name'] ?? null));
    }

    /**
     * 管理：编辑现场活动（保存后重新进入审核 pending，AC#3）；不属于本主体 → 404。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行
     * @param int                  $activityId   活动 id
     * @param array<string, mixed> $input        前端 ExhibitorActivityInput
     * @return array<string, mixed> 更新后的活动
     * @throws BizException 不属于本主体 → 404；必填校验失败 → 400
     */
    public function updateActivity(array $exhibitorRow, int $activityId, array $input): array
    {
        $this->requireOwnedActivity($exhibitorRow, $activityId);

        $attributes = $this->buildActivityAttributes($exhibitorRow, $input);
        // 编辑后重新进入审核（AC#3：审核通过后才可在前台展示/启停）。
        $attributes['audit_status'] = 'pending';

        $row = $this->exhibitors->updateActivity($activityId, $attributes);
        if ($row === null) {
            throw new BizException('活动不存在或不属于当前展商', Code::NOT_FOUND);
        }

        return ExhibitorPresenter::activity($row, Lang::normalize($exhibitorRow['name'] ?? null));
    }

    /**
     * 管理：启停现场活动（仅【已通过审核】的活动可启停 open ↔ closed，AC#3）。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行
     * @param int                  $activityId   活动 id
     * @param bool                 $open         true=开启（open）/ false=关闭（closed）
     * @return array{status: string} 更新后的状态
     * @throws BizException 不属于本主体 → 404；未通过审核 → 422
     */
    public function toggleActivity(array $exhibitorRow, int $activityId, bool $open): array
    {
        $row = $this->requireOwnedActivity($exhibitorRow, $activityId);
        if ((string) ($row['audit_status'] ?? '') !== 'approved') {
            throw new BizException('仅已通过审核的活动可启停', Code::BIZ_ERROR);
        }

        $this->exhibitors->updateActivity($activityId, array('enabled' => $open ? 1 : 0));

        return array('status' => $open ? 'open' : 'closed');
    }

    /**
     * 管理：删除现场活动（建议仅 待审核 / 审核驳回 场景开放，AC）。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行
     * @param int                  $activityId   活动 id
     * @return array{success: bool}
     * @throws BizException 不属于本主体 → 404；已开启/已关闭活动不可删除 → 422
     */
    public function deleteActivity(array $exhibitorRow, int $activityId): array
    {
        $row = $this->requireOwnedActivity($exhibitorRow, $activityId);
        if (!in_array((string) ($row['audit_status'] ?? ''), array('pending', 'rejected'), true)) {
            throw new BizException('仅待审核或已驳回的活动可删除', Code::BIZ_ERROR);
        }

        return array('success' => $this->exhibitors->deleteActivity($activityId));
    }

    /**
     * 关键词是否命中展商名称（zh / en 任一包含，不区分大小写；与前端 mock 同口径）。
     *
     * @param array<string, mixed> $row
     * @param string               $keywordLower 已小写化的关键词（非空）
     */
    private function matchesKeyword(array $row, string $keywordLower): bool
    {
        $name = Lang::normalize($row['name'] ?? null);
        foreach (array($name['zh'], $name['en']) as $text) {
            if ($text !== '' && str_contains(strtolower($text), $keywordLower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 关键词是否命中展商活动标题（zh / en 任一包含，不区分大小写）。
     *
     * @param array<string, mixed> $row
     * @param string               $keywordLower 已小写化的关键词（非空）
     */
    private function matchesActivityKeyword(array $row, string $keywordLower): bool
    {
        $title = Lang::normalize($row['title'] ?? null);
        foreach (array($title['zh'], $title['en']) as $text) {
            if ($text !== '' && str_contains(strtolower($text), $keywordLower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 校验活动归属：必须存在且属于当前展商主体（不可跨主体操作；FR-24）。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行
     * @param int                  $activityId   活动 id
     * @return array<string, mixed> 校验通过的活动行
     * @throws BizException 不存在 / 不属于当前展商 → 404
     */
    private function requireOwnedActivity(array $exhibitorRow, int $activityId): array
    {
        $row = $this->exhibitors->findActivity($activityId);
        $exhibitorId = (int) ($exhibitorRow['exhibitor_id'] ?? 0);
        if ($row === null || (int) ($row['exhibitor_id'] ?? 0) !== $exhibitorId || $exhibitorId <= 0) {
            throw new BizException('活动不存在或不属于当前展商', Code::NOT_FOUND);
        }

        return $row;
    }

    /**
     * 从前端 ExhibitorActivityInput 构造活动列属性（必填校验 + 单语输入按 {zh,en} 同值落库）。
     *
     * 地点（location）由所绑定展位派生（取展商 venue_name 快照），原型编辑页无 location 字段。
     *
     * @param array<string, mixed> $exhibitorRow 当前用户绑定的展商行（取 venue_name 派生 location）
     * @param array<string, mixed> $input        前端入参
     * @return array<string, mixed> hc_exhibitor_activity 列属性（多语言列为 {zh,en} 数组）
     * @throws BizException 必填校验失败 → 400
     */
    private function buildActivityAttributes(array $exhibitorRow, array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new BizException('请填写活动名称', Code::BAD_REQUEST);
        }
        $startTime = trim((string) ($input['startTime'] ?? ''));
        $endTime = trim((string) ($input['endTime'] ?? ''));
        if ($startTime === '' || $endTime === '') {
            throw new BizException('请填写活动起止时间', Code::BAD_REQUEST);
        }

        $summary = trim((string) ($input['summary'] ?? ''));
        $cover = trim((string) ($input['cover'] ?? ''));

        $images = array();
        if (isset($input['images']) && is_array($input['images'])) {
            foreach ($input['images'] as $image) {
                if (!is_scalar($image)) {
                    continue;
                }
                $url = trim((string) $image);
                if ($url !== '') {
                    $images[] = $url;
                }
            }
        }
        // 原型 gallery 最多 2 张现场图。
        $images = array_slice($images, 0, 2);

        return array(
            'title'          => Lang::make($title, $title),
            'summary'        => $summary !== '' ? Lang::make($summary, $summary) : null,
            'cover_image'    => $cover,
            'gallery_images' => $images,
            'location'       => Lang::normalize($exhibitorRow['venue_name'] ?? null),
            'start_at'       => $startTime,
            'end_at'         => $endTime,
            'enabled'        => !empty($input['enabled']) ? 1 : 0,
        );
    }
}
