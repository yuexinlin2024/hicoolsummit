<?php

declare(strict_types=1);

namespace App\Domain\Venue;

/**
 * 场馆域服务（场馆整体配置只读装配 · US-068）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：把仓储读到的 地图 / 标记 / 服务 / 餐饮 / 酒店
 * 各表行装配为前端 `VenueConfig` 契约（见 app/services/venue.ts getVenueConfig）：
 *  - maps：每张地图（含底图 + 图例）并按 parent_key 归属其标记（热点 + 区域），对应 AC「馆区/楼层/
 *    地图底图/设施点位」；
 *  - dining：馆内/馆外餐饮，open 反映营业状态（关闭灰态，AC#2）；
 *  - hotels：周边酒店，含 navKeyword 外部导航目标；
 *  - services：展馆服务（医疗/失物/会务）。
 *
 * 可见性过滤与排序为仓储职责（同 CooperationService::entries 口径）；本服务只装配与序列化。
 * 鉴权由接口层放行游客（无定位权限/未登录仍可浏览场馆，AC 与 US-069 一致）。
 */
final class VenueService
{
    public function __construct(
        private readonly VenueRepository $venue,
    ) {
    }

    /**
     * 读取场馆整体配置（地图 + 餐饮 + 酒店 + 服务）。
     *
     * @return array{
     *     maps: array<int, array<string, mixed>>,
     *     dining: array<int, array<string, mixed>>,
     *     hotels: array<int, array<string, mixed>>,
     *     services: array<int, array<string, mixed>>
     * } 前端 VenueConfig 契约
     */
    public function config(): array
    {
        $markerRows = $this->venue->listEnabledMarkers();

        $maps = array();
        foreach ($this->venue->listEnabledMaps() as $row) {
            if (is_array($row)) {
                $maps[] = VenuePresenter::mapToApi($row, $markerRows);
            }
        }

        $dining = array();
        foreach ($this->venue->listDining() as $row) {
            if (is_array($row)) {
                $dining[] = VenuePresenter::diningToApi($row);
            }
        }

        $hotels = array();
        foreach ($this->venue->listEnabledHotels() as $row) {
            if (is_array($row)) {
                $hotels[] = VenuePresenter::hotelToApi($row);
            }
        }

        $services = array();
        foreach ($this->venue->listEnabledServices() as $row) {
            if (is_array($row)) {
                $services[] = VenuePresenter::serviceToApi($row);
            }
        }

        return array(
            'maps'     => $maps,
            'dining'   => $dining,
            'hotels'   => $hotels,
            'services' => $services,
        );
    }
}
