/**
 * 观众邀请配置项静态参考数据（US-046）。
 * 页面类型 / 页面语种 / 跳转页面 的可选集合 —— 是静态参考数据（非后端业务数据），
 * 故落 data/ 而非 services/+mock（无需走 Mock 分流；同 countries.ts / legal.ts 口径）。
 *
 * 取值与契约对齐：
 * - 页面类型 InvitePageType = 'en_page' | 'mp' | 'h5'（AC：英文页/小程序/H5）。
 *   注：原型 audience-invite.html 选项写「APP」，但 AC 与 invite 契约（InvitePageType）
 *   均为「英文页」，按「业务规则看 PRD/AC、布局交互看原型」取契约值（有意取舍）。
 * - 页面语种 Lang = 'zh' | 'en'（AC：zh/en）。
 *   注：原型另有「中英双语」，但 Lang 契约仅 zh/en，AC 亦明确 (zh/en)，故不提供（有意取舍）。
 * - 跳转页面为应用内路由，取原型 4 项（报名/活动首页/日程/展商）映射到既有页面路由。
 *
 * 文案用 {zh,en}，页面经 pickText 取当前语言。
 */
import type { InvitePageType, Lang, LangText } from '@/types'

/** 通用「值 + 多语言标签」选项。 */
export interface InviteSelectOption {
  value: string
  label: LangText
}

/** 页面类型选项（value 为 InvitePageType）。 */
export const PAGE_TYPE_OPTIONS: InviteSelectOption[] = [
  { value: 'en_page', label: { zh: '英文页', en: 'English Page' } },
  { value: 'mp', label: { zh: '小程序', en: 'Mini Program' } },
  { value: 'h5', label: { zh: 'H5', en: 'H5' } },
]

/** 页面语种选项（value 为 Lang）。 */
export const LANG_OPTIONS: InviteSelectOption[] = [
  { value: 'zh', label: { zh: '中文', en: 'Chinese' } },
  { value: 'en', label: { zh: 'English', en: 'English' } },
]

/** 跳转页面选项（value 为应用内路由）。 */
export const TARGET_PAGE_OPTIONS: InviteSelectOption[] = [
  { value: '/pages/ticket/ticket', label: { zh: '报名页面', en: 'Registration' } },
  { value: '/pages/index/index', label: { zh: '活动首页', en: 'Home' } },
  { value: '/pages/schedule/schedule', label: { zh: '日程页面', en: 'Schedule' } },
  { value: '/pages/exhibitor/exhibitor', label: { zh: '展商页面', en: 'Exhibitors' } },
]

/** 默认参数（与原型默认选中一致：H5 / 中文 / 报名页面）。 */
export const DEFAULT_PAGE_TYPE: InvitePageType = 'h5'
export const DEFAULT_LANG: Lang = 'zh'
export const DEFAULT_TARGET_PAGE = '/pages/ticket/ticket'

/** 按值查标签（找不到回退原始值，避免渲染空白）。 */
function labelOf(options: InviteSelectOption[], value: string): LangText {
  return options.find((o) => o.value === value)?.label ?? { zh: value }
}

export const pageTypeLabel = (value: string): LangText => labelOf(PAGE_TYPE_OPTIONS, value)
export const langLabel = (value: string): LangText => labelOf(LANG_OPTIONS, value)
export const targetPageLabel = (value: string): LangText => labelOf(TARGET_PAGE_OPTIONS, value)
