<?php

declare(strict_types=1);

namespace App\Domain\Venue;

/**
 * 场馆域【后台运营】仓储契约（hc_venue_facility / hc_venue_dining / hc_venue_hotel 全量读 + 写 · US-111 / admin US-098）
 *
 * 与 C 端只读仓储 {@see VenueRepository}（{@see \App\Model\VenueModel}）分工（沿用 US-106 票务
 * TicketRepository vs TicketAdminRepository「读写同表、不同职责」拆法）：
 *  - VenueRepository（C 端）：仅【启用】项读（map/marker/service/hotel enabled=1；dining 全量交前端灰态），US-068；
 *  - VenueAdminRepository（后台）：【全量】读（含停用 / 关闭项，供后台编辑）+ 新增 / 更新 / 删除写，US-111。
 *  两者读 / 写同一批表、职责不同，各自独立 Model + DI 闭包，互不耦合。
 *
 * 「写入实时生效」：US-068 读路径直接查库、无缓存 / 版本层，故本域任意写入【即时】被前台读取反映，
 *  无需额外的版本号 / 缓存失效（venue 表无 version 列，区别于 hc_home_config）。
 *
 * 行形态约定（与活动 / 票务 / 合作域对称）：契约层只承诺关联数组、列名 snake_case、JSON 列
 * （facility 的 name/description/meta，dining/hotel 的 name/meta/address）已解码为 PHP 数组；
 * 写入「行属性」时可翻译 / 结构化字段以【PHP 数组】传入、其余标量原样，JSON 编解码只在实现
 * （{@see \App\Model\VenueAdminModel}）边界完成。业务 / 服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 */
interface VenueAdminRepository
{
    // ───────────────────────── 场馆设施（hc_venue_facility：map/marker/service 多态单表） ─────────────────────────

    /**
     * 某类别的全部设施行（含停用项，按 sort_order、facility_id 升序）——后台管理列表。
     *
     * 区别于 C 端 {@see VenueRepository::listEnabledMaps} 等（仅 enabled=1）：后台需见到停用项以编辑。
     *
     * @param string $category 类别：map / marker / service
     * @return array<int, array<string, mixed>> 设施行（JSON 列 name/description/meta 已解码）
     */
    public function listFacilities(string $category): array;

    /**
     * 按主键查设施行（供更新 / 删除前的存在性 + 类别校验）。
     *
     * @param int $facilityId 设施主键（非正值视作不存在）
     * @return array<string, mixed>|null 命中行（JSON 列已解码），否则 null
     */
    public function findFacility(int $facilityId): ?array;

    /**
     * 新增 / 更新一条设施行。返回 facility_id。
     *
     * $facilityId 为 null / <=0 → 新增（$attributes 含 category）；>0 → 更新提供的列（调用方已校验存在性 + 类别）。
     * 可翻译 / 结构化列（name/description/meta）以 PHP 数组传入。
     *
     * @param int|null             $facilityId 设施主键（null / <=0 新增）
     * @param array<string, mixed> $attributes 列属性（snake_case；JSON 列为 PHP 数组）
     * @return int 设施主键 facility_id（新增失败返回 0）
     */
    public function saveFacility(?int $facilityId, array $attributes): int;

    /**
     * 删除一条设施行。非正 id 不操作。
     *
     * @param int $facilityId 设施主键
     */
    public function deleteFacility(int $facilityId): void;

    // ───────────────────────── 餐饮（hc_venue_dining） ─────────────────────────

    /**
     * 全部餐饮行（含关闭项，按 group_type、sort_order、dining_id 升序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 餐饮行（JSON 列 name/meta 已解码）
     */
    public function listDining(): array;

    /**
     * 按主键查餐饮行。
     *
     * @param int $diningId 餐饮主键（非正值视作不存在）
     * @return array<string, mixed>|null 命中行（JSON 列已解码），否则 null
     */
    public function findDining(int $diningId): ?array;

    /**
     * 新增 / 更新一条餐饮行。返回 dining_id。
     *
     * @param int|null             $diningId   餐饮主键（null / <=0 新增）
     * @param array<string, mixed> $attributes 列属性（snake_case；JSON 列为 PHP 数组）
     * @return int 餐饮主键 dining_id（新增失败返回 0）
     */
    public function saveDining(?int $diningId, array $attributes): int;

    /**
     * 删除一条餐饮行。非正 id 不操作。
     *
     * @param int $diningId 餐饮主键
     */
    public function deleteDining(int $diningId): void;

    // ───────────────────────── 周边酒店（hc_venue_hotel） ─────────────────────────

    /**
     * 全部酒店行（含停用项，按 sort_order、hotel_id 升序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 酒店行（JSON 列 name/meta/address 已解码）
     */
    public function listHotels(): array;

    /**
     * 按主键查酒店行。
     *
     * @param int $hotelId 酒店主键（非正值视作不存在）
     * @return array<string, mixed>|null 命中行（JSON 列已解码），否则 null
     */
    public function findHotel(int $hotelId): ?array;

    /**
     * 新增 / 更新一条酒店行。返回 hotel_id。
     *
     * @param int|null             $hotelId    酒店主键（null / <=0 新增）
     * @param array<string, mixed> $attributes 列属性（snake_case；JSON 列为 PHP 数组）
     * @return int 酒店主键 hotel_id（新增失败返回 0）
     */
    public function saveHotel(?int $hotelId, array $attributes): int;

    /**
     * 删除一条酒店行。非正 id 不操作。
     *
     * @param int $hotelId 酒店主键
     */
    public function deleteHotel(int $hotelId): void;
}
