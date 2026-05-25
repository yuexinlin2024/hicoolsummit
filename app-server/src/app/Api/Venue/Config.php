<?php

declare(strict_types=1);

namespace App\Api\Venue;

use App\Common\BaseApi;
use App\Domain\Venue\VenueService;

use function PhalApi\DI;

/**
 * 场馆整体配置读取接口（只读 · 场馆域 · US-068）
 *
 * service=App.Venue_Config.index → \App\Api\Venue\Config::index（前端 service：GET /venue/config）
 *
 * 公开接口（loginRequired 默认 false，无定位权限/未登录仍可浏览场馆 venue-nav.html US-069 /
 * venue-service.html US-070）：返回 馆区/楼层/地图底图/设施点位/餐饮/酒店（含 zh/en、营业状态、
 * 坐标、导航目标，AC#1），设施关闭以灰态标识下发（AC#2）。
 * 业务装配（按 parent_key 归属标记 / 可见过滤 / 序列化）下沉纯类 {@see VenueService}，本接口仅负责传输层。
 * 返回前端 `VenueConfig` 契约（见 app/services/venue.ts getVenueConfig）。
 *
 * ⚠️ REST 路径（/venue/config）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Config extends BaseApi
{
    /**
     * 读取场馆整体配置（地图 + 餐饮 + 酒店 + 服务）。
     *
     * @return array<string, mixed> 前端 VenueConfig
     */
    public function index(): array
    {
        return $this->service()->config();
    }

    private function service(): VenueService
    {
        return new VenueService(DI()->venueRepository);
    }
}
