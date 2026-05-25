/**
 * 展商分类静态参考数据（US-060）。
 * 分类筛选 chips 的可选集合 —— 静态参考数据（非后端业务数据），
 * 故落 data/ 而非 services/+mock（无需走 Mock 分流；同 invite.ts / countries.ts 口径）。
 *
 * value 与契约 ExhibitorCategory 对齐（startup/investor/leading/government/university）。
 * 原型 exhibitor-list.html 分类：全部 / 初创公司 / 投资机构 / 头部企业 / 政府机构 / 高校科研。
 * 文案用 {zh,en}，页面经 pickText 取当前语言。
 */
import type { ExhibitorCategory, LangText } from '@/types'

/** 「全部」筛选哨兵值（区别于具体分类编码）。 */
export const EXHIBITOR_ALL = 'all'

/** 分类选项（value 为 ExhibitorCategory）。 */
export interface ExhibitorCategoryOption {
  value: ExhibitorCategory
  label: LangText
}

export const EXHIBITOR_CATEGORY_OPTIONS: ExhibitorCategoryOption[] = [
  { value: 'startup', label: { zh: '初创公司', en: 'Startup' } },
  { value: 'investor', label: { zh: '投资机构', en: 'Investor' } },
  { value: 'leading', label: { zh: '头部企业', en: 'Leading Enterprise' } },
  { value: 'government', label: { zh: '政府机构', en: 'Government' } },
  { value: 'university', label: { zh: '高校科研', en: 'University' } },
]

/** 按分类编码查标签（找不到回退编码本身，避免渲染空白）。 */
export function categoryLabel(value: ExhibitorCategory): LangText {
  return EXHIBITOR_CATEGORY_OPTIONS.find((o) => o.value === value)?.label ?? { zh: value }
}
