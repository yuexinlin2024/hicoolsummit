/// <reference types="vite/client" />
/// <reference types="@dcloudio/types" />

interface ImportMetaEnv {
  /** 是否在服务层启用 Mock 分流（'true' / 'false'）；详见 docs/frontend-mock-strategy.md */
  readonly VITE_USE_MOCK: string
  /** 真实后端 API 基址（VITE_USE_MOCK=false 时生效） */
  readonly VITE_API_BASE_URL: string
  /** 运行环境标识：development / test / production */
  readonly VITE_APP_ENV: string
  /** Mock 场景（US-115，仅 VITE_USE_MOCK=true 生效）：normal / empty / error；缺省按 normal */
  readonly VITE_MOCK_SCENARIO?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}

declare module '*.vue' {
  import type { DefineComponent } from 'vue'
  const component: DefineComponent<Record<string, unknown>, Record<string, unknown>, unknown>
  export default component
}
