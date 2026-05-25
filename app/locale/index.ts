import { createI18n } from 'vue-i18n'
import zh from './zh'
import en from './en'

export type AppLocale = 'zh' | 'en'

const STORAGE_KEY = 'app_locale'

/** 取值优先级：本地存储 > 系统语言 > 中文兜底。 */
function resolveInitialLocale(): AppLocale {
  try {
    const saved = uni.getStorageSync(STORAGE_KEY) as string
    if (saved === 'zh' || saved === 'en') return saved
    const sys = uni.getLocale ? uni.getLocale() : 'zh-Hans'
    return sys && sys.startsWith('en') ? 'en' : 'zh'
  } catch {
    return 'zh'
  }
}

export const i18n = createI18n({
  legacy: false,
  globalInjection: true,
  locale: resolveInitialLocale(),
  fallbackLocale: 'zh',
  messages: { zh, en },
})

/** 切换语言并持久化；同步 uni 多端语言环境。 */
export function setLocale(locale: AppLocale): void {
  i18n.global.locale.value = locale
  try {
    uni.setStorageSync(STORAGE_KEY, locale)
    if (uni.setLocale) uni.setLocale(locale === 'en' ? 'en' : 'zh-Hans')
  } catch {
    /* 存储失败不阻塞切换 */
  }
}

export function getLocale(): AppLocale {
  return i18n.global.locale.value as AppLocale
}
