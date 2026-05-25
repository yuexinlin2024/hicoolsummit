/**
 * 通知推送域（后台运营）契约 · admin US-097。
 *
 * 后端暂无 Admin 通知端点（Notice 域仅有 {@see \App\Domain\Notice\NotificationService} 等纯类、
 * 经业务事件 emit / admin create 调用），故前端按后端 create() 入参与 NotificationType / tone /
 * channel 语义【自建 mock 契约 + 端点 URL】，翻 VITE_USE_MOCK=false 待后端补 /admin/notify/* 端点后零改签名。
 *  - AdminNotification ：一条通知推送记录（草稿 / 定时待发 / 已发送）；
 *  - 发送动作对位后端 NotificationService::create（type/title/content/link/targetPage/channels/targetUserIds/sendAt）。
 */
import type { LangText } from './common'

/** 通知类型（§3.9.3，对位后端 {@see \App\Domain\Notice\NotificationType} 八类）。 */
export type NotifyType =
  | 'agenda'
  | 'signup'
  | 'live'
  | 'ticket'
  | 'invite'
  | 'connect'
  | 'card_request'
  | 'system'

/** 标签语义色（对位后端 hc_notice tone 枚举；'' = 按类型默认色）。 */
export type NotifyTone = 'blue' | 'green' | 'gray' | 'orange' | 'red'

/** 投递通道：站内通知(insite，恒含) + 系统推送(Push / 微信订阅消息 / 短信)。 */
export type NotifyChannel = 'insite' | 'push' | 'wechat_subscribe' | 'sms'

/** 发送对象范围：全员 / 观众 / 嘉宾 / 展商 / 工作人员 / 自定义 user_id 列表。 */
export type NotifyAudienceType =
  | 'all'
  | 'audience'
  | 'speaker'
  | 'exhibitor'
  | 'staff'
  | 'custom'

/** 发送时间方式：即时发送 / 定时发送。 */
export type NotifySendMode = 'immediate' | 'scheduled'

/** 通知状态：草稿 / 定时待发 / 已发送。 */
export type NotifyStatus = 'draft' | 'scheduled' | 'sent'

/**
 * 后台通知推送记录（自建契约）。
 * 发送动作（{@see sent}=true）对位后端 NotificationService::create 的入参与返回语义。
 */
export interface AdminNotification {
  id: string
  /** 通知类型（八类之一，驱动默认色与跳转规则）。 */
  type: NotifyType
  /** 标题 {zh,en}（至少一语种非空）。 */
  title: LangText
  /** 内容 {zh,en}（至少一语种非空）。 */
  content: LangText
  /** 标签语义色（'' = 按类型默认色）。 */
  tone: NotifyTone | ''
  /** 跳转链接（优先于 targetPage）。 */
  link: string
  /** 目标页（link 为空时回退作为跳转目标）。 */
  targetPage: string
  /** 投递通道（insite 恒含；可加 push / wechat_subscribe / sms）。 */
  channels: NotifyChannel[]
  /** 发送对象范围。 */
  audienceType: NotifyAudienceType
  /** 自定义发送对象 user_id（逗号分隔；audienceType=custom 时使用）。 */
  targetUserIds: string
  /** 发送时间方式。 */
  sendMode: NotifySendMode
  /** 计划发送时间（sendMode=scheduled 时必填；immediate 为空）。 */
  sendAt: string
  /** 状态（草稿 / 定时待发 / 已发送）。 */
  status: NotifyStatus
  /** 是否已发送（恒等于 status === 'sent'）。 */
  sent: boolean
  /** 送达对象数（已发送为实际送达数；未发送为预估数）。 */
  recipientCount: number
  /** 实际发送时间（未发送为空串）。 */
  sentAt: string
  createdAt: string
  updatedAt: string
}

/**
 * 保存通知入参（空 id → 新增 / 非空 id → 更新；不含派生字段 status/sent/recipientCount/sentAt）。
 * 保存仅持久化配置（不投递）；投递走 {@see sendNotification}。
 */
export interface NotificationSaveParams {
  id: string
  type: NotifyType
  title: LangText
  content: LangText
  tone: NotifyTone | ''
  link: string
  targetPage: string
  channels: NotifyChannel[]
  audienceType: NotifyAudienceType
  targetUserIds: string
  sendMode: NotifySendMode
  sendAt: string
}

/** 保存结果（后端返回 {id}）。 */
export interface NotificationSaveResult {
  id: string
}

/**
 * 发送结果（对位后端 NotificationService::create 返回：created/channels/sent/sendAt）。
 * recipientCount 对位 created（向每个目标用户写一条站内通知的条数）。
 */
export interface NotificationSendResult {
  id: string
  sent: boolean
  /** 送达对象数（对位后端 created）。 */
  recipientCount: number
  /** 实际投递通道（insite 恒含）。 */
  channels: NotifyChannel[]
  /** 发送时间。 */
  sentAt: string
}

/** 通知列表筛选（空=不过滤）。 */
export interface NotificationFilter {
  /** 标题关键词（模糊，匹配 zh/en）。 */
  keyword: string
  /** 类型：'' 全部 / 八类之一。 */
  type: string
  /** 通道：'' 全部 / insite / push / wechat_subscribe / sms。 */
  channel: string
  /** 状态：'' 全部 / draft / scheduled / sent。 */
  status: string
}

/** 通知域配置元信息（版本号，供页头展示）。 */
export interface NotifyConfigMeta {
  version: string
}
