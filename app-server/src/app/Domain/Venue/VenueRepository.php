<?php

declare(strict_types=1);

namespace App\Domain\Venue;

/**
 * 场馆域仓储契约（hc_venue_facility / hc_venue_dining / hc_venue_hotel 只读 · US-068）
 *
 * 抽象场馆导航（venue-nav.html US-069 / venue-service.html US-070）所需的全部只读数据：
 * 场馆地图底图 + 图例 / 地图标记（热点 + 区域）/ 展馆服务 / 餐饮 / 周边酒店，使业务规则
 * （{@see VenueService} 的装配 / {@see VenuePresenter} 的序列化）与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\VenueModel}（NotORM/MySQL），经 DI 单例 `venueRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryVenueRepository）。
 *
 * 行数据约定（与 hc_venue_* 列对齐，沿用 {@see \App\Domain\Cooperation\CooperationRepository} 单一形态口径）：
 *  - 关联数组以【数据库列名（snake_case）】为键；
 *  - 多语言列（name/description/meta/address 等可翻译文本）与结构化 JSON 列（map/marker 的 meta）
 *    在【契约层一律 PHP 数组】，JSON 编解码只在 Model 边界完成（同 CooperationModel/ExhibitorModel）；
 *  - 可见性/排序为查询关注点，由仓储承担（同 CooperationRepository::listVisibleEntries 口径），
 *    上层 service 只负责装配/序列化。
 */
interface VenueRepository
{
    /**
     * 启用的场馆地图（category=map, enabled=1，按 sort_order 升序）。
     *
     * @return array<int, array<string, mixed>> hc_venue_facility 行（JSON 列 name/meta 已解码为数组）
     */
    public function listEnabledMaps(): array;

    /**
     * 启用的地图标记（category=marker, enabled=1，按 sort_order 升序）。
     *
     * 全量返回，按 parent_key 归属到各地图的分组由 {@see VenueService} 完成（单查询、上层装配）。
     *
     * @return array<int, array<string, mixed>> hc_venue_facility 行（JSON 列 name/meta 已解码为数组）
     */
    public function listEnabledMarkers(): array;

    /**
     * 启用的展馆服务（category=service, enabled=1，按 sort_order 升序）。
     *
     * @return array<int, array<string, mixed>> hc_venue_facility 行（JSON 列 name/description/meta 已解码为数组）
     */
    public function listEnabledServices(): array;

    /**
     * 餐饮点（全部返回，按 group_type、sort_order 升序）。
     *
     * 餐饮无启用列、仅有营业状态 is_open——关闭以「灰态标识」下发（前端 open=false 置灰，AC#2），
     * 故不在仓储层过滤，全量返回交前端按 open 渲染。
     *
     * @return array<int, array<string, mixed>> hc_venue_dining 行（JSON 列 name/meta 已解码为数组）
     */
    public function listDining(): array;

    /**
     * 启用的周边酒店（enabled=1，按 sort_order 升序）。
     *
     * @return array<int, array<string, mixed>> hc_venue_hotel 行（JSON 列 name/meta/address 已解码为数组）
     */
    public function listEnabledHotels(): array;
}
