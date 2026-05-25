/**
 * 统一请求层（fetch）。
 * - token 注入：Authorization: Bearer <token>。
 * - 401：清登录态 + 跳登录页（带 redirect），不弹重复错误。
 * - 错误：默认经 naive.message 提示（silent=true 可静默，由调用方自行处理）。
 * - Mock 分流：VITE_USE_MOCK=true 且传 mock() 时返回本地 fixture（150–350ms 延迟）；翻 false 即走真实接口，签名不变。
 * 后端统一响应封装 {ret,data,msg}，ret=0/200 视为成功（与 app/ 一致）。
 */
import { getToken, clearAuth } from './storage'
import { naive } from './naive'
import router from '@/router'
import { i18n } from '@/i18n'

/** 组件外取 i18n 文案（错误提示随当前语言切换）。 */
const t = (key: string, named?: Record<string, unknown>): string => i18n.global.t(key, named ?? {})

const USE_MOCK = import.meta.env.VITE_USE_MOCK === 'true'
const BASE_URL = import.meta.env.VITE_API_BASE_URL || ''

export interface ApiEnvelope<T> {
  ret: number
  data: T
  msg: string
}

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

export interface HttpOptions<T> {
  url: string
  method?: HttpMethod
  /** 请求体（非 GET） */
  data?: Record<string, unknown>
  /** 查询串（拼到 URL） */
  params?: Record<string, unknown>
  header?: Record<string, string>
  /** 顶部 loadingBar（默认 false） */
  loading?: boolean
  /** 静默：不自动弹错误 message（默认 false） */
  silent?: boolean
  /** 服务层 mock：仅 VITE_USE_MOCK=true 时调用 */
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

function toQuery(params?: Record<string, unknown>): string {
  if (!params) return ''
  const sp = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null) sp.append(key, String(value))
  })
  const str = sp.toString()
  return str ? `?${str}` : ''
}

function handle401(): void {
  clearAuth()
  const current = router.currentRoute.value
  if (current.name !== 'login') {
    void router.replace({ name: 'login', query: { redirect: current.fullPath } })
    naive.message?.warning(t('common.sessionExpired'))
  }
}

export async function http<T>(opts: HttpOptions<T>): Promise<T> {
  const { loading = false, silent = false } = opts
  if (loading) naive.loadingBar?.start()
  try {
    if (USE_MOCK && opts.mock) {
      await delay(150 + Math.random() * 200)
      const data = await opts.mock()
      if (loading) naive.loadingBar?.finish()
      return data
    }

    const token = getToken()
    const method = opts.method || 'GET'
    const res = await fetch(BASE_URL + opts.url + toQuery(opts.params), {
      method,
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...opts.header,
      },
      body: method !== 'GET' && opts.data ? JSON.stringify(opts.data) : undefined,
    })

    if (res.status === 401) {
      handle401()
      throw new ApiError(t('common.sessionExpired'), 401)
    }
    if (!res.ok) {
      throw new ApiError(t('common.requestFailedStatus', { status: res.status }), res.status)
    }

    const raw = (await res.json()) as unknown
    if (loading) naive.loadingBar?.finish()

    if (raw && typeof raw === 'object' && 'ret' in raw) {
      const env = raw as ApiEnvelope<T>
      if (env.ret !== 0 && env.ret !== 200) {
        throw new ApiError(env.msg || t('common.requestFailed'), env.ret)
      }
      return env.data
    }
    return raw as T
  } catch (error: unknown) {
    if (loading) naive.loadingBar?.error()
    const apiError =
      error instanceof ApiError
        ? error
        : new ApiError(error instanceof Error ? error.message : t('common.networkError'))
    if (!silent && apiError.ret !== 401) naive.message?.error(apiError.message)
    throw apiError
  }
}
