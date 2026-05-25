<?php

declare(strict_types=1);

namespace App\Domain\Venue;

use App\Common\I18n\Lang;

/**
 * 场馆配置序列化（DB 行 → 前端契约 · US-068）
 *
 * 纯静态，前端 `types/venue.ts` 的 `VenueMap` / `VenueMarker` / `VenueDining` / `VenueHotel` /
 * `VenueService` 契约对位（camelCase）。
 *
 * ⚠️【多语言不降维】场馆所有可翻译文本（地图标题/图例/标记标签/餐饮/酒店/服务的 name·meta·desc·address）
 *    在前端契约里是 `LangText`（{zh,en}），由前端 pickText 客户端取值——故本 presenter【保留 {zh,en} 对象】，
 *    不过 Lang::serializeRow 降维（判断锚点同既有：前端 types 字段是 string 降维 / LangText 保留）。
 *
 * ⚠️【两类 meta 列语义不同·勿混】
 *  - hc_venue_facility（map/marker/service）的 meta 是【结构化 JSON 对象】（map:{badge,image,legends} /
 *    marker:{kind,icon,color,top,left,width,height} / service:{icon,iconColor}）→ 经 {@see asArray} 当数组读键；
 *  - hc_venue_dining / hc_venue_hotel 的 meta 是【可翻译文本 {zh,en}】（楼层·时段·电话 / 距离·价位）→ 经 Lang::normalize。
 *
 * 可选字段（marker 的 label/icon/color/width/height）值为空时【不输出该键】（对齐契约可选语义与
 * 原型 A1 区域「无名 marker」边界，同 CooperationEntryPresenter 口径）。
 */
final class VenuePresenter
{
    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 场馆地图行 → 前端 VenueMap 契约（含按 parent_key 归属的标记）。
     *
     * @param array<string, mixed>             $row        hc_venue_facility(category=map) 行
     * @param array<int, array<string, mixed>> $markerRows 全量启用标记行（按 parent_key 过滤归属本图）
     * @return array<string, mixed> 前端 VenueMap 契约
     */
    public static function mapToApi(array $row, array $markerRows): array
    {
        $meta    = self::asArray($row['meta'] ?? null);
        $badge   = self::asArray($meta['badge'] ?? null);
        $mapKey  = trim((string) ($row['facility_key'] ?? ''));

        $legends = array();
        foreach (self::asArray($meta['legends'] ?? null) as $legend) {
            if (!is_array($legend)) {
                continue;
            }
            $legends[] = array(
                'filter' => trim((string) ($legend['filter'] ?? '')),
                'label'  => Lang::normalize($legend['label'] ?? null),
            );
        }

        $markers = array();
        foreach ($markerRows as $markerRow) {
            if (!is_array($markerRow)) {
                continue;
            }
            if (trim((string) ($markerRow['parent_key'] ?? '')) !== $mapKey) {
                continue;
            }
            $markers[] = self::markerToApi($markerRow);
        }

        return array(
            'id'      => $mapKey,
            'title'   => Lang::normalize($row['name'] ?? null),
            'badge'   => array(
                'text'  => Lang::normalize($badge['text'] ?? null),
                'color' => trim((string) ($badge['color'] ?? '')),
            ),
            'image'   => trim((string) ($meta['image'] ?? '')),
            'legends' => $legends,
            'markers' => $markers,
        );
    }

    /**
     * 地图标记行 → 前端 VenueMarker 契约。
     *
     * type=facility_key；kind/icon/color/top/left/width/height 取自结构化 meta；label 取自 name 列。
     * 可选字段（label/icon/color/width/height）空值不输出该键（A1 无名区域 label 省略）。
     *
     * @param array<string, mixed> $row hc_venue_facility(category=marker) 行
     * @return array<string, mixed> 前端 VenueMarker 契约
     */
    public static function markerToApi(array $row): array
    {
        $meta   = self::asArray($row['meta'] ?? null);

        $marker = array(
            'type' => trim((string) ($row['facility_key'] ?? '')),
            'kind' => self::kind($meta['kind'] ?? null),
        );

        $label = Lang::normalize($row['name'] ?? null);
        if ($label['zh'] !== '' || $label['en'] !== '') {
            $marker['label'] = $label;
        }

        $icon = self::firstNonEmpty(array($meta['icon'] ?? null, $row['icon'] ?? null));
        if ($icon !== '') {
            $marker['icon'] = $icon;
        }

        $color = self::firstNonEmpty(array($meta['color'] ?? null, $row['icon_color'] ?? null));
        if ($color !== '') {
            $marker['color'] = $color;
        }

        $marker['top']  = self::num($meta['top'] ?? 0);
        $marker['left'] = self::num($meta['left'] ?? 0);

        if (isset($meta['width']) && is_numeric($meta['width'])) {
            $marker['width'] = self::num($meta['width']);
        }
        if (isset($meta['height']) && is_numeric($meta['height'])) {
            $marker['height'] = self::num($meta['height']);
        }

        return $marker;
    }

