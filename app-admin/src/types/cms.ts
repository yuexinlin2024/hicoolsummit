/**
 * CMS 域契约（后台 · 首页配置）。
 * 字段镜像 app/ 端 C 侧 types/cms.ts 的 HomeConfig（运营阶段 + 各内容模块），
 * 保证后台录入的数据形态与前台消费契约一致；翻 VITE_USE_MOCK=false 接真后端时签名不变。
 * US-084：阶段 / Hero / 快捷入口；US-085：亮点 / 影响力 / 活动 Tab / 嘉宾 / 媒体 /
 *   荣誉赞助 / 合作伙伴 / AI 浮球 / 领票通知横幅 / 底部导航（基础配置 + 阶段覆盖）。
 */
import type { LangText } from './common'

/** 运营阶段：宣传 / 招募 / 冲刺（命名区别于活动域的「分舞台」）。 */
export type OperatingStage = 'promotion' | 'recruitment' | 'sprint'

/** 当前生效的运营阶段配置（驱动首页三阶段渲染）。 */
export interface StageConfig {
  /** 当前阶段 */
  stage: OperatingStage
  /** 生效时间（'yyyy-MM-dd HH:mm:ss'，空串=立即生效） */
  effectiveAt: string
  /** 运营备注（内部说明，非前台展示） */
  remark: string
}

/** Hero CTA 按钮（宣传期可展示）。 */
export interface HeroCta {
  text: LangText
  link: string
  visible: boolean
}

/** Hero 头图模块数据（与 C 侧 HeroData 对位）。 */
export interface HeroData {
  /** 富文本主内容（允许 HTML 富文本片段） */
  title: LangText
  /** 副标题 / 英文标语（可选） */
  subtitle: LangText
  date: LangText
  location: LangText
  /** 背景：渐变 token / CSS 值或图片 URL */
  background: string
  /** 装饰图 URL（可空） */
  decorImage: string
  /** CTA 按钮（宣传期展示；visible=false 则不展示） */
  cta: HeroCta
}

/**
 * Hero 阶段覆盖（浅覆盖 visible / data 的部分字段）。
 * 与 C 侧 overrides[stage] = { visible?; data?: Partial<HeroData> } 对位：
 * 某阶段存在该键即「启用覆盖」，仅写入运营实际填写的字段。
 */
export interface HeroStageOverride {
  visible?: boolean
  data?: Partial<HeroData>
}

/** Hero 完整配置（基础配置 + 阶段覆盖）。 */
export interface HeroConfig {
  visible: boolean
  data: HeroData
  /** 阶段覆盖：键存在=该阶段启用覆盖。 */
  overrides: Partial<Record<OperatingStage, HeroStageOverride>>
}

/** 快捷入口项（每行最多 5 个、支持多行；按 sortOrder 升序、过滤 visible 渲染）。 */
export interface QuickNavItem {
  id: string
  /** 图标语义名（前台 Icon NAME_MAP，如 ticket/calendar/shop/map/gift） */
  icon: string
  label: LangText
  link: string
  sortOrder: number
  visible: boolean
}

/**
 * 通用首页模块配置（US-085）：基础配置 data + 阶段覆盖 overrides。
 * 与 C 侧 HomeModuleOf<T> 对位（type/sortOrder 由骨架固定，不在后台配置）：
 *   overrides[stage] = { visible?; data?: Partial<T> }，键存在=该阶段启用覆盖（浅覆盖）。
 */
export interface ModuleStageOverride<T> {
  visible?: boolean
  data?: Partial<T>
}
export interface ModuleConfig<T> {
  /** 模块显示开关（基础配置） */
  visible: boolean
  /** 基础配置数据 */
  data: T
  /** 阶段覆盖：键存在=该阶段启用覆盖。 */
  overrides: Partial<Record<OperatingStage, ModuleStageOverride<T>>>
}

/** 峰会亮点项（按 sortOrder 升序、过滤 visible 渲染）。 */
export interface HighlightItem {
  id: string
  title: LangText
  desc: LangText
  image: string
  sortOrder: number
  visible: boolean
}
export interface HighlightsData {
  items: HighlightItem[]
}
export type HighlightsConfig = ModuleConfig<HighlightsData>

