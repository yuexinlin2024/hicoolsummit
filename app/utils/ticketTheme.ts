/**
 * 票面主题色解析（US-041）。
 * 按持有票种后台配置（TicketType.themeColors）渲染票面颜色，【不写死】；
 * 未配置（或缺字段）回退到品牌默认主题（与 uni.scss / global.scss 的 --ticket-theme-* 默认值一致）。
 * 票卡经 CSS 变量消费（--ticket-accent / --ticket-text）+ 数据驱动渐变内联，SCSS 不出现裸色值。
 */
import type { TicketType } from '@/types'

/** 品牌默认主题（对齐 uni.scss：primary #4f46e5 / accent #2563eb）。 */
const DEFAULT_PRIMARY = '#4f46e5'
const DEFAULT_GRADIENT_FROM = '#4f46e5'
const DEFAULT_GRADIENT_TO = '#2563eb'
const DEFAULT_TEXT = '#ffffff'

export interface TicketTheme {
  /** 强调色（票号/地点/票种名/升级链接等）。 */
  primary: string
  gradientFrom: string
  gradientTo: string
  /** 票面文字色（顶部白字默认；票种可覆盖）。 */
  text: string
  /** 票面顶部 / 切换 chip 渐变。 */
  gradient: string
}

export function resolveTicketTheme(type: TicketType): TicketTheme {
  const tc = type.themeColors
  const primary = tc?.primary || DEFAULT_PRIMARY
  // gradient 优先用配置的起止色；仅配 primary 时以 primary 自成单色票面；皆无回退品牌渐变。
  const gradientFrom = tc?.gradient?.[0] || tc?.primary || DEFAULT_GRADIENT_FROM
  const gradientTo = tc?.gradient?.[1] || tc?.primary || DEFAULT_GRADIENT_TO
  const text = tc?.textColor || DEFAULT_TEXT
  return {
    primary,
    gradientFrom,
    gradientTo,
    text,
    gradient: `linear-gradient(135deg, ${gradientFrom} 0%, ${gradientTo} 100%)`,
  }
}
