<?php

declare(strict_types=1);

namespace App\Api\Exhibitor;

use App\Common\Auth\Role;
use App\Common\BaseApi;
use App\Domain\Exhibitor\ExhibitorService;

use function PhalApi\DI;

/**
 * 展商接口（读取 · 展商域 · US-058）
 *
 * service=App.Exhibitor_Exhibitor.list       → \App\Api\Exhibitor\Exhibitor::list       （前端 service：GET /exhibitor/list）
 * service=App.Exhibitor_Exhibitor.detail     → \App\Api\Exhibitor\Exhibitor::detail     （前端 service：GET /exhibitor/detail）
 * service=App.Exhibitor_Exhibitor.activities → \App\Api\Exhibitor\Exhibitor::activities （前端 service：GET /exhibitor/activities）
 * service=App.Exhibitor_Exhibitor.mine       → \App\Api\Exhibitor\Exhibitor::mine       （前端 service：GET /exhibitor/mine）
 *
 * 公开接口（游客可浏览展商）：业务规则下沉纯类 {@see ExhibitorService}，本接口仅负责传输层
 * （取参 / 注入当前查看者 id 与展商权限以决定布展须知门控、收藏态）。返回前端 `Exhibitor[]` /
 * `ExhibitorDetail` 契约（camelCase，可翻译字段保留 {zh,en}，前端 pickText 取值）。
 *
 * 布展须知下载链接（setupGuideDoc）仅对【绑定本展商主体 + 展商权限本人】且文档已配置返回（US-117 §5.3.3/§6.3）；
 * venueName/boothNo 为公司头部公开字段（US-061 原型）全员可见，非门控字段。
 *
 * ⚠️ REST 路径（/exhibitor/list、/exhibitor/detail）→ service 的映射由部署层（Nginx 重写）承载，
 *    与既有 auth/user/cms/activity 接口同口径，不在本 story 收口范围。
 */
class Exhibitor extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'list' => array(
                'keyword'  => array('name' => 'keyword', 'type' => 'string', 'default' => ''),
                'category' => array('name' => 'category', 'type' => 'string', 'default' => ''),
            ),
            'detail' => array(
                'id' => array('name' => 'id', 'type' => 'string', 'require' => true),
            ),
            'activities' => array(
                'keyword' => array('name' => 'keyword', 'type' => 'string', 'default' => ''),
            ),
            'mine' => array(),
        );
    }

    /**
     * 前台可见展商列表（前端 Exhibitor[]）。
     *
     * 仅返回 审核通过 + 前台发布开启 的展商（仓储过滤），支持关键词搜索与分类筛选，按展示排序值升序。
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        $keyword  = trim((string) $this->keyword);
        $category = trim((string) $this->category);

        return $this->service()->list(
            $keyword !== '' ? $keyword : null,
            $category !== '' ? $category : null,
        );
    }

    /**
     * 展商详情（前端 ExhibitorDetail）。
     *
     * 下架/审核失效的展商不可访问（404）；当前用户的收藏态、布展须知门控由 service 按查看者派生。
     *
     * @return array<string, mixed>
     */
    public function detail(): array
    {
        $id = (int) trim((string) $this->id);

        return $this->service()->detail(
            $id,
            $this->currentUserId(),
            $this->access()->hasRole(Role::EXHIBITOR),
        );
    }

    /**
     * 前台展商活动列表（前端 ExhibitorActivity[]，US-059 AC#1）。
     *
     * 仅返回 审核通过 + 已开启 的活动，按排序值升序；可按关键词在活动标题上过滤。
     * 不报名、不购票校验，前台不返回管理状态文字。
     *
     * @return array<int, array<string, mixed>>
     */
    public function activities(): array
    {
        $keyword = trim((string) $this->keyword);

        return $this->service()->activities($keyword !== '' ? $keyword : null);
    }

    /**
     * 当前用户绑定的展商主体（前端 ExhibitorDetail | null，US-117）。
     *
     * 「我的」页展商卡数据源（§3.10.1）：未登录 / 未绑定展商主体 → null（PhalApi data=null，前端不渲染展商卡）。
     * 展位信息（venueName/boothNo）随主体返回；布展须知下载链接 setupGuideDoc 仅对【绑定本主体 +
     * 具备展商权限本人】且文档已配置返回（AC#3 / FR-24 一账号一主体）。门控由 {@see ExhibitorService::mine()}
     * 按当前查看者 id 与展商权限派生。
     *
     * @return array<string, mixed>|null
     */
    public function mine(): ?array
    {
        return $this->service()->mine(
            $this->currentUserId(),
            $this->access()->hasRole(Role::EXHIBITOR),
        );
    }

    private function service(): ExhibitorService
    {
        return new ExhibitorService(DI()->exhibitorRepository, DI()->favoriteRepository);
    }
}
