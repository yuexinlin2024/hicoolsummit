/**
 * Naive UI 全局 API 注册表：让请求层 / 路由守卫等【组件外】上下文也能调 message/dialog/notification/loadingBar。
 * 真实实例在 App.vue 的 <NaiveProvider> 内由 NaiveRegister 注入（见 components/NaiveRegister.vue），
 * 避免 createDiscreteApi 产生与组件内不同的第二套实例。未注入前以可选链安全降级（不抛）。
 */
import type { DialogApi, LoadingBarApi, MessageApi, NotificationApi } from 'naive-ui'

interface NaiveRegistry {
  message: MessageApi | null
  dialog: DialogApi | null
  notification: NotificationApi | null
  loadingBar: LoadingBarApi | null
}

export const naive: NaiveRegistry = {
  message: null,
  dialog: null,
  notification: null,
  loadingBar: null,
}

export function registerNaiveApis(apis: {
  message: MessageApi
  dialog: DialogApi
  notification: NotificationApi
  loadingBar: LoadingBarApi
}): void {
  naive.message = apis.message
  naive.dialog = apis.dialog
  naive.notification = apis.notification
  naive.loadingBar = apis.loadingBar
}
