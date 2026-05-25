<?php

declare(strict_types=1);

namespace App\Domain\Venue;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 场馆域【后台运营】服务（场馆配置写：馆区/楼层/底图/点位/图例/排序 + 餐饮/酒店 · US-111 / admin US-098）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see VenueAdminRepository}，便于以内存替身单测）。覆盖：
 *  - adminConfig()：全量读（含停用 / 关闭项）供后台编辑（地图 / 标记 / 服务 / 餐饮 / 酒店，AC#1）；
 *  - saveMap/saveMarker/saveService：场馆设施 upsert（馆区底图 + 图例 / 设施点位 + 区域高亮 / 展馆服务，
 *    多语言 {zh,en} 录入 + 排序 + 启用开关 / 灰态，AC#1/#2/#3）；
 *  - saveDining/saveHotel：餐饮 / 酒店单独维护（营业状态 / 启用灰态 + 多语言，AC#1/#2）；
 *  - delete()：按 kind + id 删除任一设施 / 餐饮 / 酒店（含类别校验，防跨类删除）。
 *
 * 「写入实时生效」：US-068 读路径直接查库、无缓存 / 版本层 → 本服务写入即时被前台读取反映，无需版本号 /
 *  缓存失效（venue 表无 version 列，AC#2）。「底图 / 点位图标经 US-100 统一上传得 URL」：本服务只接收
 *  并存储 image / icon 的【字符串 URL】，上传由独立的 /common/upload（US-100）完成，前后端解耦（AC#3）。
 *
 * 写操作的【后台运营角色鉴权】是接口层关注点（{@see \App\Api\Admin\Venue} 经 AdminAccessGuard 校验
 * VENUE 菜单 view/save 按钮），本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException}
 * 携明确错误码（必填 / 类别非法 422，资源不存在 404）。
 *
 * 结构化 meta 的「判别 + 装配」与 {@see VenuePresenter} / {@see VenueAdminPresenter} 的读取严格对称：
 *  - map     meta={badge:{text:{zh,en},color},image,legends:[{filter,label:{zh,en}}]}，name=标题；
 *  - marker  meta={kind,icon,color,top,left,width,height}，name=标签，parent_key=所属地图 facility_key；
 *  - service name/description={zh,en}，meta={icon,iconColor}；
 *  - dining  name/meta={zh,en}，icon/icon_color 为独立列，is_open 营业状态；
 *  - hotel   name/meta/address={zh,en}，nav_keyword 外部导航关键词。
 */
final class VenueAdminService
{
    /** 设施类别（hc_venue_facility.category）。 */
    private const FACILITY_CATEGORIES = array('map', 'marker', 'service');

    /** delete() 支持的资源类别。 */
    private const DELETE_KINDS = array('map', 'marker', 'service', 'dining', 'hotel');

    /** 标记形态（marker.kind）。 */
    private const MARKER_KINDS = array('hotspot', 'zone');

    /** 餐饮分组（dining.group_type）。 */
    private const DINING_GROUPS = array('inside', 'outside');

    public function __construct(
        private readonly VenueAdminRepository $repository,
    ) {
    }

    // ───────────────────────── 全量读（后台编辑） ─────────────────────────

    /**
     * 后台场馆配置全量读（含停用 / 关闭项，已序列化为后台编辑契约）。
     *
     * @return array{
     *     maps: array<int, array<string, mixed>>,
     *     markers: array<int, array<string, mixed>>,
     *     services: array<int, array<string, mixed>>,
     *     dining: array<int, array<string, mixed>>,
     *     hotels: array<int, array<string, mixed>>
     * }
     */
    public function adminConfig(): array
    {
        return array(
            'maps'     => $this->mapList($this->repository->listFacilities('map'), 'map'),
            'markers'  => $this->mapList($this->repository->listFacilities('marker'), 'marker'),
            'services' => $this->mapList($this->repository->listFacilities('service'), 'service'),
            'dining'   => $this->mapList($this->repository->listDining(), 'dining'),
            'hotels'   => $this->mapList($this->repository->listHotels(), 'hotel'),
        );
    }

