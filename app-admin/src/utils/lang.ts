import type { LangText } from '@/types'
import type { Locale } from '@/i18n'

/** 取多语言字段：当前语言 → 中文 → 空串（与后端 Lang::pick / app 端 pickText 对齐）。 */
export function pickText(field: LangText | undefined | null, locale: Locale): string {
  if (!field) return ''
  return field[locale] || field.zh || field.en || ''
}

/** 构造空的双语对象（BilingualInput 初值）。 */
export function emptyLangText(): LangText {
  return { zh: '', en: '' }
}
