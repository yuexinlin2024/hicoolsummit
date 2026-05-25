/**
 * 后台用户与登录契约。对齐后端 US-082（AdminLogin / AdminSession）：
 *  - admin    ：经 UserPresenter::toApi 序列化（手机/邮箱脱敏，camelCase）；
 *  - permissions：经 AdminPermissionScope::toApi 序列化的权限范围，驱动菜单 / 按钮 / 路由守卫。
 * 翻 VITE_USE_MOCK=false 即接真接口，字段不变。
 */

/** 后台用户（= 后端 UserPresenter::toApi 输出）。 */
export interface AdminUser {
  userId: string
  /** 脱敏手机号 */
  mobile: string
  /** 脱敏邮箱 */
  email: string
  /** 显示名（后端 real_name） */
  name: string
  avatar: string
  /** 单位（后端 organization） */
  company: string
  /** 职务（后端 position） */
  title: string
  bio: string
  /** 业务角色码列表 */
  roleCodes: string[]
  /** 业务有效角色码（staff/exhibitor/...） */
  effectiveRoleCode: string
  /** 角色来源 */
  roleSource: string
  identityTags: string[]
  lang: string
}

/** 权限范围里的按钮（操作）。 */
export interface PermissionAction {
  code: string
  label: string
}

/** 权限范围里的菜单（含其可用按钮）。 */
export interface PermissionMenu {
  code: string
  label: string
  actions: PermissionAction[]
}

/** 后台权限范围（= 后端 AdminPermissionScope::toApi）：决定哪些菜单 / 按钮可见。 */
export interface AdminPermissions {
  /** 运营角色码 super_admin / operator / viewer */
  role: string
  /** 运营角色显示名（后端按请求语言取值） */
  roleLabel: string
  /** 可见菜单（已按角色过滤） */
  menus: PermissionMenu[]
  /** 可用「菜单.操作」全限定码，如 ['cms.view','cms.save',...] */
  actionCodes: string[]
}

/** 账密登录入参（account = 手机号或邮箱）。 */
export interface LoginParams {
  account: string
  password: string
}

/** 登录出参。 */
export interface LoginResult {
  token: string
  admin: AdminUser
  permissions: AdminPermissions
}

/** 当前会话出参（刷新页面 / 路由守卫重建权限用，无 token）。 */
export interface SessionResult {
  admin: AdminUser
  permissions: AdminPermissions
}
