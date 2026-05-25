/**
 * 场馆域【后台运营】契约（admin US-098）。镜像后端 {@link \App\Domain\Venue\VenueAdminPresenter}
 * 的编辑出参形态：可选字段始终输出键（缺失给空串 / 空 {zh,en} / 0 / false），便于表单双向绑定；
 * 可翻译字段保留 {zh,en}（后台双语录入）。与后端 VenueAdminService 的 save 入参对称，回填后原样回存。
 *
 * 五类配置同源于后端 hc_venue_*：
 *  - 地图（map）   ：馆区底图 + 标题徽标 + 图例筛选 + 排序 + 启用；
 *  - 标记（marker）：热点 / 区域，归属某张地图（parentKey = 地图 mapKey）+ 坐标 + 图标 / 颜色；
 *  - 服务（service）：医疗 / 失物 / 会务，名称 + 说明 + 图标；
 *  - 餐饮（dining） ：馆内 / 馆外，名称 + 元信息 + 营业状态（关闭灰态）；
 *  - 酒店（hotel）  ：名称 + 元信息 + 地址 + 外部导航关键词。
 */
import type { LangText } from './common'

/** 图例筛选项（filter = 关联标记的业务键 / 类别键；label 双语）。 */
export interface AdminVenueLegend {
  filter: string
  label: LangText
}

/** 一张场馆地图（总览 / A1 馆 / A2 馆 …）。 */
export interface AdminVenueMap {
  id: string
  /** 业务键（facility_key，唯一），标记经 parentKey 关联。 */
  mapKey: string
  title: LangText
  badgeText: LangText
  /** 徽标底色（hex）。 */
  badgeColor: string
  /** 底图 URL（经 US-100 上传得）。 */
  image: string
  legends: AdminVenueLegend[]
  sortOrder: number
  enabled: boolean
}

/** 标记形态：hotspot 圆点 / zone 区域矩形。 */
export type VenueMarkerKind = 'hotspot' | 'zone'

/** 地图标记（热点 / 区域）。 */
export interface AdminVenueMarker {
  id: string
  /** 业务键（facility_key，唯一）。 */
  markerKey: string
  /** 所属地图业务键（= AdminVenueMap.mapKey）。 */
  parentKey: string
  kind: VenueMarkerKind
  label: LangText
  /** hotspot emoji 图标。 */
  icon: string
  /** 颜色键（zone：pink/green/cyan…；hotspot 颜色多由 type 在前台映射）。 */
  color: string
  /** 相对底图百分比定位。 */
  top: number
  left: number
  /** zone 尺寸（百分比；hotspot 留 0）。 */
  width: number
  height: number
  sortOrder: number
  enabled: boolean
}

/** 展馆服务项（医疗急救 / 失物招领 / 联系会务 …）。 */
export interface AdminVenueService {
  id: string
  /** 业务键（facility_key，唯一；对位 C 端 VenueService.type）。 */
  serviceKey: string
  name: LangText
  desc: LangText
  /** emoji 图标。 */
  icon: string
  /** 图标底色键（red/yellow/blue …）。 */
  iconColor: string
  sortOrder: number
  enabled: boolean
}

/** 餐饮分组（馆内 / 馆外）。 */
export type VenueDiningGroup = 'inside' | 'outside'

/** 餐饮点。 */
export interface AdminVenueDining {
  id: string
  group: VenueDiningGroup
  name: LangText
  /** 元信息：楼层·时段·电话 / 距离·时段·电话。 */
  meta: LangText
  /** emoji 图标。 */
  icon: string
  /** 图标底色键（orange/green/blue）。 */
  iconColor: string
  /** 营业状态（关闭灰态）。 */
  open: boolean
  sortOrder: number
}

/** 周边酒店。 */
export interface AdminVenueHotel {
  id: string
  name: LangText
  /** 距离·步行/驾车·价位。 */
  meta: LangText
  address: LangText
  /** 外部地图导航检索关键词（按端适配）。 */
  navKeyword: string
  sortOrder: number
  enabled: boolean
}

/** 后台场馆配置全量（含停用 / 关闭项，供编辑）。 */
export interface AdminVenueConfig {
  maps: AdminVenueMap[]
  markers: AdminVenueMarker[]
  services: AdminVenueService[]
  dining: AdminVenueDining[]
  hotels: AdminVenueHotel[]
}

/** 场馆域配置元信息（版本号），供页头展示。 */
export interface VenueConfigMeta {
  version: string
}

/** 设施 / 餐饮 / 酒店 save 返回（id 必有；设施另回 key）。 */
export interface VenueSaveResult {
  id: string
  key?: string
}

/** 可删除的场馆配置类别。 */
export type VenueDeleteKind = 'map' | 'marker' | 'service' | 'dining' | 'hotel'
