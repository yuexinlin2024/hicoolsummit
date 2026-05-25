/**
 * 票务域契约：票种 / 门票实例 / 持票关系 / 集章 / 礼品核验。
 * 字段对齐 PRD US-API-TICKET-001。
 * 多票【按实例逐张展示，不以票种去重】；票面主题色按持有票种后台配置渲染，不写死。
 */
import type { LangText, RoleCode } from './common'

/** 票种主题色（未配置则前端用默认主题兜底）。 */
export interface TicketThemeColors {
  primary?: string
  /** 渐变起止色 */
  gradient?: [string, string]
  textColor?: string
}

/** 票种配置。 */
export interface TicketType {
  id: string
  name: LangText
  /** 票种英文副标题（如 General Pass / VIP Guest Pass），购票页副标题展示 */
  subtitle?: LangText
  /** 第三方票种映射码；缺失走默认票面兜底并记录异常 */
  supplierTicketCode?: string
  /** 票种映射的默认角色 */
  defaultRoleCode: RoleCode
  themeColors?: TicketThemeColors
  benefits?: LangText[]
  /** 价格金额（不含币种符号，如 '999'）；免费票省略并置 isFree */
  price?: string
  /** 是否免费票（购票页：免费 vs 价格）。 */
  isFree?: boolean
  isVip?: boolean
}

/** 交通指引项（购票页）。 */
export interface TransportItem {
  label: LangText
  text: LangText
}

/**
 * 购票引导信息（购票页：头部活动信息 + 票种权益/价格 + 购票须知 + 交通指引）。
 * 仅引导购票，不承载已持票查看（已持票走 getMyTickets）。
 */
export interface TicketPurchaseInfo {
  eventTitle: LangText
  eventLocation: LangText
  eventDate: LangText
  ticketTypes: TicketType[]
  /** 购票须知条目 */
  notice: LangText[]
  /** 交通指引条目 */
  transport: TransportItem[]
}

export type TicketInstanceStatus = 'valid' | 'used' | 'expired' | 'refunded'

/** 门票实例（一张票一条；列表按实例逐张展示）。 */
export interface TicketInstance {
  /** 票号 */
  id: string
  ticketType: TicketType
  holderName: string
  date: LangText
  location: LangText
  /** 入场二维码内容 */
  qrContent: string
  status: TicketInstanceStatus
  /** 是否提供 VIP 升级入口 */
  canUpgradeVip?: boolean
}

/** 购票状态校验结果（报名前置）。 */
export interface PurchaseStatus {
  purchased: boolean
}

/** 单个展台集章项。 */
export interface StampBooth {
  boothId: string
  name: LangText
  stamped: boolean
  stampedAt?: string
}

/** 集章进度（如 3/5 + 兑换码）。 */
export interface StampProgress {
  total: number
  collected: number
  booths: StampBooth[]
  /** 活动规则条目（原型「活动规则」有序列表，逐条多语言） */
  rules: LangText[]
  /** 是否已领取礼品 */
  redeemed: boolean
  redeemCode?: string
  /** 兑换码二维码内容 */
  redeemQr?: string
  redeemedAt?: string
}

/** 礼品核验：单条打卡记录（展台名 + 打卡时间），驱动原型「打卡记录」列表。 */
export interface GiftStampRecord {
  name: LangText
  time: string
}

/** 礼品核验查询结果（工作人员）。 */
export interface GiftVerifyResult {
  /** 用户姓名（原型 visitor-name） */
  userName: string
  /** 身份/票种标签（原型 visitor-badge，如 VIP嘉宾）；缺省则不展示 */
  badge?: LangText
  /** 兑换码回显（原型 info-value.code） */
  redeemCode: string
  /** 集章进度（collected < total 为「不足」，禁止发放） */
  progress: { collected: number; total: number }
  /** 打卡记录（展台名 + 时间） */
  records: GiftStampRecord[]
  /** 是否已发放（防重复发放） */
  delivered: boolean
  /** 发放时间（已发放时回显） */
  deliveredAt?: string
}
