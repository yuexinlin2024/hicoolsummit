/**
 * 通用契约类型（多语言 / 分页 / 角色枚举）。
 * 详见 docs/frontend-mock-strategy.md §2：types 即合同，mock 与真接口都满足同一套类型。
 */

/** 支持的界面语言。 */
export type Lang = 'zh' | 'en'

/**
 * 可翻译文本：统一以 {zh,en} 对象存取（见 Codebase Patterns「多语言」）。
 * 取值约定：field[lang] || field.zh || ''（封装于 utils/lang.ts 的 pickText）。
 * en 可缺省，缺失回退中文。
 */
export interface LangText {
  zh: string
  en?: string
}

/** 角色编码：观众 / 嘉宾 / 展商 / 工作人员。优先级 staff > exhibitor > guest > audience。 */
export type RoleCode = 'audience' | 'guest' | 'exhibitor' | 'staff'

/** effective_role_code 的来源：票种映射 / 后台指定 / 内部邀请 / 展商绑定。 */
export type RoleSource = 'ticket' | 'admin' | 'invite' | 'exhibitor_bind'

/** 分页查询入参。 */
export interface PageQuery {
  page?: number
  pageSize?: number
}

/** 分页结果信封（与后端 {ret,data,msg} 中的 data 对齐）。 */
export interface PageResult<T> {
  list: T[]
  total: number
  page: number
  pageSize: number
  hasMore: boolean
}
