/**
 * 通知域契约：系统/业务/互动通知（notification-list / detail）。
 * 字段对齐 PRD US-APP-1002；通知为 per-user 单条，read 为行级字段。
 *
 * US-057 扩展（原型 notification-list.html / notification-detail.html 1:1 还原）：
 * 列表项需「未读红点 + 类型标签(颜色) + 图标 + 时间 + 操作按钮」，详情需「发送主体 + 关联信息 grid + 补充说明」。
 * 沿用「原型有契约无 → 加可选字段、mock 填值、缺失即隐藏」约定（同 US-035/026），不破坏既有 baseline。
 */
import type { LangText } from './common'

/** 通知类型（§3.9.3 区分颜色与跳转）。 */
export type NoticeType =
  | 'agenda'
  | 'signup'
  | 'live'
  | 'ticket'
  | 'invite'
  | 'connect'
  | 'card_request'
  | 'system'

/**
 * 标签语义色（驱动列表/详情的标签与图标配色）。
 * 注：同一 type 的不同结果态可不同（名片申请 pending=blue / approved=green / rejected=red），
 * 故 tone 为【数据驱动】可选字段，缺省按 type 默认（见 utils/noticeVisual.ts）。
 */
export type NoticeTone = 'blue' | 'green' | 'gray' | 'orange' | 'red'

/** 详情「关联信息」grid（原型 notification-detail.html .info-grid）。 */
export interface NoticeRelated {
  /** 跳转页面（展示名，如「活动详情」「我的日程」） */
  target?: LangText
  /** 关联对象（如「大模型应用实践」「王小明 / 交换名片申请」） */
  object?: LangText
  /** 状态（如「已送达」「待处理」「已同意」「已拒绝」） */
  status?: LangText
}

export interface Notice {
  id: string
  type: NoticeType
  title: LangText
  content: LangText
  read: boolean
  createdAt: string
  /** 跳转链接（详情主操作按钮目标；走 navigateToLink 优雅降级） */
  link?: string
  /** 部分通知带操作按钮文案（缺失则不渲染按钮） */
  actionLabel?: LangText
  // ── US-057 原型扩展（可选，additive；缺失则按 type 默认 / 隐藏）──
  /** 标签语义色（缺省按 type 默认；名片申请三态用此区分颜色） */
  tone?: NoticeTone
  /** 图标语义名（Icon.vue NAME_MAP；缺省按 type 默认） */
  icon?: string
  /** 详情：发送主体（如「系统自动提醒」「商务连接系统」） */
  sender?: LangText
  /** 详情：关联信息 grid */
  related?: NoticeRelated
  /** 详情：补充说明（tip-box） */
  tip?: LangText
}