    // ───────────────────────── 设施写：地图 / 标记 / 服务 ─────────────────────────

    /**
     * 保存场馆地图（含底图 + 标题徽标 + 图例 + 排序 + 启用，按 facility_id upsert）。
     *
     * 入参键：id（空 / 0 新增）、mapKey（业务键，必填）、titleZh（必填）、titleEn、badgeTextZh/En、
     *   badgeColor、image（底图 URL）、legends（[{filter,labelZh,labelEn}]）、sortOrder、enabled。
     *
     * @param array<string, mixed> $input
     * @return array{id: string, key: string}
     * @throws BizException 地图不存在（404）；业务键 / 标题(zh) 为空（422）
     */
    public function saveMap(array $input): array
    {
        $id  = $this->resolveFacilityId($input, 'map');
        $key = $this->requireText($input['mapKey'] ?? '', '请填写地图业务键');

        $titleZh = trim((string) ($input['titleZh'] ?? ''));
        if ($titleZh === '') {
            throw new BizException('请填写地图标题', Code::BIZ_ERROR);
        }

        $meta = array(
            'badge'   => array(
                'text'  => Lang::make(trim((string) ($input['badgeTextZh'] ?? '')), trim((string) ($input['badgeTextEn'] ?? ''))),
                'color' => trim((string) ($input['badgeColor'] ?? '')),
            ),
            'image'   => trim((string) ($input['image'] ?? '')),
            'legends' => $this->buildLegends($input['legends'] ?? array()),
        );

        $attributes = array(
            'facility_key' => $key,
            'name'         => Lang::make($titleZh, trim((string) ($input['titleEn'] ?? ''))),
            'meta'         => $meta,
            'sort_order'   => (int) ($input['sortOrder'] ?? 0),
            'enabled'      => $this->boolInt($input['enabled'] ?? true),
        );
        if ($id === null) {
            $attributes['category'] = 'map';
        }

        $facilityId = $this->repository->saveFacility($id, $attributes);

        return array('id' => (string) $facilityId, 'key' => $key);
    }

    /**
     * 保存地图标记（热点 / 区域：归属地图 + 形态 + 坐标 + 图标 / 颜色 + 排序 + 启用，按 facility_id upsert）。
     *
     * 入参键：id、markerKey（必填）、parentKey（所属地图 facility_key，必填）、kind（hotspot/zone）、
     *   labelZh/En、icon、color、top、left、width、height、sortOrder、enabled。
     *
     * @param array<string, mixed> $input
     * @return array{id: string, key: string}
     * @throws BizException 标记不存在（404）；业务键 / 所属地图为空（422）
     */
    public function saveMarker(array $input): array
    {
        $id  = $this->resolveFacilityId($input, 'marker');
        $key = $this->requireText($input['markerKey'] ?? '', '请填写标记业务键');

        $parentKey = trim((string) ($input['parentKey'] ?? ''));
        if ($parentKey === '') {
            throw new BizException('请选择标记所属地图', Code::BIZ_ERROR);
        }

        $kind  = $this->oneOf((string) ($input['kind'] ?? 'hotspot'), self::MARKER_KINDS, 'hotspot');
        $label = $this->langOrNull($input['labelZh'] ?? '', $input['labelEn'] ?? '');

        $meta = array(
            'kind' => $kind,
            'top'  => $this->num($input['top'] ?? 0),
            'left' => $this->num($input['left'] ?? 0),
        );
        $icon = trim((string) ($input['icon'] ?? ''));
        if ($icon !== '') {
            $meta['icon'] = $icon;
        }
        $color = trim((string) ($input['color'] ?? ''));
        if ($color !== '') {
            $meta['color'] = $color;
        }
        // 仅区域（或显式给正值）写入尺寸，避免给热点污染 width/height（与 VenuePresenter 省略键口径对称）。
        $width = $this->num($input['width'] ?? 0);
        if ($width > 0) {
            $meta['width'] = $width;
        }
        $height = $this->num($input['height'] ?? 0);
        if ($height > 0) {
            $meta['height'] = $height;
        }

        $attributes = array(
            'facility_key' => $key,
            'parent_key'   => $parentKey,
            'name'         => $label,
            'meta'         => $meta,
            'sort_order'   => (int) ($input['sortOrder'] ?? 0),
            'enabled'      => $this->boolInt($input['enabled'] ?? true),
        );
        if ($id === null) {
            $attributes['category'] = 'marker';
        }

        $facilityId = $this->repository->saveFacility($id, $attributes);

        return array('id' => (string) $facilityId, 'key' => $key);
    }

