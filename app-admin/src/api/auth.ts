/**
 * 鉴权 api（后台）。页面/store 只调这些函数；翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 * 真实端点对接后端 admin 登录 RBAC（US-082）：
 *  - login   ：POST /admin/login   → {token, admin, permissions}
 *  - session ：GET  /admin/session → {admin, permissions}（刷新 / 守卫重建权限用）
 * 退出登录为纯前端清态（令牌是无状态自包含串，后端无需感知），不在此发请求。
 */
import { http } from '@/utils/request'
import type { AdminPermissions, AdminUser, LoginParams, LoginResult, SessionResult } from '@/types'
import { ADMIN_MENUS, MENU_ACTIONS, qualify } from '@/config/admin-menus'

/** 操作 {zh} 标签（mock 用，前端展示走 i18n，故仅作占位兜底）。 */
const ACTION_LABELS: Record<string, string> = {
  view: '查看',
  save: '保存',
  delete: '删除',
  audit: '审核',
  sync: '同步',
  bind: '绑定',
  assign: '分配',
  handle: '处理',
  relate: '账号关联',
  export: '导出',
  send: '发送',
  manage: '管理',
}

/** super_admin 全量权限（mock）：所有菜单 + 所有按钮，模拟后端 scope.toApi。 */
function fullPermissions(): AdminPermissions {
  const menus = ADMIN_MENUS.map((m) => ({
    code: m.code,
    label: m.code,
    actions: (MENU_ACTIONS[m.code] ?? ['view']).map((a) => ({
      code: a,
      label: ACTION_LABELS[a] ?? a,
    })),
  }))
  const actionCodes = menus.flatMap((m) => m.actions.map((a) => qualify(m.code, a.code)))
  return { role: 'super_admin', roleLabel: '超级管理员', menus, actionCodes }
}

const mockAdmin: AdminUser = {
  userId: '1',
  mobile: '139****0001',
  email: 'a***@hicool.com',
  name: '运营管理员',
  avatar: '',
  company: 'HICOOL',
  title: '运营',
  bio: '',
  roleCodes: ['staff'],
  effectiveRoleCode: 'staff',
  roleSource: '',
  identityTags: [],
  lang: 'zh',
}

/** 后台账密登录。 */
export function login(params: LoginParams): Promise<LoginResult> {
  return http<LoginResult>({
    url: '/admin/login',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => ({ token: 'mock-admin-token', admin: mockAdmin, permissions: fullPermissions() }),
  })
}

/** 当前会话（账号 + 权限范围），刷新页面后回填 / 重建菜单与守卫。 */
export function getSession(): Promise<SessionResult> {
  return http<SessionResult>({
    url: '/admin/session',
    silent: true,
    mock: () => ({ admin: mockAdmin, permissions: fullPermissions() }),
  })
}
