/**
 * 合作域契约（后台 · US-092 合作申请管理）。
 * 镜像后端 {@see \App\Domain\Cooperation\CooperationAdminPresenter}（application / followLog / entry）
 * 与 {@see \App\Api\Admin\Cooperation} getRules，保证翻 VITE_USE_MOCK=false 接真后端时签名 / 形态不变。
 * 可翻译字段统一 LangText={zh,en}（入口配置标题 / 副标题 / 帮助文案后台双语编辑，不降维）；
 * 申请联系人 / payload 为单语言用户录入，原样透传。
 */
import type { LangText } from './common'

/** 申请类型：成为展商 / 项目路演 / 新产品 / 赞助商（对齐 hc_cooperation_application.application_type）。 */
export type ApplicationType = 'become_exhibitor' | 'roadshow' | 'product' | 'sponsor'

/** 审核 / 跟进状态字典：待处理 / 跟进中 / 已通过 / 未通过 / 已关闭（AC#2）。 */
export type CooperationStatus = 'pending' | 'following' | 'approved' | 'rejected' | 'closed'

/** 审核决策（→ 目标状态映射见后端 CooperationAdminService::DECISIONS）。 */
export type CooperationDecision = 'follow' | 'approve' | 'reject' | 'close'

/** 时间线动作类型（操作日志 / 跟进记录）。 */
export type CooperationLogAction = 'audit' | 'assign' | 'contact' | 'remark'

/**
 * 合作申请（后台处理契约，镜像 CooperationAdminPresenter::application）。
 * 可选字段始终输出键（缺失给空串），便于 admin 表单双向绑定。
 */
export interface CooperationApplication {
  id: string
  applicationType: ApplicationType
  /** 不同类型扩展字段（单语言用户录入，原样透传）。 */
  contentPayload: Record<string, unknown>
  contactName: string
  contactMobile: string
  contactEmail: string
  contactCompany: string
  /** 提交人 user_id（游客提交为空串）。 */
  submitterUserId: string
  status: CooperationStatus
  rejectReason: string
  followRemark: string
  /** 跟进人 user_id（未分配为空串）。 */
  assigneeUserId: string
  firstContactAt: string
  lastContactAt: string
  processedAt: string
  /** 处理人 user_id。 */
  processedBy: string
  createdAt: string
  updatedAt: string
}

/** 跟进记录 / 操作日志时间线项（镜像 CooperationAdminPresenter::followLog）。 */
export interface CooperationFollowLog {
  id: string
  applicationId: string
  operatorUserId: string
  /** {@see CooperationLogAction}（用 string 以容忍后端新增动作）。 */
  action: string
  statusFrom: string
  statusTo: string
  remark: string
  createdAt: string
}

/** 申请详情（列表项 + 时间线，AC#1）。 */
export interface CooperationApplicationDetail extends CooperationApplication {
  followLogs: CooperationFollowLog[]
}

/**
 * 合作入口配置（后台编辑契约，镜像 CooperationAdminPresenter::entry，多语言不降维）。
 * 4 入口固定（成为展商 / 项目路演 / 新产品 / 赞助商），后台配 显隐 / 排序 / 跳转 / 图标 + zh-en 文案（AC#4）。
 */
export interface CooperationEntryConfig {
  id: string
  type: ApplicationType
  title: LangText
  subtitle: LangText
  helpText: LangText
  icon: string
  link: string
  visible: boolean
  sortOrder: number
}

/** 列表筛选入参（对齐 Cooperation::applications getRules：类型 / 状态 / 姓名 / 手机 / 公司 / 跟进人 / 时间）。 */
export interface CooperationApplicationFilter {
  applicationType: ApplicationType | ''
  status: CooperationStatus | ''
  name: string
  mobile: string
  company: string
  assigneeUserId: string
  dateFrom: string
  dateTo: string
}

/** 审核入参（decision + reject / close 原因）。 */
export interface CooperationAuditParams {
  decision: CooperationDecision
  reason: string
}

/** 跟进记录入参（备注 + 是否标记为一次联系，刷新首次 / 最近联系时间）。 */
export interface CooperationFollowParams {
  remark: string
  contact: boolean
}

/** 跟进人选项（后台运营用户，供分配下拉与处理人 / 跟进人名称解析）。 */
export interface CooperationAssignee {
  userId: string
  name: string
}

/** 审核写结果（镜像后端 {id,status}）。 */
export interface CooperationAuditResult {
  id: string
  status: CooperationStatus
}

/** 分配写结果（镜像后端 {id,assigneeUserId}）。 */
export interface CooperationAssignResult {
  id: string
  assigneeUserId: string
}

/** 跟进写结果（镜像后端 {id}）。 */
export interface CooperationFollowResult {
  id: string
}

/** 入口保存写结果（镜像后端 {id,type}）。 */
export interface CooperationEntrySaveResult {
  id: string
  type: ApplicationType
}

/** 配置元信息（版本号，供页头展示 / 控前台缓存失效）。 */
export interface CooperationConfigMeta {
  version: string
}
