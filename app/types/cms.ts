/**
 * CMS 域契约：首页配置（基础配置 + 三阶段覆盖）。
 * 字段对齐 PRD US-API-CMS-001 / US-APP-201~203 / US-116（领票通知）。
 * 模块骨架顺序见 §4.3：hero → quickNav → highlights → impact → summitFormat
 *   → guests → media → sponsors → partners → assistantFab → ticketNotify → bottomNav。
 */
import type { Lang, LangText } from './common'

/** 运营阶段：宣传 / 招募 / 冲刺。命名区别于活动域的 Stage(分舞台)。 */
export type OperatingStage = 'promotion' | 'recruitment' | 'sprint'

/** 首页模块类型（bottomNav 单列于 HomeConfig，不进 modules 数组）。 */
export type HomeModuleType =
  | 'hero'
  | 'quickNav'
  | 'highlights'
  | 'impact'
  | 'summitFormat'
  | 'guests'
  | 'media'
  | 'sponsors'
  | 'partners'
  | 'assistantFab'
  | 'ticketNotify'

/** Hero 头图模块数据。 */
export interface HeroData {
  /** 富文本主内容 */
  title: LangText
  /** 副标题 / 英文标语（可选；原型 hero 的 GLOBAL ENTREPRENEUR SUMMIT 即此） */
  subtitle?: LangText
  date: LangText
  location: LangText
  /** 背景：渐变 token 名或图片 url */
  background?: string
  decorImage?: string
  /** 宣传期可展示 CTA */
  cta?: { text: LangText; link: string; visible: boolean }
}

/** 快捷入口项（每行最多 5 个、支持多行；按 sortOrder 升序）。 */
export interface QuickNavItem {
  id: string
  icon: string
  label: LangText
  link: string
  sortOrder: number
  visible: boolean
}
export interface QuickNavData {
  items: QuickNavItem[]
}

/** 峰会亮点项（按 sortOrder 升序、过滤 visible 显示开关渲染）。 */
export interface HighlightItem {
  id: string
  title: LangText
  desc?: LangText
  image?: string
  sortOrder: number
  /** 显示开关：false 则该卡片不渲染（§4.3「按 sort_order 与显示开关渲染」）。 */
  visible: boolean
}
export interface HighlightsData {
  items: HighlightItem[]
}

