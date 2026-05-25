/**
 * HICOOL 2026 · 多端 Logo 缩放比例选取（US-028）
 *
 * 荣誉赞助 / 合作伙伴 Logo 墙支持移动端 / 小程序端 / PC 端独立缩放比例
 * （AC#2「支持移动端/小程序端/PC 端独立 Logo 缩放比例」，对应原始 PRD §4.2.8/§4.2.9）。
 * 按运行端选取 LogoScale 的对应比例：
 *   - 微信小程序（MP-WEIXIN）→ scale.mp
 *   - H5 / App：窗口宽 > 430px（PC / 宽屏，与 uni.scss 根容器封顶一致）→ scale.pc，否则 → scale.mobile
 * 任一比例缺省时回退 1（不缩放）。
 *
 * 注意：vue-tsc 不处理条件编译注释（会视所有分支为可达），故用【赋值】而非条件块内 return，
 * 避免 "unreachable code" 误判（沿用 US-020 country-select 条件编译教训）。
 */
import type { LogoScale } from '@/types'

/** 宽屏阈值（与 uni.scss 的 430px 根容器封顶一致）。 */
const WIDE_SCREEN_PX = 430

export function pickLogoScale(scale: LogoScale | undefined, windowWidth: number): number {
  if (!scale) return 1
  let value: number | undefined
  // #ifdef MP-WEIXIN
  value = scale.mp
  // #endif
  // #ifndef MP-WEIXIN
  value = windowWidth > WIDE_SCREEN_PX ? scale.pc : scale.mobile
  // #endif
  return value ?? 1
}
