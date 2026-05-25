/**
 * 商务连接域契约（后台 · US-093 交流意向处理池 + 联系能力统一配置）。
 * 镜像后端 {@see \App\Domain\Social\SocialAdminPresenter}（intention / card）
 * 与 {@see \App\Api\Admin\Social} getRules，保证翻 VITE_USE_MOCK=false 接真后端时签名 / 形态不变。
 *
 * 处理池是后台运营跟进场景：提交人手机 / 邮箱【不脱敏】原样透传（区别于 C 端名片展示处的 Mask 脱敏）。
 * 可选字段始终输出键（缺失给空串 / 空数组），便于 admin 表单双向绑定（同 cooperation 口径）。
 */

/** 交流意向目标对象类型（对齐 hc_intention.target_type）。 */
export type IntentionTargetType = 'user' | 'exhibitor' | 'activity'

/** 交流类型：合作 / 投资 / 媒体 / 其他（对齐 hc_intention.intention_type）。 */
export type IntentionType = 'cooperation' | 'investment' | 'media' | 'other'

/**
 * 处理状态字典：待处理 / 已转达 / 已完成 / 已关闭（AC#2）。
 * 与后端 SocialAdminService::STATUSES 及 US-102 KPI「被转达」集合(delivered/completed) 对齐。
 */
export type SocialIntentionStatus = 'pending' | 'delivered' | 'completed' | 'closed'

/** 处理决策（→ 目标状态映射见后端 SocialAdminService::DECISIONS；close 必填关闭原因）。 */
export type SocialDecision = 'deliver' | 'complete' | 'close'

/** 身份标签码（镜像 C 侧 IdentityTagCode；仅展示与筛选，不决定权限）。 */
export type IdentityTagCode =
  | 'entrepreneur'
  | 'investor'
  | 'government'
  | 'enterprise'
  | 'media'
  | 'university'
  | 'audience'
  | 'other'

/**
 * 交流意向（后台处理契约，镜像 SocialAdminPresenter::intention）。
 * 可选字段始终输出键（缺失给空串），便于 admin 表单双向绑定。
 */
export interface SocialIntention {
  id: string
  targetType: string
  /** 目标对象 id（按 targetType 关联 hc_user/hc_exhibitor/hc_activity 主键；空串=未指定）。 */
  targetId: string
  intentionType: string
  /** 提交人 user_id（游客提交为空串）。 */
  submitterUserId: string
  submitterName: string
  submitterCompany: string
  submitterTitle: string
  submitterEmail: string
  submitterMobile: string
  message: string
  purpose: string
  status: SocialIntentionStatus
  /** 跟进人 user_id（未分配为空串）。 */
  assigneeUserId: string
  /** 转达时间（status→delivered 时回写）。 */
  deliveredAt: string
  /** 处理备注 / 跟进内容。 */
  processRemark: string
  /** 关闭原因（status→closed 时回写）。 */
  closeReason: string
  /** 最近处理时间。 */
  processedAt: string
  /** 最近处理人 user_id。 */
  processedBy: string
  createdAt: string
  updatedAt: string
}

/** 列表筛选入参（对齐 Social::intentions getRules：目标 / 类型 / 状态 / 提交人 / 公司 / 跟进人 / 时间）。 */
export interface SocialIntentionFilter {
  targetType: IntentionTargetType | ''
  intentionType: IntentionType | ''
  status: SocialIntentionStatus | ''
  name: string
  company: string
  assigneeUserId: string
  dateFrom: string
  dateTo: string
}

/** 处理写入参（decision + 备注 + close 关闭原因）。 */
export interface SocialProcessParams {
  decision: SocialDecision
  remark: string
  reason: string
}

/** 处理写结果（镜像后端 {id,status}）。 */
export interface SocialProcessResult {
  id: string
  status: SocialIntentionStatus
}

/** 分配写结果（镜像后端 {id,assigneeUserId}）。 */
export interface SocialAssignResult {
  id: string
  assigneeUserId: string
}

/** 跟进人选项（后台运营用户，供分配下拉与处理人 / 跟进人名称解析）。 */
export interface SocialAssignee {
  userId: string
  name: string
}

/**
 * 联系能力统一配置（后台编辑契约，镜像 SocialAdminPresenter::card，AC#3）。
 * 写入 hc_audience_card：公开邮箱 / 允许留言 / 允许展示名片 / 身份标签 / 所属主体 / 关联活动展商。
 */
