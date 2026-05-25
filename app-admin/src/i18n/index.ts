/** vue-i18n（composition / legacy:false）。locale 由 app store 统一驱动并持久化。 */
import { createI18n } from 'vue-i18n'
import zh from './locales/zh'
import en from './locales/en'
import { getStoredLocale } from '@/utils/storage'

export type Locale = 'zh' | 'en'

export const i18n = createI18n({
  legacy: false,
  locale: getStoredLocale(),
  fallbackLocale: 'zh',
  messages: { zh, en },
})

/** 在组件外（store/router）切换语言时同步 vue-i18n 全局 locale。 */
export function setI18nLocale(locale: Locale): void {
  i18n.global.locale.value = locale
}