/** 峰会影响力：简介文案 + 6 数据卡（3×2）+ 赛道列表。 */
export interface ImpactStat {
  id: string
  value: string
  label: LangText
  sortOrder: number
  /** 显示开关：false 则该数据卡不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
/** 赛道项（按 sortOrder 升序、过滤 visible；序号 01.. 由展示位置生成）。 */
export interface ImpactTrack {
  id: string
  text: LangText
  sortOrder: number
  /** 显示开关：false 则该赛道不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
export interface ImpactData {
  /** 简介文案（原型 .impact-note；可选，缺省则不展示该段）。 */
  note?: LangText
  stats: ImpactStat[]
  tracks: ImpactTrack[]
}

/** 峰会活动 Tab 内的条目（按 sortOrder 升序、过滤 visible 显示开关渲染）。 */
export interface SummitFormatItem {
  id: string
  title: LangText
  sortOrder: number
  /** 显示开关：false 则该条目不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
/** 峰会活动 Tab（list / tags 两种展示）。 */
export interface SummitFormatTab {
  id: string
  name: LangText
  display: 'list' | 'tags'
  /** 引导说明（原型 tags 面板的 .format-note；可选，缺省则不展示）。 */
  note?: LangText
  items: SummitFormatItem[]
}
export interface SummitFormatData {
  tabs: SummitFormatTab[]
  /** 底部场馆导览图 + 跳转（原型 .impact-map-link / .impact-cta → venue-nav）。 */
  venueMap?: { image?: string; link: string }
}

/** 峰会嘉宾（9 宫格；按 sortOrder 升序、过滤 visible 显示开关渲染）。 */
export interface GuestItem {
  id: string
  name: LangText
  avatar: string
  company?: LangText
  title?: LangText
  sortOrder: number
  /** 显示开关：false 则该嘉宾不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
export interface GuestsData {
  items: GuestItem[]
}

/**
 * 媒体报道图卡（原型 2 张：新闻联播视频卡 + 点亮全球图文卡）。
 * 按 sortOrder 升序、过滤 visible 显示开关渲染（§4.3）。
 */
export interface MediaCard {
  id: string
  title: LangText
  /** 封面图（裁切覆盖 object-fit:cover）；空则回退品牌渐变底 */
  image: string
  /** 文案（原型 .global-light-text「点亮全球」描述）；可选，缺省则仅显标题 */
  desc?: LangText
  link?: string
  /** 视频卡：叠加播放按钮浮层、标题置顶（原型 .video-placeholder 新闻联播报道回顾） */
  video?: boolean
  sortOrder: number
  /** 显示开关：false 则该图卡不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
export interface MediaData {
  /** 传播数据组（原型 .media-section 的 .media-stat，3 列网格）；过滤 visible + 按 sortOrder。 */
  stats?: ImpactStat[]
  cards: MediaCard[]
}

/** 多端 Logo 缩放比例。 */
export interface LogoScale {
  mobile?: number
  mp?: number
  pc?: number
}

/** 荣誉赞助 / 合作伙伴 Logo 项（扁平或分组内）。Logo 空值时前端用 name 文字占位。 */
export interface SponsorLogo {
  id: string
  name: LangText
  logo: string
  link?: string
  sortOrder: number
  /** 显示开关：false 则该 Logo 不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
export interface SponsorsData {
  logos: SponsorLogo[]
  scale?: LogoScale
}

/**
 * 合作伙伴（分组结构，§4.2.9，G2）：每组含 分组名 + 伙伴列表；显示样式 row / grid-4。
 * Logo 空值时前端用文字占位。
 */
export interface PartnerGroup {
  id: string
  groupName: LangText
  display: 'row' | 'grid-4'
  partners: SponsorLogo[]
  sortOrder: number
  /** 显示开关：false 则该分组不渲染（§4.3 按排序与显隐渲染）。 */
  visible: boolean
}
export interface PartnersData {
  groups: PartnerGroup[]
  scale?: LogoScale
}

/** AI 助手浮球。 */
export interface AssistantFabData {
  icon?: string
  link: string
}

/**
 * 领票通知横幅（US-116）。字段对齐原始 PRD §4.2.11：
 * 显示开关（模块 visible）/ 通知标题 / 通知内容 / 跳转链接 / 图标 / 阶段覆盖（overrides）。
 */
export interface TicketNotifyData {
  /** 通知标题（§4.2.11） */
  title: LangText
  /** 通知内容（正文/说明，§4.2.11） */
  text: LangText
  /** 跳转链接（点击横幅跳转目标页） */
  link?: string
  /** 图标语义名（Icon NAME_MAP；缺省回退 'ticket'，对应原型 🎫） */
  icon?: string
  /** 背景色 token 或值（CSS 颜色 / 渐变；缺省回退原型深蓝渐变） */
  background?: string
}

/** 模块数据按类型映射。 */
export interface HomeModuleDataMap {
  hero: HeroData
  quickNav: QuickNavData
  highlights: HighlightsData
  impact: ImpactData
  summitFormat: SummitFormatData
  guests: GuestsData
  media: MediaData
  sponsors: SponsorsData
  partners: PartnersData
  assistantFab: AssistantFabData
  ticketNotify: TicketNotifyData
}

/**
 * 单个首页模块。data 为基础配置；overrides[stage] 在对应阶段优先生效（浅覆盖）。
 * 用 T 泛型约束 type 与 data 一一对应（判别联合见 HomeModule）。
 */
export interface HomeModuleOf<T extends HomeModuleType> {
  type: T
  visible: boolean
  sortOrder: number
  data: HomeModuleDataMap[T]
  /** 阶段覆盖：仅覆盖 visible/data 的部分字段 */
  overrides?: Partial<
    Record<OperatingStage, { visible?: boolean; data?: Partial<HomeModuleDataMap[T]> }>
  >
}

/** 首页模块判别联合。 */
export type HomeModule =
  | HomeModuleOf<'hero'>
  | HomeModuleOf<'quickNav'>
  | HomeModuleOf<'highlights'>
  | HomeModuleOf<'impact'>
  | HomeModuleOf<'summitFormat'>
  | HomeModuleOf<'guests'>
  | HomeModuleOf<'media'>
  | HomeModuleOf<'sponsors'>
  | HomeModuleOf<'partners'>
  | HomeModuleOf<'assistantFab'>
  | HomeModuleOf<'ticketNotify'>

/** 底部导航项（固定 4 项：首页/日程/展商/我的，无中间悬浮门票入口）。 */
export interface BottomNavItem {
  key: 'home' | 'schedule' | 'exhibitor' | 'mine'
  label: LangText
  icon: string
  /** 日程 Tab 支持后台开关 */
  visible: boolean
}

/** 首页完整配置（GET /home/config 返回）。 */
export interface HomeConfig {
  /** 版本号（控制缓存失效） */
  version: string
  stage: OperatingStage
  lang: Lang
  modules: HomeModule[]
  bottomNav: BottomNavItem[]
}
