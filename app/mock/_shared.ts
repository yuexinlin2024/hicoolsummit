/**
 * Mock 公共小工具。延迟由 utils/request.ts 统一注入（150-400ms），此处只管数据与错误模拟。
 * US-115 基于这些 helper 在主链路 fixtures 覆盖边界态（空/错/超长/多状态组合）。
 */
import { ApiError } from '@/utils/request'

/**
 * Mock 场景（US-115）：用于 dev 预览同一接口的不同边界态，不改 service/页面签名。
 * 由环境变量 VITE_MOCK_SCENARIO 控制；缺省/未知值一律按 normal 处理。
 *  - normal：内联覆盖大部分边界态（超长/中英混排、可选字段缺失、多票多色、三层状态组合）。
 *  - empty ：主链路返回空列表/空模块，演示 EmptyState。
 *  - error ：主链路接口抛错，演示 ErrorState + 重试。
 * 切换方式（dev 预览）：在 app/.env.development 改 VITE_MOCK_SCENARIO，或
 *   `cross-env VITE_MOCK_SCENARIO=empty npm run dev:h5`。
 */
export type MockScenario = 'normal' | 'empty' | 'error'

/** 读取当前 mock 场景；未知/缺省回退 normal。 */
export function getMockScenario(): MockScenario {
  const raw = import.meta.env.VITE_MOCK_SCENARIO
  return raw === 'empty' || raw === 'error' ? raw : 'normal'
}

/** 是否处于指定场景，供 mock 内分流空态/正常态。 */
export function isScenario(scenario: MockScenario): boolean {
  return getMockScenario() === scenario
}

/** error 场景下抛业务错误，演示错误态 + 重试（放在主链路 read mock 顶部调用）。 */
export function failIfErrorScenario(message = '加载失败，请稍后重试', ret = -1): void {
  if (getMockScenario() === 'error') {
    throw new ApiError(message, ret)
  }
}

/** 按概率抛出业务错误，用于在 mock 内模拟接口失败 → 验证错误态 + 重试。 */
export function maybeFail(probability = 0, message = '网络繁忙，请稍后重试', ret = -1): void {
  if (probability > 0 && Math.random() < probability) {
    throw new ApiError(message, ret)
  }
}

/** 固定抛错（用于让某个接口必然失败以演示错误态）。 */
export function alwaysFail(message = '加载失败', ret = -1): never {
  throw new ApiError(message, ret)
}

/** 深拷贝返回，避免 mock fixture 被消费方意外 mutate（保持 fixture immutable）。 */
export function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/**
 * 占位图工具（US-115 AC#3）：H5 dev 直接用远程占位 URL；
 * ⚠️ 微信小程序需把该域名加入「downloadFile/request 合法域名」白名单，或改用本地 static/ 资源。
 */
export function placeholderImage(seed: string, w = 750, h = 360): string {
  return `https://picsum.photos/seed/${seed}/${w}/${h}`
}
