import { createRouter, createWebHistory } from 'vue-router'
import { routes } from './routes'
import { getToken, getStoredPermissions } from '@/utils/storage'
import { naive } from '@/utils/naive'
import { i18n } from '@/i18n'
import type { AdminPermissions } from '@/types'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

/**
 * 路由守卫：
 * - 未登录访问受限页 → 跳登录（带 redirect）。
 * - 已登录访问登录页 → 回工作台。
 * - 路由级权限（meta.permission）：已登录但无该权限码 → 回工作台并提示（按权限范围控制可访问资源）。
 * 读本地持久化的 token/permissions（与请求层一致），避免守卫与 store/pinia 形成模块循环依赖。
 */
router.beforeEach((to) => {
  naive.loadingBar?.start()
  const loggedIn = !!getToken()
  const requiresAuth = to.meta.requiresAuth !== false

  if (requiresAuth && !loggedIn) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.name === 'login' && loggedIn) {
    return { name: 'dashboard' }
  }

  const permission = to.meta.permission
  if (requiresAuth && loggedIn && permission) {
    const perms = getStoredPermissions<AdminPermissions>()
    const allowed = (perms?.actionCodes ?? []).includes(permission)
    if (!allowed) {
      naive.message?.warning(i18n.global.t('common.noPermission'))
      return { name: 'dashboard' }
    }
  }
  return true
})

router.afterEach(() => {
  naive.loadingBar?.finish()
})

router.onError(() => {
  naive.loadingBar?.error()
})

export default router