export interface ContactCapabilityConfig {
  userId: string
  /** 对外公开邮箱（空串=不公开邮箱）。 */
  publicEmail: string
  /** 是否允许留言 / 发起交流意向。 */
  allowMessage: boolean
  /** 是否允许交换联系方式（只读派生，后台展示）。 */
  allowContact: boolean
  /** 是否允许展示名片（「公开我的名片」开关）。 */
  publishStatus: boolean
  /** 名片状态（只读展示：active / disabled）。 */
  cardStatus: string
  /** 名片可见范围（只读展示：public / signed_only / private / disabled）。 */
  cardVisibilityScope: string
  /** 身份标签（仅展示与筛选，不决定权限）。 */
  identityTags: string[]
  /** 所属主体（运营配置的归属机构 / 主体名称，空串=未设置）。 */
  affiliatedEntity: string
  /** 关联活动展商 id（空串=未关联）。 */
  relatedExhibitorId: string
}

/** 联系能力配置写入参（可写字段，对齐 Social::saveContactConfig getRules）。 */
export interface ContactConfigSaveParams {
  publicEmail: string
  allowMessage: boolean
  publishStatus: boolean
  identityTags: string[]
  affiliatedEntity: string
  relatedExhibitorId: string
}

/** 可配置联系能力的候选用户（供配置面板用户选择器；真实后端由用户检索接口提供）。 */
export interface SocialCardUser {
  userId: string
  name: string
  /** 角色 / 身份简述（如 嘉宾 / 观众，仅展示辅助选择）。 */
  roleLabel: string
}

/** 关联活动展商选项（供配置面板下拉，镜像 hc_exhibitor 主体名称）。 */
export interface SocialExhibitorOption {
  id: string
  name: string
}

/** 配置元信息（版本号，供页头展示 / 控前台缓存失效）。 */
export interface SocialConfigMeta {
  version: string
}

// ───────────────────────── 名片交换申请管理（US-094） ─────────────────────────

/**
 * 名片交换申请状态（镜像 C 侧 CardExchangeStatus / 后端 {@see \App\Domain\Social\CardExchangeService} STATUS_*）。
 * 后台只处理 pending（同意 / 拒绝）；agreed / rejected / withdrawn 为终态（withdrawn = 申请人自行撤回）。
 */
export type CardExchangeStatus = 'pending' | 'agreed' | 'rejected' | 'withdrawn'

/**
 * 联系方式查看授权态（对齐 hc_contact_access）：未授权 / 已授权（长期有效）/ 已撤销。
 * 同意申请自动 → active；嘉宾关闭名片不影响已生成授权（AC#2），仅手动撤销 → revoked。
 */
export type ContactAccessStatus = 'none' | 'active' | 'revoked'

/** 名片交换处理决定（对齐后端 CardExchangeService::DECISION_AGREE / DECISION_REJECT）。 */
export type CardExchangeDecision = 'agree' | 'reject'

/**
 * 名片交换申请（后台管理契约，对齐 hc_card_exchange_request + 关联用户名 + hc_contact_access 授权态）。
 * 申请人手机 / 邮箱在后台运营场景【不脱敏】原样透传（同交流意向口径，区别于 C 端 Mask）。
 */
export interface CardExchangeRequest {
  id: string
  /** 申请人 user_id。 */
  applicantUserId: string
  applicantName: string
  applicantCompany: string
  applicantTitle: string
  applicantMobile: string
  applicantEmail: string
  /** 被申请嘉宾 user_id。 */
  targetUserId: string
  targetName: string
  targetCompany: string
  /** 申请留言（可空 → 空串）。 */
  applyMessage: string
  status: CardExchangeStatus
  /** 联系方式查看授权态：none（未授权）/ active（已授权·长期有效）/ revoked（已撤销）；同意 → active。 */
  accessStatus: ContactAccessStatus
  /** 授权生成时间（同意后回写）。 */
  grantedAt: string
  /** 授权撤销时间（手动撤销后回写）。 */
  revokedAt: string
  /** 被申请嘉宾名片是否已关闭（关闭后新申请入口隐藏，但已生成授权仍有效，AC#2）。 */
  targetCardClosed: boolean
  createdAt: string
  /** 处理时间（同意 / 拒绝后回写）。 */
  respondedAt: string
  /** 处理人 user_id（同意 / 拒绝后回写）。 */
  respondedBy: string
}

/** 名片交换申请列表筛选入参（状态 / 申请人 / 被申请嘉宾 / 发起时间区间）。 */
export interface CardExchangeFilter {
  status: CardExchangeStatus | ''
  applicantName: string
  targetName: string
  dateFrom: string
  dateTo: string
}

/** 名片交换处理写结果（镜像后端 {id,status} + 授权态）。 */
export interface CardExchangeRespondResult {
  id: string
  status: CardExchangeStatus
  accessStatus: ContactAccessStatus
}

/** 联系方式授权撤销结果。 */
export interface ContactAccessRevokeResult {
  id: string
  accessStatus: ContactAccessStatus
}
