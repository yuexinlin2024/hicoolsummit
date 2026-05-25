/** 可翻译业务文本统一 {zh,en}（与后端约定一致；取值用 utils/lang.ts 的 pickText）。 */
export interface LangText {
  zh: string
  en: string
}

/** 分页查询参数。 */
export interface PageQuery {
  page: number
  pageSize: number
}

/** 分页结果信封。 */
export interface PageResult<T> {
  list: T[]
  total: number
  page: number
  pageSize: number
}
