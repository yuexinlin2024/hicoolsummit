/**
 * 统一请求封装（uni.request）—— 见 docs/frontend-mock-strategy.md。
 *
 * 机制：在【服务层】按 VITE_USE_MOCK 分流，不在网络层拦截（MSW/vite-plugin-mock 多端不可靠）。
 *  - VITE_USE_MOCK=true 且传入 mock()：延迟 150–400ms 后返回本地 fixture（可在 mock 内 throw 模拟错误）。
 *  - VITE_USE_MOCK=false：走真实接口，统一注入 baseURL/token、解封装 {ret,data,msg}、错误抛出。
 * 翻开关即切真后端，service 与页面签名不变。
 */

const USE_MOCK = import.meta.env.VITE_USE_MOCK === 'true'
const BASE_URL = import.meta.env.VITE_API_BASE_URL || ''
const TOKEN_KEY = 'token'

/** 后端统一响应封装。ret=0/200 视为成功。 */
export interface ApiEnvelope<T> {
  ret: number
  data: T
  msg: string
}

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

export interface HttpOptions<T> {
  url: string
  method?: HttpMethod
  data?: Record<string, unknown>
  header?: Record<string, string>
  /** 是否显示全局 loading（默认 false，列表/详情应优先用骨架屏） */
  loading?: boolean
  /** 服务层 mock：仅在 USE_MOCK=true 时调用 */
  mock?: () => Promise<T> | T
}

/** 业务错误：携带 ret 码，便于上层区分处理。 */
export class ApiError extends Error {
  ret: number
  constructor(message: string, ret = -1) {
    super(message)
    this.name = 'ApiError'
    this.ret = ret
  }
}

function delay(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

function getToken(): string {
  try {
    return (uni.getStorageSync(TOKEN_KEY) as string) || ''
  } catch {
    return ''
  }
}

function uniRequest<R>(options: UniApp.RequestOptions): Promise<UniApp.RequestSuccessCallbackResult> {
  return new Promise((resolve, reject) => {
    uni.request({
      ...options,
      success: (res) => resolve(res),
      fail: (err) => reject(new ApiError(err?.errMsg || '网络异常，请稍后重试')),
    })
  })
}

export async function http<T>(opts: HttpOptions<T>): Promise<T> {
  if (opts.loading) uni.showLoading({ title: '加载中', mask: true })
  try {
    if (USE_MOCK && opts.mock) {
      await delay(150 + Math.random() * 250)
      return await opts.mock()
    }

    const token = getToken()
    const res = await uniRequest({
      url: BASE_URL + opts.url,
      method: opts.method || 'GET',
      data: opts.data,
      header: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...opts.header,
      },
    })

    if (res.statusCode < 200 || res.statusCode >= 300) {
      throw new ApiError(`请求失败(${res.statusCode})`, res.statusCode)
    }

    const raw = res.data as unknown
    if (raw && typeof raw === 'object' && 'ret' in raw) {
      const env = raw as ApiEnvelope<T>
      if (env.ret !== 0 && env.ret !== 200) {
        throw new ApiError(env.msg || '请求失败', env.ret)
      }
      return env.data
    }
    return raw as T
  } finally {
    if (opts.loading) uni.hideLoading()
  }
}
