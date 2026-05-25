<?php

declare(strict_types=1);

namespace App\Domain\Venue;

use App\Common\I18n\Lang;

/**
 * 场馆域【后台运营】序列化（DB 行 → 前端 admin 编辑契约 · US-111 / admin US-098）
 *
 * 纯静态。面向后台管理列表 / 编辑表单，对【可选字段始终输出键】（缺失给空串 / 空 {zh,en} / 0 / false），
 * 便于 admin 表单双向绑定（同 {@see \App\Domain\Cooperation\CooperationAdminPresenter} 口径，区别于
 * C 端 {@see VenuePresenter}「未配则省略键由前端回退」的展示口径）。可翻译字段【不降维】保留 {zh,en}
 * （后台双语录入，AC#3）。输出形态与 {@see VenueAdminService} 的 save 入参对称，便于编辑回填后原样回存。
 *
 * ⚠️【两类 meta 列语义不同·勿混，同 VenuePresenter】
 *  - hc_venue_facility（map/marker/service）的 meta 是【结构化 JSON 对象】→ 经 {@see asArray} 当数组读键；
 *  - hc_venue_dining / hc_venue_hotel 的 meta 是【可翻译文本 {zh,en}】→ 经 Lang::normalize。
 */
final class VenueAdminPresenter
{
    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 场馆地图行（category=map）→ 后台编辑契约。
     *
     * meta={badge:{text,color},image,legends:[{filter,label}]}；name=标题。
     *
     * @param array<string, mixed> $row hc_venue_facility(category=map) 行（JSON 列已解码）
     * @return array<string, mixed>
     */
    public static function map(array $row): array
    {
        $meta  = self::asArray($row['meta'] ?? null);
        $badge = self::asArray($meta['badge'] ?? null);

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

        return array(
            'id'         => (string) ($row['facility_id'] ?? ''),
            'mapKey'     => trim((string) ($row['facility_key'] ?? '')),
            'title'      => Lang::normalize($row['name'] ?? null),
            'badgeText'  => Lang::normalize($badge['text'] ?? null),
            'badgeColor' => trim((string) ($badge['color'] ?? '')),
            'image'      => trim((string) ($meta['image'] ?? '')),
            'legends'    => $legends,
            'sortOrder'  => (int) ($row['sort_order'] ?? 0),
            'enabled'    => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 地图标记行（category=marker）→ 后台编辑契约。
     *
     * meta={kind,icon,color,top,left,width,height}；name=标签；parent_key=所属地图。
     *
     * @param array<string, mixed> $row hc_venue_facility(category=marker) 行（JSON 列已解码）
     * @return array<string, mixed>
     */
    public static function marker(array $row): array
    {
        $meta = self::asArray($row['meta'] ?? null);

        return array(
            'id'        => (string) ($row['facility_id'] ?? ''),
            'markerKey' => trim((string) ($row['facility_key'] ?? '')),
            'parentKey' => trim((string) ($row['parent_key'] ?? '')),
            'kind'      => self::kind($meta['kind'] ?? null),
            'label'     => Lang::normalize($row['name'] ?? null),
            'icon'      => self::firstNonEmpty(array($meta['icon'] ?? null, $row['icon'] ?? null)),
            'color'     => self::firstNonEmpty(array($meta['color'] ?? null, $row['icon_color'] ?? null)),
            'top'       => self::num($meta['top'] ?? 0),
            'left'      => self::num($meta['left'] ?? 0),
            'width'     => self::num($meta['width'] ?? 0),
            'height'    => self::num($meta['height'] ?? 0),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
            'enabled'   => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 展馆服务行（category=service）→ 后台编辑契约。
     *
     * name/description={zh,en}；meta={icon,iconColor}。
     *
     * @param array<string, mixed> $row hc_venue_facility(category=service) 行（JSON 列已解码）
     * @return array<string, mixed>
     */
    public static function service(array $row): array
    {
        $meta = self::asArray($row['meta'] ?? null);

        return array(
            'id'         => (string) ($row['facility_id'] ?? ''),
            'serviceKey' => trim((string) ($row['facility_key'] ?? '')),
            'name'       => Lang::normalize($row['name'] ?? null),
            'desc'       => Lang::normalize($row['description'] ?? null),
            'icon'       => self::firstNonEmpty(array($meta['icon'] ?? null, $row['icon'] ?? null)),
            'iconColor'  => self::firstNonEmpty(array($meta['iconColor'] ?? null, $row['icon_color'] ?? null)),
            'sortOrder'  => (int) ($row['sort_order'] ?? 0),
            'enabled'    => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 餐饮行 → 后台编辑契约。营业状态 is_open（关闭灰态，AC#2）。
     *
     * @param array<string, mixed> $row hc_venue_dining 行（JSON 列已解码）
     * @return array<string, mixed>
     */
    public static function dining(array $row): array
    {
        return array(
            'id'        => (string) ($row['dining_id'] ?? ''),
            'group'     => self::diningGroup($row['group_type'] ?? null),
            'name'      => Lang::normalize($row['name'] ?? null),
            'meta'      => Lang::normalize($row['meta'] ?? null),
            'icon'      => trim((string) ($row['icon'] ?? '')),
            'iconColor' => trim((string) ($row['icon_color'] ?? '')),
            'open'      => (bool) (int) ($row['is_open'] ?? 0),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
        );
    }

    /**
     * 周边酒店行 → 后台编辑契约。
     *
     * @param array<string, mixed> $row hc_venue_hotel 行（JSON 列已解码）
     * @return array<string, mixed>
     */
    public static function hotel(array $row): array
    {
        return array(
            'id'         => (string) ($row['hotel_id'] ?? ''),
            'name'       => Lang::normalize($row['name'] ?? null),
            'meta'       => Lang::normalize($row['meta'] ?? null),
            'address'    => Lang::normalize($row['address'] ?? null),
            'navKeyword' => trim((string) ($row['nav_keyword'] ?? '')),
            'sortOrder'  => (int) ($row['sort_order'] ?? 0),
            'enabled'    => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 标记形态归一：仅 hotspot / zone，未知回退 hotspot（同 VenuePresenter）。
     *
     * @param mixed $value
     */
    private static function kind($value): string
    {
        $kind = is_string($value) ? trim($value) : '';

        return $kind === 'zone' ? 'zone' : 'hotspot';
    }

    /**
     * 餐饮分组归一：仅 inside / outside，未知回退 inside（同 VenuePresenter）。
     *
     * @param mixed $value
     */
    private static function diningGroup($value): string
    {
        $group = is_string($value) ? trim($value) : '';

        return $group === 'outside' ? 'outside' : 'inside';
    }

    /**
     * 数值归一：保持整数为 int、小数为 float；非数值回退 0（同 VenuePresenter）。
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
     * 取候选值中首个非空标量（trim）；全空返回 ''（同 VenuePresenter）。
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
     * 把结构化 JSON 列归一为数组（已是数组原样、JSON 串解码、其余 []；同 VenuePresenter 防御）。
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
