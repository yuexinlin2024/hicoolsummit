import { createSSRApp } from 'vue'
import App from './App.vue'
import { pinia } from '@/stores'
import { i18n } from '@/locale'

// uni-app(Vue3) 约定入口：导出 createApp 工厂，注入 Pinia 与 i18n。
export function createApp() {
  const app = createSSRApp(App)
  app.use(pinia)
  app.use(i18n)
  return { app }
}
