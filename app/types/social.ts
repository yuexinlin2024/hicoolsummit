/**
 * 商务连接域契约：观众/嘉宾名片 / 交流意向 / 名片交换 / 联系记录。
 * 字段对齐 PRD US-API-SOCIAL-001 / US-APP-901~903 / 1001。
 * 本期不做 IM/好友/在线/已读未读/群聊。
 */
import type { LangText } from './common'
import type { IdentityTagCode } from './user'

/**
 * 名片可见范围（四态，§3.8.7）：
 * 已公开 / 仅报名可见 / 不公开 / 已禁用。
 */
export type CardVisibilityScope = 'public' | 'signed_only' | 'private' | 'disabled'

/** 名片交换状态：未申请/待处理/已同意/已拒绝/已撤回。 */
export type CardExchangeStatus =
  | 'none'
  | 'pending'
  | 'agreed'
  | 'rejected'
  | 'withdrawn'

/** 联系方式类型（§3.9.1 列表项展示字段）。 */
export type ContactMethodType = 'mobile' | 'email' | 'wechat'

/** 完整联系方式（仅名片交换同意后展示）。 */
export interface ContactInfo {
  mobile?: string
  email?: string
  wechat?: string
}

/** 名片参与议程引用。 */
export interface AgendaRef {
  activityId: string
  agendaTitle: LangText
  /** 时间（如 14:00）——contact-card/audience-card「已报名活动」议程卡展示，可选。 */
  time?: string
  /** 议程元信息（日期 · 分舞台 · 区域）——议程卡副行展示，可选。 */
  meta?: LangText
}

/**
 * 名片（contact-card 普通联系人 / audience-card 嘉宾共用契约）。
 * 嘉宾态额外含 exchangeStatus；contact 仅在 exchangeStatus='agreed' 后返回完整值。
 */
export interface AudienceCard {
  userId: string
  name: string
  avatar: string
  company: LangText
  title: LangText
  bio?: LangText
  identityTags: IdentityTagCode[]
  isGuest: boolean
  visibilityScope: CardVisibilityScope
  favorited: boolean
  /** 是否允许留言/发起交流意向（控制字段，§3.8；后端 hc_audience_card.allow_message），可选默认允许。 */
  allowMessage?: boolean
  /** 关注方向标签（contact-card/audience-card「关注方向」区，原型 interest-tags），可选。 */
  interests?: LangText[]
  /** 参与议程 */
  agendaRefs?: AgendaRef[]
  /** 嘉宾：名片交换状态 */
  exchangeStatus?: CardExchangeStatus
  /** 仅同意后展示完整联系方式 */
  contact?: ContactInfo
}

/** 观众列表查询入参（仅展示已报名 + 已填姓名 + 允许对外展示名片者）。 */
export interface AudienceListQuery {
  keyword?: string
  /** 身份筛选（读后台身份字典） */
  identityTag?: IdentityTagCode
}

/** 交流意向类型。 */
export type IntentionType = 'cooperation' | 'investment' | 'media' | 'other'

/** 交流意向提交入参（chat-detail 表单，非聊天）。 */
export interface IntentionParams {
  targetUserId: string
  type: IntentionType
  name: string
  company: string
  title: string
  email: string
  mobile: string
  message: string
  purpose: string
}

/** 联系记录处理状态：待处理/跟进中/已处理/已关闭。 */
export type MessageStatus = 'pending' | 'following' | 'done' | 'closed'

/** 联系记录分类：嘉宾/观众/名片申请。 */
export type MessageCategory = 'guest' | 'audience' | 'card_request'

/**
 * 联系记录列表项（message-list）+ 详情承载（message-detail）。
 * 列表用 summary/status/contactType/createdAt；详情额外用 fromTitle/source/fullContent/contact 等。
 * card_request（交换名片申请）类记录用 exchangeStatus 驱动 待处理/已同意/已拒绝 与 同意/拒绝 处理。
 */
export interface MessageRecord {
  id: string
  category: MessageCategory
  fromName: string
  fromCompany: LangText
  /** 联系方式类型展示字段（§3.9.1） */
  contactType?: ContactMethodType
  summary: LangText
  status: MessageStatus
  createdAt: string
  read: boolean
  /** 申请人/联系人职务（详情 record-role / 申请人信息「职务」），可选。 */
  fromTitle?: LangText
  /** 申请人/联系人身份标签（列表 identity-badge + 详情「身份标签」，§5.1.2 字典），可选。 */
  fromIdentityTags?: IdentityTagCode[]
  /** 来源页面（列表「来源：xxx」/ 详情「来源页面」），可选。 */
  source?: LangText
  /** 完整内容（详情「申请说明 / 留言内容」；summary 为列表摘要），可选。 */
  fullContent?: LangText
  /** 申请人/联系人提交的联系方式（详情「申请人信息」展示），可选。 */
  contact?: ContactInfo
  /** 名片申请（card_request）的交换状态——驱动 待处理/已同意/已拒绝 徽标与 同意/拒绝 操作，可选。 */
  exchangeStatus?: CardExchangeStatus
  /** 处理时间（已同意/已拒绝后），可选。 */
  resolvedAt?: string
  /** 处理人（已处理后显示；待处理时前台显示「待处理」），可选。 */
  handler?: LangText
}

/** 名片交换申请入参（仅向已公开名片嘉宾发起）。 */
export interface CardExchangeParams {
  targetUserId: string
}

/** 名片交换处理决定（嘉宾在联系记录详情同意/拒绝）。 */
export type CardExchangeDecision = 'agree' | 'reject'

/** 名片交换处理入参（US-050 后端处理；前台 message-detail 调用）。 */
export interface CardExchangeRespondParams {
  id: string
  decision: CardExchangeDecision
}
