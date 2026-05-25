/**
 * 合作域契约：合作入口配置 + 四类申请统一提交。
 * 字段对齐 PRD US-API-COOP-001：统一主表 + applicationType + contentPayload。
 */
import type { LangText } from './common'

/** 申请类型：成为展商/项目路演/新产品/赞助商。 */
export type ApplicationType = 'become_exhibitor' | 'roadshow' | 'product' | 'sponsor'

/** 审核状态字典：待处理/跟进中/已通过/未通过/已关闭。 */
export type CooperationStatus =
  | 'pending'
  | 'following'
  | 'approved'
  | 'rejected'
  | 'closed'

/** 合作入口配置项（后台配置 显隐/排序/跳转/zh-en 文案，G1）。 */
export interface CooperationEntry {
  type: ApplicationType
  title: LangText
  desc?: LangText
  /** 帮助文案（后台可配，US-064 AC#4 返回；前端按需展示，可选）。 */
  helpText?: LangText
  icon?: string
  link: string
  visible: boolean
  sortOrder: number
}

/** 合作申请提交入参（不同类型扩展字段挂 contentPayload）。 */
export interface CooperationSubmitParams {
  applicationType: ApplicationType
  contentPayload: Record<string, unknown>
}

export interface CooperationSubmitResult {
  success: boolean
  message: LangText
}
