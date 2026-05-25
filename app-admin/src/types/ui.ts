/** 通用组件用的 UI 类型。 */
export type StatusType = 'default' | 'success' | 'warning' | 'error' | 'info'

export interface StatusOption {
  label: string
  type: StatusType
}
