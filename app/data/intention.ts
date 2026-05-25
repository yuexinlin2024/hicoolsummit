/**
 * 交流意向页（chat-detail · US-054）静态选择数据：交流目的选项。
 *
 * 同 invite.ts 口径——静态参考数据落 app/data/（非后端业务数据，不走 Mock 分流）。
 * 交流目的取自原型 chat-detail.html 的 select 4 选项（合作交流/问题请教/约见沟通/其他）。
 */
import type { IntentionType, LangText } from '@/types'

/** 交流目的稳定值（提交时落 IntentionParams.purpose，与语言无关）。 */
export type IntentionPurpose = 'cooperation' | 'consult' | 'meeting' | 'other'

export interface PurposeOption {
  value: IntentionPurpose
  label: LangText
}

/** 交流目的选项（1:1 原型 select：合作交流 / 问题请教 / 约见沟通 / 其他）。 */
export const PURPOSE_OPTIONS: PurposeOption[] = [
  { value: 'cooperation', label: { zh: '合作交流', en: 'Cooperation' } },
  { value: 'consult', label: { zh: '问题请教', en: 'Consultation' } },
  { value: 'meeting', label: { zh: '约见沟通', en: 'Meeting' } },
  { value: 'other', label: { zh: '其他', en: 'Other' } },
]

/** 默认交流目的（首项，与原型 select 默认选中一致）。 */
export const DEFAULT_PURPOSE: IntentionPurpose = 'cooperation'

/** 交流目的 value → 双语 label（查不到回退首项）。 */
export function purposeLabel(value: IntentionPurpose): LangText {
  return PURPOSE_OPTIONS.find((o) => o.value === value)?.label ?? PURPOSE_OPTIONS[0].label
}

/**
 * 交流目的 → 交流意向类型（IntentionParams.type）。
 * 原型仅有「交流目的」单选、无独立类型选择器，故 IntentionType 由此派生：
 * 合作交流 → cooperation，其余 → other（investment/media 在原型无入口，不臆造）。
 */
export function purposeToType(value: IntentionPurpose): IntentionType {
  return value === 'cooperation' ? 'cooperation' : 'other'
}