/** 影响力数据卡（value 末尾单位由前台解析为小字）。 */
export interface ImpactStat {
  id: string
  value: string
  label: LangText
  sortOrder: number
  visible: boolean
}
/** 影响力赛道项（序号由展示位置生成）。 */
export interface ImpactTrack {
  id: string
  text: LangText
  sortOrder: number
  visible: boolean
}
export interface ImpactData {
  /** 简介文案（原型 .impact-note；可空则不展示该段）。 */
  note: LangText
  stats: ImpactStat[]
  tracks: ImpactTrack[]
}
export type ImpactConfig = ModuleConfig<ImpactData>

/** 峰会活动 Tab 内的条目。 */
export interface SummitFormatItem {
  id: string
  title: LangText
  sortOrder: number
  visible: boolean
}
/** 峰会活动 Tab（list / tags 两种展示）。 */
export interface SummitFormatTab {
  id: string
  name: LangText
  display: 'list' | 'tags'
  /** 引导说明（tags 面板的 .format-note；可空则不展示）。 */
  note: LangText
  items: SummitFormatItem[]
}
export interface SummitFormatData {
  tabs: SummitFormatTab[]
  /** 底部场馆导览图 + 跳转。 */
  venueMap: { image: string; link: string }
}
export type SummitFormatConfig = ModuleConfig<SummitFormatData>

/** 峰会嘉宾（9 宫格）。company / title 可空（仅展示姓名+头像）。 */
export interface GuestItem {
  id: string
  name: LangText
  avatar: string
  company: LangText
  title: LangText
  sortOrder: number
  visible: boolean
}
export interface GuestsData {
  items: GuestItem[]
}
export type GuestsConfig = ModuleConfig<GuestsData>

/** 媒体报道图卡（视频卡叠加播放浮层；image 空回退品牌渐变底）。 */
export interface MediaCard {
  id: string
  title: LangText
  image: string
  desc: LangText
  link: string
  /** 视频卡：叠加播放按钮浮层。 */
  video: boolean
  sortOrder: number
  visible: boolean
}
export interface MediaData {
  /** 传播数据组（3 列网格）。 */
  stats: ImpactStat[]
  cards: MediaCard[]
}
export type MediaConfig = ModuleConfig<MediaData>

/** 多端 Logo 缩放比例（荣誉赞助 / 合作伙伴）。 */
export interface LogoScale {
  mobile: number
  mp: number
  pc: number
}

/** 荣誉赞助 / 合作伙伴 Logo 项（Logo 空值时前台用 name 文字占位）。 */
export interface SponsorLogo {
  id: string
  name: LangText
  logo: string
  link: string
  sortOrder: number
  visible: boolean
}
export interface SponsorsData {
  logos: SponsorLogo[]
  scale: LogoScale
}
export type SponsorsConfig = ModuleConfig<SponsorsData>

/** 合作伙伴分组（§4.2.9）：分组名 + 伙伴列表；显示样式 row / grid-4。 */
export interface PartnerGroup {
  id: string
  groupName: LangText
  display: 'row' | 'grid-4'
  partners: SponsorLogo[]
  sortOrder: number
  visible: boolean
}
export interface PartnersData {
  groups: PartnerGroup[]
  scale: LogoScale
}
export type PartnersConfig = ModuleConfig<PartnersData>

/** AI 助手浮球。 */
export interface AssistantFabData {
  icon: string
  link: string
}
export type AssistantFabConfig = ModuleConfig<AssistantFabData>

/** 领票通知横幅（US-116）。 */
export interface TicketNotifyData {
  title: LangText
  text: LangText
  link: string
  /** 图标语义名（缺省回退 'ticket'）。 */
  icon: string
  /** 背景色 token / CSS 值或渐变。 */
  background: string
}
export type TicketNotifyConfig = ModuleConfig<TicketNotifyData>

/** 底部导航项（固定 4 项：首页/日程/展商/我的，无中间悬浮门票入口）。 */
export interface BottomNavItem {
  key: 'home' | 'schedule' | 'exhibitor' | 'mine'
  label: LangText
  icon: string
  /** 显隐开关（日程 Tab 支持后台开关）。 */
  visible: boolean
}

/** 保存返回：刷新后的配置版本号（控制前台缓存失效）。 */
export interface CmsSaveResult {
  version: string
}

/** CMS 元信息（当前版本号 + 当前阶段，供页头展示）。 */
export interface CmsMeta {
  version: string
  stage: OperatingStage
}
