<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Domain\Admin\AdminMenu;
use App\Domain\Venue\VenueAdminService;

use function PhalApi\DI;

/**
 * 后台场馆配置管理接口（馆区/楼层/底图/点位/图例/排序 + 餐饮/酒店写 · US-111 / admin US-098）
 *
 * service=App.Admin_Venue.config       → ::config       （GET  /admin/venue/config）
 * service=App.Admin_Venue.saveMap      → ::saveMap      （POST /admin/venue/map/save）
 * service=App.Admin_Venue.saveMarker   → ::saveMarker   （POST /admin/venue/marker/save）
 * service=App.Admin_Venue.saveService  → ::saveService  （POST /admin/venue/service/save）
 * service=App.Admin_Venue.saveDining   → ::saveDining   （POST /admin/venue/dining/save）
 * service=App.Admin_Venue.saveHotel    → ::saveHotel    （POST /admin/venue/hotel/save）
 * service=App.Admin_Venue.remove       → ::remove       （POST /admin/venue/delete）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）；后台 RBAC 经 {@see BaseAdminApi::adminGuard()}
 * 按【场馆菜单（{@see AdminMenu::VENUE}）的 view/save 按钮】校验：读 → view，写 / 删 → save（场馆菜单仅
 * 定义 view/save，删除复用 save 闸，不臆造 delete 操作码）；越权抛 401/403。业务规则（必填 / 类别 /
 * 结构化 meta 装配）下沉纯类 {@see VenueAdminService}，本接口仅负责传输层 + 鉴权。
 *
 * 「写入实时生效」：写同一批 hc_venue_* 表，US-068（GET /venue/config）读路径无缓存 / 版本层 → 即时反映（AC#2）。
 * 底图 / 图标 URL 经 US-100（/common/upload）上传后以字符串入参传入（AC#3），本接口不处理文件上传。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Venue extends BaseAdminApi
{
    public function getRules(): array
    {
        return array(
            'config'  => array(),
            'saveMap' => array(
                'id'          => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'mapKey'      => array('name' => 'mapKey', 'type' => 'string', 'default' => ''),
                'titleZh'     => array('name' => 'titleZh', 'type' => 'string', 'default' => ''),
                'titleEn'     => array('name' => 'titleEn', 'type' => 'string', 'default' => ''),
                'badgeTextZh' => array('name' => 'badgeTextZh', 'type' => 'string', 'default' => ''),
                'badgeTextEn' => array('name' => 'badgeTextEn', 'type' => 'string', 'default' => ''),
                'badgeColor'  => array('name' => 'badgeColor', 'type' => 'string', 'default' => ''),
                'image'       => array('name' => 'image', 'type' => 'string', 'default' => ''),
                'legends'     => array('name' => 'legends', 'type' => 'string', 'default' => ''),
                'sortOrder'   => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
                'enabled'     => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
            ),
            'saveMarker' => array(
                'id'        => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'markerKey' => array('name' => 'markerKey', 'type' => 'string', 'default' => ''),
                'parentKey' => array('name' => 'parentKey', 'type' => 'string', 'default' => ''),
                'kind'      => array('name' => 'kind', 'type' => 'string', 'default' => 'hotspot'),
                'labelZh'   => array('name' => 'labelZh', 'type' => 'string', 'default' => ''),
                'labelEn'   => array('name' => 'labelEn', 'type' => 'string', 'default' => ''),
                'icon'      => array('name' => 'icon', 'type' => 'string', 'default' => ''),
                'color'     => array('name' => 'color', 'type' => 'string', 'default' => ''),
                'top'       => array('name' => 'top', 'type' => 'float', 'default' => 0),
                'left'      => array('name' => 'left', 'type' => 'float', 'default' => 0),
                'width'     => array('name' => 'width', 'type' => 'float', 'default' => 0),
                'height'    => array('name' => 'height', 'type' => 'float', 'default' => 0),
                'sortOrder' => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
                'enabled'   => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
            ),
            'saveService' => array(
                'id'         => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'serviceKey' => array('name' => 'serviceKey', 'type' => 'string', 'default' => ''),
                'nameZh'     => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
                'nameEn'     => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
                'descZh'     => array('name' => 'descZh', 'type' => 'string', 'default' => ''),
                'descEn'     => array('name' => 'descEn', 'type' => 'string', 'default' => ''),
                'icon'       => array('name' => 'icon', 'type' => 'string', 'default' => ''),
                'iconColor'  => array('name' => 'iconColor', 'type' => 'string', 'default' => ''),
                'sortOrder'  => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
                'enabled'    => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
            ),
            'saveDining' => array(
                'id'        => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'group'     => array('name' => 'group', 'type' => 'string', 'default' => 'inside'),
                'nameZh'    => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
                'nameEn'    => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
                'metaZh'    => array('name' => 'metaZh', 'type' => 'string', 'default' => ''),
                'metaEn'    => array('name' => 'metaEn', 'type' => 'string', 'default' => ''),
                'icon'      => array('name' => 'icon', 'type' => 'string', 'default' => ''),
                'iconColor' => array('name' => 'iconColor', 'type' => 'string', 'default' => ''),
                'isOpen'    => array('name' => 'isOpen', 'type' => 'boolean', 'default' => true),
                'sortOrder' => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
            ),
            'saveHotel' => array(
                'id'         => array('name' => 'id', 'type' => 'string', 'default' => ''),
                'nameZh'     => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
                'nameEn'     => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
                'metaZh'     => array('name' => 'metaZh', 'type' => 'string', 'default' => ''),
                'metaEn'     => array('name' => 'metaEn', 'type' => 'string', 'default' => ''),
                'addressZh'  => array('name' => 'addressZh', 'type' => 'string', 'default' => ''),
                'addressEn'  => array('name' => 'addressEn', 'type' => 'string', 'default' => ''),
                'navKeyword' => array('name' => 'navKeyword', 'type' => 'string', 'default' => ''),
                'sortOrder'  => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
                'enabled'    => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
            ),
            'remove' => array(
                'kind' => array('name' => 'kind', 'type' => 'string', 'default' => ''),
                'id'   => array('name' => 'id', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    // ───────────────────────── 全量读 ─────────────────────────

    /**
     * 后台场馆配置全量读（含停用 / 关闭项，供编辑）。
     *
     * @return array<string, mixed>
     */
    public function config(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::VIEW);

        return $this->service()->adminConfig();
    }

    // ───────────────────────── 设施写 ─────────────────────────

    /**
     * 保存场馆地图（按 facility_id upsert）。
     *
     * @return array{id: string, key: string}
     */
    public function saveMap(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::SAVE);

        return $this->service()->saveMap(array(
            'id'          => $this->id,
            'mapKey'      => $this->mapKey,
            'titleZh'     => $this->titleZh,
            'titleEn'     => $this->titleEn,
            'badgeTextZh' => $this->badgeTextZh,
            'badgeTextEn' => $this->badgeTextEn,
            'badgeColor'  => $this->badgeColor,
            'image'       => $this->image,
            'legends'     => $this->decodeArray($this->legends),
            'sortOrder'   => $this->sortOrder,
            'enabled'     => $this->enabled,
        ));
    }

    /**
     * 保存地图标记（按 facility_id upsert）。
     *
     * @return array{id: string, key: string}
     */
    public function saveMarker(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::SAVE);

        return $this->service()->saveMarker(array(
            'id'        => $this->id,
            'markerKey' => $this->markerKey,
            'parentKey' => $this->parentKey,
            'kind'      => $this->kind,
            'labelZh'   => $this->labelZh,
            'labelEn'   => $this->labelEn,
            'icon'      => $this->icon,
            'color'     => $this->color,
            'top'       => $this->top,
            'left'      => $this->left,
            'width'     => $this->width,
            'height'    => $this->height,
            'sortOrder' => $this->sortOrder,
            'enabled'   => $this->enabled,
        ));
    }

    /**
     * 保存展馆服务（按 facility_id upsert）。
     *
     * @return array{id: string, key: string}
     */
    public function saveService(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::SAVE);

        return $this->service()->saveService(array(
            'id'         => $this->id,
            'serviceKey' => $this->serviceKey,
            'nameZh'     => $this->nameZh,
            'nameEn'     => $this->nameEn,
            'descZh'     => $this->descZh,
            'descEn'     => $this->descEn,
            'icon'       => $this->icon,
            'iconColor'  => $this->iconColor,
            'sortOrder'  => $this->sortOrder,
            'enabled'    => $this->enabled,
        ));
    }

    // ───────────────────────── 餐饮 / 酒店写 ─────────────────────────

    /**
     * 保存餐饮点（按 dining_id 新增 / 更新）。
     *
     * @return array{id: string}
     */
    public function saveDining(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::SAVE);

        return $this->service()->saveDining(array(
            'id'        => $this->id,
            'group'     => $this->group,
            'nameZh'    => $this->nameZh,
            'nameEn'    => $this->nameEn,
            'metaZh'    => $this->metaZh,
            'metaEn'    => $this->metaEn,
            'icon'      => $this->icon,
            'iconColor' => $this->iconColor,
            'isOpen'    => $this->isOpen,
            'sortOrder' => $this->sortOrder,
        ));
    }

    /**
     * 保存周边酒店（按 hotel_id 新增 / 更新）。
     *
     * @return array{id: string}
     */
    public function saveHotel(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::SAVE);

        return $this->service()->saveHotel(array(
            'id'         => $this->id,
            'nameZh'     => $this->nameZh,
            'nameEn'     => $this->nameEn,
            'metaZh'     => $this->metaZh,
            'metaEn'     => $this->metaEn,
            'addressZh'  => $this->addressZh,
            'addressEn'  => $this->addressEn,
            'navKeyword' => $this->navKeyword,
            'sortOrder'  => $this->sortOrder,
            'enabled'    => $this->enabled,
        ));
    }

    // ───────────────────────── 删除 ─────────────────────────

    /**
     * 删除一项场馆配置（kind ∈ map/marker/service/dining/hotel）。
     *
     * @return array{kind: string, id: string}
     */
    public function remove(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::VENUE, AdminMenu::SAVE);

        return $this->service()->delete(trim((string) $this->kind), trim((string) $this->id));
    }

    private function service(): VenueAdminService
    {
        return new VenueAdminService(DI()->venueAdminRepository);
    }

    /**
     * 把 JSON 串入参解码为数组（复杂入参边界归一，同 Notify / Cooperation Apply 口径）；非数组回退 []。
     *
     * @return array<int|string, mixed>
     */
    private function decodeArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return array();
    }
}
