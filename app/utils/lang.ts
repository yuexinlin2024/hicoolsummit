/**
 * 多语言取值工具。可翻译字段统一存 {zh,en}，取值 field[lang] || field.zh || ''。
 * 集中封装避免各页重复实现回退逻辑（见 Codebase Patterns「多语言」）。
 */
import type { Lang, LangText } from '@/types/common'

/** 从 LangText 取当前语言文案，缺失回退中文，再回退空串。 */
export function pickText(text: LangText | undefined | null, lang: Lang): string {
  if (!text) return ''
  return text[lang] || text.zh || ''
}