    /**
     * 餐饮点行 → 前端 VenueDining 契约。营业状态 is_open → open（关闭以灰态标识下发，AC#2）。
     *
     * @param array<string, mixed> $row hc_venue_dining 行
     * @return array<string, mixed> 前端 VenueDining 契约
     */
    public static function diningToApi(array $row): array
    {
        return array(
            'id'        => (string) ($row['dining_id'] ?? ''),
            'group'     => self::diningGroup($row['group_type'] ?? null),
            'name'      => Lang::normalize($row['name'] ?? null),
            'meta'      => Lang::normalize($row['meta'] ?? null),
            'icon'      => trim((string) ($row['icon'] ?? '')),
            'iconColor' => trim((string) ($row['icon_color'] ?? '')),
            'open'      => (bool) (int) ($row['is_open'] ?? 0),
        );
    }

    /**
     * 周边酒店行 → 前端 VenueHotel 契约。
     *
     * @param array<string, mixed> $row hc_venue_hotel 行
     * @return array<string, mixed> 前端 VenueHotel 契约
     */
    public static function hotelToApi(array $row): array
    {
        return array(
            'id'         => (string) ($row['hotel_id'] ?? ''),
            'name'       => Lang::normalize($row['name'] ?? null),
            'meta'       => Lang::normalize($row['meta'] ?? null),
            'address'    => Lang::normalize($row['address'] ?? null),
            'navKeyword' => trim((string) ($row['nav_keyword'] ?? '')),
        );
    }

    /**
     * 展馆服务行 → 前端 VenueService 契约。type=facility_key；icon/iconColor 优先 meta、回退专属列。
     *
     * @param array<string, mixed> $row hc_venue_facility(category=service) 行
     * @return array<string, mixed> 前端 VenueService 契约
     */
    public static function serviceToApi(array $row): array
    {
        $meta = self::asArray($row['meta'] ?? null);

        return array(
            'id'        => (string) ($row['facility_id'] ?? ''),
            'type'      => trim((string) ($row['facility_key'] ?? '')),
            'name'      => Lang::normalize($row['name'] ?? null),
            'desc'      => Lang::normalize($row['description'] ?? null),
            'icon'      => self::firstNonEmpty(array($meta['icon'] ?? null, $row['icon'] ?? null)),
            'iconColor' => self::firstNonEmpty(array($meta['iconColor'] ?? null, $row['icon_color'] ?? null)),
        );
    }

    /**
     * 标记形态归一：仅 hotspot / zone，未知回退 hotspot。
     *
     * @param mixed $value
     */
    private static function kind($value): string
    {
        $kind = is_string($value) ? trim($value) : '';

        return $kind === 'zone' ? 'zone' : 'hotspot';
    }

    /**
     * 餐饮分组归一：仅 inside / outside，未知回退 inside。
     *
     * @param mixed $value
     */
    private static function diningGroup($value): string
    {
        $group = is_string($value) ? trim($value) : '';

        return $group === 'outside' ? 'outside' : 'inside';
    }

    /**
     * 数值归一：保持整数为 int、小数为 float（对齐前端 number 与原型百分比定位）；非数值回退 0。
     *
     * @param mixed $value
     * @return int|float
     */
    private static function num($value)
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        return 0;
    }

    /**
     * 取候选值中首个非空标量（trim）；全空返回 ''（可选字段统一口径）。
     *
     * @param array<int, mixed> $candidates
     */
    private static function firstNonEmpty(array $candidates): string
    {
        foreach ($candidates as $candidate) {
            if (is_scalar($candidate)) {
                $value = trim((string) $candidate);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * 把结构化 JSON 列归一为数组：已是数组原样、JSON 对象/数组串解码、其余 []（DB 边界未解码时兜底，
     * 同 CooperationEntryPresenter 对裸 JSON 串的防御）。
     *
     * @param mixed $value
     * @return array<string|int, mixed>
     */
    private static function asArray($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            $trimmed = ltrim($value);
            if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return array();
    }
}
