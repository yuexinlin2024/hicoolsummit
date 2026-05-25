/**
 * 场馆域契约：场馆地图（馆区底图 + 图例筛选 + 热点/区域标记）/ 餐饮 / 周边酒店 / 展馆服务。
 * 1:1 承载 venue-nav.html 的页面元素；字段对齐 PRD US-API-VENUE-001（含 zh/en）。
 * venue-service（US-070）复用 dining / hotels / services。
 */
import type { LangText } from './common'

/** 图例筛选项（每张地图自己的筛选栏按钮）。 */
export interface VenueLegend {
  /** 关联标记的 type（= VenueMarker.type）。 */
  filter: string
  label: LangText
}

/** 地图标记：热点圆点（hotspot，含 emoji + 标签）或区域矩形（zone，含名称 + 尺寸）。 */
export interface VenueMarker {
  /**
   * 类别键，与图例 filter 对应：
   *  - 热点：entrance/parking/parking-ug/ticket/dining/shop/vending/charger/restroom/info...
   *  - 区域：main-hall/eco-zone/zone-talent/zone-uni/zone-dream/zone-vc/zone-tech/zone-hicool/zone-award/zone-theme...
   */
  type: string
  /** 标记形态：hotspot 圆点 / zone 区域矩形。 */
  kind: 'hotspot' | 'zone'
  /** 标签文本（hotspot 的 hotspot-label / zone 的 zone-name）；A1 区域无名时省略。 */
  label?: LangText
  /** hotspot emoji 图标。 */
  icon?: string
  /** zone 颜色键（pink/green/cyan/blue/purple/orange/red/teal）；hotspot 颜色由 type 在组件内映射。 */
  color?: string
  /** 相对底图的百分比定位（hotspot 以中心定位 / zone 以左上角锚点）。 */
  top: number
  left: number
  /** zone 尺寸（百分比）。 */
  width?: number
  height?: number
}

/** 一张场馆地图（总览图 / A1 馆 / A2 馆 ...）。 */
export interface VenueMap {
  id: string
  title: LangText
  /** 标题徽标（全景 / 展位详图）。 */
  badge: { text: LangText; color: string }
  /** 底图（CMS 上传；dev mock 用本地 static）。 */
  image: string
  legends: VenueLegend[]
  markers: VenueMarker[]
}

/** 餐饮点（馆内 inside / 馆外 outside）。 */
export interface VenueDining {
  id: string
  group: 'inside' | 'outside'
  name: LangText
  /** 元信息：楼层·时段·电话 / 距离·时段·电话。 */
  meta: LangText
  /** emoji 图标。 */
  icon: string
  /** 图标底色键（orange/green/blue）。 */
  iconColor: string
  /** 营业状态（关闭可灰态或不展示）。 */
  open: boolean
}

/** 周边酒店。 */
export interface VenueHotel {
  id: string
  name: LangText
  /** 距离·步行/驾车·价位。 */
  meta: LangText
  /** 地址。 */
  address: LangText
  /** 外部地图导航检索关键词（按端适配）。 */
  navKeyword: string
}

/** 展馆服务项（医疗急救 / 失物招领 / 联系会务 ...）。 */
export interface VenueService {
  id: string
  /** 服务类型键（medical/lost/contact）。 */
  type: string
  name: LangText
  desc: LangText
  /** emoji 图标。 */
  icon: string
  /** 图标底色键（red/yellow/blue）。 */
  iconColor: string
}

/** 场馆整体配置（venue-nav；venue-service US-070 复用 dining/hotels/services）。 */
export interface VenueConfig {
  maps: VenueMap[]
  dining: VenueDining[]
  hotels: VenueHotel[]
  services: VenueService[]
}
