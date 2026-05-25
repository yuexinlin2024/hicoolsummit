/// <reference types="vite/client" />
/// <reference types="unplugin-icons/types/vue" />

interface ImportMetaEnv {
  /** 是否在 api 层启用 Mock 分流（'true' / 'false'）；翻 false 即接真后端，api/页面签名不变 */
  readonly VITE_USE_MOCK: string
  /** 真实后端 API 基址（VITE_USE_MOCK=false 时生效） */
  readonly VITE_API_BASE_URL: string
  /** 运行环境标识：development / test / production */
  readonly VITE_APP_ENV: string
  /** 后台标题（登录页 / 浏览器标签 / 顶栏） */
  readonly VITE_APP_TITLE: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}

declare module '*.vue' {
  import type { DefineComponent } from 'vue'
  const component: DefineComponent<Record<string, unknown>, Record<string, unknown>, unknown>
  export default component
}
