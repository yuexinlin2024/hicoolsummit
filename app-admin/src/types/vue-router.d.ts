import 'vue-router'

declare module 'vue-router' {
  interface RouteMeta {
    /** 是否需要登录（默认 true；登录页/404 显式置 false） */
    requiresAuth?: boolean
    /** 面包屑 / 文档标题用的 i18n key */
    titleKey?: string
    /** 进入该路由所需权限码；缺省=登录即可见 */
    permission?: string
    /** 是否在左侧菜单展示 */
    menu?: boolean
    /** 菜单项 i18n key（与 titleKey 可不同） */
    menuKey?: string
  }
}

export {}
