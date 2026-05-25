/**
 * 票务域后台配置契约（US-087 · 票种配置与第三方映射）。
 *
 * 镜像 C 侧 app/types/ticket.ts 的 TicketType / TicketThemeColors，保证后台录入的数据形态 =
 * 前台消费契约：票种名称/副标题/权益/价格驱动【购票页 ticket.html】，票面主题色驱动【我的门票 my-ticket.html
 * 按持有票种渲染票面】，supplierTicketCode 供票务适配层（US-013）与第三方同步映射，defaultRoleCode 供
 * 角色解析（US-012）。翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 *
 * AdminTicketType 在 C 侧 TicketType 基础上做超集：theme 必填给空值（C 侧 themeColors 可空）、新增票面
 * 【角标色 badgeColor】（AC 要求，C 侧 TicketThemeColors 无）与后台排序 sortOrder（沿用「后端为 AC 完整性
 * 做超集、前端按需暴露」既有范式）。
 */
import type { LangText } from './common'

/** 票种默认映射角色（与 C 侧 RoleCode 对齐：观众 / 嘉宾 / 展商 / 工作人员）。 */
export type TicketRoleCode = 'audience' | 'guest' | 'exhibitor' | 'staff'

/**
 * 票面主题色（后台录入一律给值，缺省走默认主题）。
 * 对位 C 侧 TicketThemeColors：primary=主色、gradient=渐变起止、textColor=文字色；
 * badgeColor（角标色）为后台超集字段（AC 要求），前台按需消费。
 */
export interface AdminTicketTheme {
  /** 票面主色 */
  primary: string
  /** 渐变起止色 [起, 止] */
  gradient: [string, string]
  /** 文字色 */
  textColor: string
  /** 角标色（VIP / 票种标识角标） */
  badgeColor: string
}

/** 票种配置（后台）。enabled=启用开关；缺 supplierTicketCode 会进异常映射记录。 */
export interface AdminTicketType {
  id: string
  /** 票种名称（双语） */
  name: LangText
  /** 票种编码（后台内部标识，购票 / 我的门票按此关联） */
  code: string
  /** 第三方票务供应商内部标识（必填，缺失则走默认票面兜底并记录异常映射） */
  supplierTicketCode: string
  /** 说明（双语） */
  description: LangText
  /** 权益条目（双语，逐条） */
  benefits: LangText[]
  /** 票面主题色 */
  theme: AdminTicketTheme
  /** 默认映射角色 */
  defaultRoleCode: TicketRoleCode
  /** 启用开关（停用后不进购票页票种列表） */
  enabled: boolean
  /** 排序（升序；保存时按列表顺序归一为 i+1） */
  sortOrder: number
}

/**
 * 异常映射记录（第三方票务同步 / 购票回调时供应商映射失败的记录，只读）。
 * 典型场景：票种未配 supplierTicketCode、供应商未返回匹配票种、同码映射到多个票种。
 */
export interface TicketMappingException {
  id: string
  /** 涉及票种名称（双语） */
  ticketName: LangText
  /** 异常的供应商映射码（空串=未配置） */
  supplierTicketCode: string
  /** 异常原因（双语） */
  reason: LangText
  /** 发生时间（yyyy-MM-dd HH:mm） */
  occurredAt: string
  /** 是否已处理 */
  resolved: boolean
}

/** 票务配置元信息（版本号，供页头展示与前台缓存失效）。 */
export interface TicketConfigMeta {
  version: string
}

/** 票务配置保存结果（刷新后的版本号）。 */
export interface TicketConfigSaveResult {
  version: string
}
