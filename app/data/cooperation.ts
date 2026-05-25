/**
 * 成为展商申请表单的静态参考选项（US-066）。
 *
 * 「意向展位面积」单选 + 「业务方向」下拉 的可选集合 —— 静态参考数据
 * （非后端业务数据），故落 data/ 而非 services/+mock（无需走 Mock 分流；
 * 同 invite.ts / countries.ts / legal.ts 口径）。
 *
 * 取值 1:1 还原 exhibitor.html 的 .radio-group（6m²/12m²/光地）与
 * 业务方向 <select> 选项；文案用 {zh,en}，页面经 pickText 取当前语言。
 */
import type { LangText } from '@/types'

/** 通用「值 + 多语言标签」选项。 */
export interface CoopSelectOption {
  value: string
  label: LangText
}

/** 意向展位面积（单选，原型 .radio-group 三项；默认选中 6m2）。 */
export const BOOTH_AREA_OPTIONS: CoopSelectOption[] = [
  { value: '6m2', label: { zh: '6m² 标准展位（12,000元）', en: '6m² Standard Booth (¥12,000)' } },
  { value: '12m2', label: { zh: '12m² 标准展位（20,000元）', en: '12m² Standard Booth (¥20,000)' } },
  { value: 'open', label: { zh: '光地（面议）', en: 'Raw Space (Negotiable)' } },
]

/** 默认选中展位面积（与原型默认 .selected 一致）。 */
export const DEFAULT_BOOTH_AREA = '6m2'

/** 业务方向（下拉，原型 <select> 选项）。 */
export const BIZ_DIRECTION_OPTIONS: CoopSelectOption[] = [
  { value: 'ai', label: { zh: '人工智能 / AI', en: 'Artificial Intelligence / AI' } },
  { value: 'hardware', label: { zh: '硬件 / 智能设备', en: 'Hardware / Smart Devices' } },
  { value: 'biotech', label: { zh: '生物医疗', en: 'Biotech & Healthcare' } },
  { value: 'fintech', label: { zh: '金融科技', en: 'Fintech' } },
  { value: 'cleantech', label: { zh: '新能源 / 清洁技术', en: 'New Energy / Cleantech' } },
  { value: 'edu', label: { zh: '教育科技', en: 'Edtech' } },
  { value: 'other', label: { zh: '其他', en: 'Other' } },
]

/**
 * 活动规模（新产品申请，product.html 横向单选 .radio-chip-row 三项；默认选中 0-50）。
 * 静态参考选项，同 BOOTH_AREA_OPTIONS 落 data/（US-067）。
 */
export const PRODUCT_SCALE_OPTIONS: CoopSelectOption[] = [
  { value: '0-50', label: { zh: '0-50人', en: '0-50 people' } },
  { value: '50-100', label: { zh: '50-100人', en: '50-100 people' } },
  { value: '100+', label: { zh: '100人以上', en: '100+ people' } },
]

/** 默认选中活动规模（与原型默认 .selected 一致）。 */
export const DEFAULT_PRODUCT_SCALE = '0-50'

/** 按值查标签（找不到回退原始值，避免渲染空白）。 */
function labelOf(options: CoopSelectOption[], value: string): LangText {
  return options.find((o) => o.value === value)?.label ?? { zh: value }
}

export const boothAreaLabel = (value: string): LangText => labelOf(BOOTH_AREA_OPTIONS, value)
export const bizDirectionLabel = (value: string): LangText => labelOf(BIZ_DIRECTION_OPTIONS, value)
export const productScaleLabel = (value: string): LangText => labelOf(PRODUCT_SCALE_OPTIONS, value)
