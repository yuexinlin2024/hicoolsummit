/** 本地持久化（localStorage）：token / 当前用户 / 权限范围 / 语言。请求层与 store 共用同一套键。 */
const TOKEN_KEY = 'hc_admin_token'
const USER_KEY = 'hc_admin_user'
const PERMS_KEY = 'hc_admin_perms'
const LOCALE_KEY = 'hc_admin_locale'

export function getToken(): string {
  return localStorage.getItem(TOKEN_KEY) || ''
}

export function setToken(token: string): void {
  localStorage.setItem(TOKEN_KEY, token)
}

export function getStoredUser<T>(): T | null {
  const raw = localStorage.getItem(USER_KEY)
  if (!raw) return null
  try {
    return JSON.parse(raw) as T
  } catch {
    return null
  }
}

export function setStoredUser(user: unknown): void {
  localStorage.setItem(USER_KEY, JSON.stringify(user))
}

export function getStoredPermissions<T>(): T | null {
  const raw = localStorage.getItem(PERMS_KEY)
  if (!raw) return null
  try {
    return JSON.parse(raw) as T
  } catch {
    return null
  }
}

export function setStoredPermissions(perms: unknown): void {
  localStorage.setItem(PERMS_KEY, JSON.stringify(perms))
}

export function clearAuth(): void {
  localStorage.removeItem(TOKEN_KEY)
  localStorage.removeItem(USER_KEY)
  localStorage.removeItem(PERMS_KEY)
}

export function getStoredLocale(): 'zh' | 'en' {
  return localStorage.getItem(LOCALE_KEY) === 'en' ? 'en' : 'zh'
}

export function setStoredLocale(locale: 'zh' | 'en'): void {
  localStorage.setItem(LOCALE_KEY, locale)
}
