import type { RouteRecordRaw } from 'vue-router'
import { ADMIN_MENUS, type AdminMenuCode } from '@/config/admin-menus'

type ComponentLoader = RouteRecordRaw['component']

/**
 * 已落地真实页面的菜单码 → 组件加载器。未登记的码回退占位页（ModulePlaceholderView）。
 * 后续 admin 各页面 story（US-085~099）实现后，在此登记对应码即可，菜单 / 守卫 / 面包屑无需改动。
 */
const MODULE_COMPONENTS: Partial<Record<AdminMenuCode, ComponentLoader>> = {
  cms: () => import('@/views/cms/CmsView.vue'),
  activity: () => import('@/views/activity/ActivityView.vue'),
  ticket: () => import('@/views/ticket/TicketView.vue'),
  exhibitor: () => import('@/views/exhibitor/ExhibitorView.vue'),
  cooperation: () => import('@/views/cooperation/CooperationView.vue'),
  social: () => import('@/views/social/SocialView.vue'),
  invite: () => import('@/views/invite/InviteView.vue'),
  notify: () => import('@/views/notify/NotifyView.vue'),
  venue: () => import('@/views/venue/VenueView.vue'),
  stats: () => import('@/views/stats/StatsView.vue'),
}

/**
 * 业务模块路由：由菜单注册表生成，每个菜单码对应一个路由（name=码）。
 * meta.permission=「码.view」由路由守卫做访问级权限校验。
 */
const moduleChildren: RouteRecordRaw[] = ADMIN_MENUS.map((menu) => ({
  path: menu.code,
  name: menu.code,
  component: MODULE_COMPONENTS[menu.code] ?? (() => import('@/views/ModulePlaceholderView.vue')),
  meta: {
    requiresAuth: true,
    titleKey: menu.labelKey,
    menu: true,
    menuKey: menu.labelKey,
    permission: `${menu.code}.view`,
  },
}))

/**
 * 路由表。业务页面挂在 DefaultLayout 子路由下；登录页 / 404 为独立顶层、requiresAuth=false。
 */
export const routes: RouteRecordRaw[] = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false, titleKey: 'login.title' },
  },
  {
    path: '/',
    component: () => import('@/layouts/DefaultLayout.vue'),
    redirect: '/dashboard',
    children: [
      {
        path: 'dashboard',
        name: 'dashboard',
        component: () => import('@/views/DashboardView.vue'),
        meta: {
          requiresAuth: true,
          titleKey: 'menu.dashboard',
          menu: true,
          menuKey: 'menu.dashboard',
        },
      },
      ...moduleChildren,
    ],
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { requiresAuth: false },
  },
]