    /**
     * 保存展馆服务（医疗 / 失物 / 会务：名称 + 说明 + 图标 + 排序 + 启用，按 facility_id upsert）。
     *
     * 入参键：id、serviceKey（必填）、nameZh（必填）、nameEn、descZh/En、icon、iconColor、sortOrder、enabled。
     *
     * @param array<string, mixed> $input
     * @return array{id: string, key: string}
     * @throws BizException 服务不存在（404）；业务键 / 名称(zh) 为空（422）
     */
    public function saveService(array $input): array
    {
        $id  = $this->resolveFacilityId($input, 'service');
        $key = $this->requireText($input['serviceKey'] ?? '', '请填写服务业务键');

        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写服务名称', Code::BIZ_ERROR);
        }

        $meta = array();
        $icon = trim((string) ($input['icon'] ?? ''));
        if ($icon !== '') {
            $meta['icon'] = $icon;
        }
        $iconColor = trim((string) ($input['iconColor'] ?? ''));
        if ($iconColor !== '') {
            $meta['iconColor'] = $iconColor;
        }

        $attributes = array(
            'facility_key' => $key,
            'name'         => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'description'  => $this->langOrNull($input['descZh'] ?? '', $input['descEn'] ?? ''),
            'meta'         => $meta,
            'sort_order'   => (int) ($input['sortOrder'] ?? 0),
            'enabled'      => $this->boolInt($input['enabled'] ?? true),
        );
        if ($id === null) {
            $attributes['category'] = 'service';
        }

        $facilityId = $this->repository->saveFacility($id, $attributes);

