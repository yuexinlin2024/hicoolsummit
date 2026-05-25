/**
 * ModuleListEditor 的共享类型（独立 .ts，避免从 .vue export type 在 vue-tsc 下易碎）。
 * 描述「一组可增删 / 排序 / 显隐的条目 + 字段 schema」，驱动 DataTable 列与 FormDrawer 表单。
 */

/** 列表条目基形：统一含 id / 排序 / 显隐，其余字段由 schema 驱动。 */
export interface ListItem {
  id: string
  sortOrder: number
  visible: boolean
  [key: string]: unknown
}

export type ListFieldType = 'lang' | 'text' | 'image' | 'switch' | 'select'

export interface ListFieldOption {
  label: string
  value: string
}

/** 单字段 schema。 */
export interface ListFieldDef {
  key: string
  /** 表单 / 列标题（i18n 已解析）。 */
  label: string
  type: ListFieldType
  /** lang / text 多行输入。 */
  textarea?: boolean
  placeholder?: string
  /** select 选项。 */
  options?: ListFieldOption[]
  /** 是否在表格中作为一列展示。 */
  inColumn?: boolean
  /** 必填校验（lang：zh/en 至少其一；text/select：非空）。 */
  required?: boolean
}
