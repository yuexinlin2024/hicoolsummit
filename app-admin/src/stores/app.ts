import { defineStore } from 'pinia'
import { getStoredLocale, setStoredLocale } from '@/utils/storage'
import { setI18nLocale, type Locale } from '@/i18n'

interface AppState {
  /** 左侧菜单折叠态 */
  sidebarCollapsed: boolean
  /** 当前语言 */
  locale: Locale
}

export const useAppStore = defineStore('app', {
  state: (): AppState => ({
    sidebarCollapsed: false,
    locale: getStoredLocale(),
  }),
  actions: {
    toggleSidebar(): void {
      this.sidebarCollapsed = !this.sidebarCollapsed
    },
    setSidebarCollapsed(collapsed: boolean): void {
      this.sidebarCollapsed = collapsed
    },
    setLocale(locale: Locale): void {
      this.locale = locale
      setStoredLocale(locale)
      setI18nLocale(locale)
    },
  },
})
