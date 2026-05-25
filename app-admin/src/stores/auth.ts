import { defineStore } from 'pinia'
import {
  getToken,
  setToken,
  clearAuth,
  getStoredUser,
  setStoredUser,
  getStoredPermissions,
  setStoredPermissions,
} from '@/utils/storage'
import type { AdminPermissions, AdminUser, LoginParams } from '@/types'
import * as authApi from '@/api/auth'

interface AuthState {
  token: string
  user: AdminUser | null
  permissions: AdminPermissions | null
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    token: getToken(),
    user: getStoredUser<AdminUser>(),
    permissions: getStoredPermissions<AdminPermissions>(),
  }),
  getters: {
    isLoggedIn: (state): boolean => !!state.token,
    /** 运营角色码（super_admin/operator/viewer）。 */
    role: (state): string => state.permissions?.role ?? '',
    /** 运营角色显示名（后端按语言取值的兜底）。 */
    roleLabel: (state): string => state.permissions?.roleLabel ?? '',
    /** 可见菜单码列表。 */
    menuCodes: (state): string[] => state.permissions?.menus.map((m) => m.code) ?? [],
    /** 可用「菜单.操作」全限定码列表。 */
    actionCodes: (state): string[] => state.permissions?.actionCodes ?? [],
    /** 菜单级可见：是否拥有该菜单。 */
    hasMenu:
      (state) =>
      (code: string): boolean =>
        (state.permissions?.menus ?? []).some((m) => m.code === code),
    /** 按钮级可用：是否拥有「菜单.操作」全限定码（如 ticket.save）。 */
    canAction:
      (state) =>
      (code: string): boolean =>
        (state.permissions?.actionCodes ?? []).includes(code),
  },
  actions: {
    async login(params: LoginParams): Promise<void> {
      const result = await authApi.login(params)
      this.applyAuth(result.token, result.admin, result.permissions)
    },
    /** 刷新页面后用本地 token 回填最新会话（账号 + 权限范围）。 */
    async fetchSession(): Promise<void> {
      if (!this.token) return
      const session = await authApi.getSession()
      this.user = session.admin
      this.permissions = session.permissions
      setStoredUser(session.admin)
      setStoredPermissions(session.permissions)
    },
    applyAuth(token: string, user: AdminUser, permissions: AdminPermissions): void {
      this.token = token
      this.user = user
      this.permissions = permissions
      setToken(token)
      setStoredUser(user)
      setStoredPermissions(permissions)
    },
    /** 退出登录：令牌为无状态自包含串，前端清态即可（清 token/user/permissions）。 */
    logout(): void {
      this.token = ''
      this.user = null
      this.permissions = null
      clearAuth()
    },
  },
})