        return array('id' => (string) $facilityId, 'key' => $key);
    }

    // ───────────────────────── 餐饮 / 酒店写 ─────────────────────────

    /**
     * 保存餐饮点（馆内 / 馆外 + 名称 + 元信息 + 图标 + 营业状态 + 排序，按 dining_id 新增 / 更新）。
     *
     * 入参键：id、group（inside/outside）、nameZh（必填）、nameEn、metaZh/En、icon、iconColor、isOpen、sortOrder。
     *
     * @param array<string, mixed> $input
     * @return array{id: string}
     * @throws BizException 餐饮不存在（404）；名称(zh) 为空（422）
     */
    public function saveDining(array $input): array
    {
        $id = $this->resolveSimpleId($input, fn (int $i): ?array => $this->repository->findDining($i), '餐饮点不存在');

        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写餐饮名称', Code::BIZ_ERROR);
        }

        $attributes = array(
            'group_type' => $this->oneOf((string) ($input['group'] ?? 'inside'), self::DINING_GROUPS, 'inside'),
            'name'       => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'meta'       => $this->langOrNull($input['metaZh'] ?? '', $input['metaEn'] ?? ''),
            'icon'       => $this->stringOrNull($input['icon'] ?? ''),
            'icon_color' => $this->stringOrNull($input['iconColor'] ?? ''),
            'is_open'    => $this->boolInt($input['isOpen'] ?? true),
            'sort_order' => (int) ($input['sortOrder'] ?? 0),
        );

        $diningId = $this->repository->saveDining($id, $attributes);

        return array('id' => (string) $diningId);
    }

    /**
     * 保存周边酒店（名称 + 元信息 + 地址 + 导航关键词 + 排序 + 启用，按 hotel_id 新增 / 更新）。
     *
     * 入参键：id、nameZh（必填）、nameEn、metaZh/En、addressZh/En、navKeyword、sortOrder、enabled。
     *
     * @param array<string, mixed> $input
     * @return array{id: string}
     * @throws BizException 酒店不存在（404）；名称(zh) 为空（422）
     */
    public function saveHotel(array $input): array
    {
        $id = $this->resolveSimpleId($input, fn (int $i): ?array => $this->repository->findHotel($i), '酒店不存在');

        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写酒店名称', Code::BIZ_ERROR);
        }

        $attributes = array(
            'name'        => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'meta'        => $this->langOrNull($input['metaZh'] ?? '', $input['metaEn'] ?? ''),
            'address'     => $this->langOrNull($input['addressZh'] ?? '', $input['addressEn'] ?? ''),
            'nav_keyword' => $this->stringOrNull($input['navKeyword'] ?? ''),
            'sort_order'  => (int) ($input['sortOrder'] ?? 0),
            'enabled'     => $this->boolInt($input['enabled'] ?? true),
        );

        $hotelId = $this->repository->saveHotel($id, $attributes);

        return array('id' => (string) $hotelId);
    }

    // ───────────────────────── 删除 ─────────────────────────

    /**
     * 删除一项场馆配置（按 kind + id；含类别校验防跨类删除）。
     *
     * @param string $kind map / marker / service / dining / hotel
     * @param string $id   主键
     * @return array{kind: string, id: string}
     * @throws BizException kind 非法（422）；资源不存在 / 类别不符（404）
     */
    public function delete(string $kind, string $id): array
    {
        $kind = trim($kind);
        if (!in_array($kind, self::DELETE_KINDS, true)) {
            throw new BizException('不支持的场馆配置类型', Code::BIZ_ERROR);
        }

        if ($kind === 'dining') {
            $value = $this->requireId($id, '餐饮点不存在');
            if ($this->repository->findDining($value) === null) {
                throw new BizException('餐饮点不存在', Code::NOT_FOUND);
            }
            $this->repository->deleteDining($value);

            return array('kind' => $kind, 'id' => (string) $value);
        }

        if ($kind === 'hotel') {
            $value = $this->requireId($id, '酒店不存在');
            if ($this->repository->findHotel($value) === null) {
                throw new BizException('酒店不存在', Code::NOT_FOUND);
            }
            $this->repository->deleteHotel($value);

            return array('kind' => $kind, 'id' => (string) $value);
        }

        // map / marker / service → hc_venue_facility，校验类别一致
        $value = $this->requireId($id, '场馆设施不存在');
        $this->requireFacilityOfCategory($value, $kind);
        $this->repository->deleteFacility($value);

        return array('kind' => $kind, 'id' => (string) $value);
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 解析设施 id：空 / 0 → null（新增）；>0 → 校验存在 + 类别一致后返回（更新）。
     *
     * @param array<string, mixed> $input
     * @throws BizException 设施不存在 / 类别不符（404）
     */
    private function resolveFacilityId(array $input, string $category): ?int
    {
        $id = $this->parseId((string) ($input['id'] ?? ''));
        if ($id === null) {
            return null;
        }
        $this->requireFacilityOfCategory($id, $category);

        return $id;
    }

    /**
     * 校验设施存在且类别匹配，否则 404。
     *
     * @throws BizException
     */
    private function requireFacilityOfCategory(int $facilityId, string $category): void
    {
        $row = $this->repository->findFacility($facilityId);
        if ($row === null || trim((string) ($row['category'] ?? '')) !== $category) {
            throw new BizException('场馆设施不存在', Code::NOT_FOUND);
        }
    }

    /**
     * 解析简单表（餐饮 / 酒店）id：空 / 0 → null（新增）；>0 → 校验存在后返回（更新）。
     *
     * @param array<string, mixed>                       $input
     * @param callable(int): (array<string, mixed>|null) $finder
     * @throws BizException 资源不存在（404）
     */
    private function resolveSimpleId(array $input, callable $finder, string $notFound): ?int
    {
        $id = $this->parseId((string) ($input['id'] ?? ''));
        if ($id === null) {
            return null;
        }
        if ($finder($id) === null) {
            throw new BizException($notFound, Code::NOT_FOUND);
        }

        return $id;
    }

    /**
     * 由解码后的 legends 入参构造图例数组（[{filter,label:{zh,en}}]）；非法项跳过，filter 为空跳过。
     *
     * @param mixed $legends 解码后的数组（[{filter,labelZh,labelEn}] 或 [{filter,label:{zh,en}}]）
     * @return array<int, array{filter: string, label: array{zh: string, en: string}}>
     */
    private function buildLegends($legends): array
    {
        if (!is_array($legends)) {
            return array();
        }

        $result = array();
        foreach ($legends as $legend) {
            if (!is_array($legend)) {
                continue;
            }
            $filter = trim((string) ($legend['filter'] ?? ''));
            if ($filter === '') {
                continue;
            }
            // 兼容两种入参：嵌套 label:{zh,en} 或扁平 labelZh/labelEn。
            $labelSource = isset($legend['label']) && is_array($legend['label']) ? $legend['label'] : $legend;
            $labelZh     = trim((string) ($labelSource['zh'] ?? $legend['labelZh'] ?? ''));
            $labelEn     = trim((string) ($labelSource['en'] ?? $legend['labelEn'] ?? ''));

            $result[] = array(
                'filter' => $filter,
                'label'  => Lang::make($labelZh, $labelEn),
            );
        }

        return $result;
    }

    /**
     * 序列化一组行（按类别派发到对应 presenter 方法）。
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function mapList(array $rows, string $kind): array
    {
        $list = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $list[] = match ($kind) {
                'map'     => VenueAdminPresenter::map($row),
                'marker'  => VenueAdminPresenter::marker($row),
                'service' => VenueAdminPresenter::service($row),
                'dining'  => VenueAdminPresenter::dining($row),
                default   => VenueAdminPresenter::hotel($row),
            };
        }

        return $list;
    }

    /**
     * 取值若在白名单内则返回，否则回退默认。
     *
     * @param array<int, string> $allowed
     */
    private function oneOf(string $value, array $allowed, string $default): string
    {
        $value = trim($value);

        return in_array($value, $allowed, true) ? $value : $default;
    }

    /** 必填文本：trim 后为空抛 422，否则返回。 */
    private function requireText(mixed $value, string $message): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            throw new BizException($message, Code::BIZ_ERROR);
        }

        return $text;
    }

    /** 字符串归一：trim 后空串 → null（清空可空列）。 */
    private function stringOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    /**
     * 多语言归一：zh / en 均空 → null（清空可空多语言列），否则 {zh,en}。
     *
     * @return array{zh: string, en: string}|null
     */
    private function langOrNull(mixed $zh, mixed $en): ?array
    {
        $zhText = trim((string) $zh);
        $enText = trim((string) $en);
        if ($zhText === '' && $enText === '') {
            return null;
        }

        return Lang::make($zhText, $enText);
    }

    /** 真值归一为 1/0（接受 bool / 'true' / 1 / '1' 等）。 */
    private function boolInt(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }

    /**
     * 数值归一：保持整数为 int、小数为 float；非数值回退 0（与 presenter 对称，承载百分比坐标）。
     *
     * @param mixed $value
     * @return int|float
     */
    private function num($value)
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        return 0;
    }

    /** 解析 id 字符串为正整数；空 / 非纯数字 / 非正 → null。 */
    private function parseId(string $id): ?int
    {
        $trimmed = trim($id);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }

    /**
     * 解析必填 id，非法直接抛 404（用于「按 id 操作既有资源」场景）。
     *
     * @throws BizException
     */
    private function requireId(string $id, string $notFoundMessage): int
    {
        $value = $this->parseId($id);
        if ($value === null) {
            throw new BizException($notFoundMessage, Code::NOT_FOUND);
        }

        return $value;
    }
}
