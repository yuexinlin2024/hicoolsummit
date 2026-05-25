/**
 * 展商域契约：展商主体 / 展商活动 / 产品 / 详情。
 * 字段对齐 PRD US-API（展商）。
 * 前台展示 = audited(approved) AND publishStatus(true) 双字段；可选字段有值才展示无值隐藏。
 * US-117：setupGuideDoc + 展位信息仅对「已绑定本主体 + 展商权限本人」返回。
 */
import type { LangText } from './common'

/** 展商分类：初创/投资/头部/政府/高校。 */
export type ExhibitorCategory =
  | 'startup'
  | 'investor'
  | 'leading'
  | 'government'
  | 'university'

export type ExhibitorAuditStatus = 'pending' | 'approved' | 'rejected'

/** 展商主体。 */
export interface Exhibitor {
  id: string
  name: LangText
  logo: string
  intro?: LangText
  /** 展位号 */
  boothNo?: string
  /** 展馆位置 */
  venueName?: LangText
  category: ExhibitorCategory
  /** 审核状态 */
  auditStatus: ExhibitorAuditStatus
  /** 前台发布开关 */
  publishStatus: boolean
  /** 展示排序值 */
  sortOrder?: number
  /** 以下为「展商信息」可选字段：有值才展示 */
  video?: string
  website?: string
  email?: string
  /** US-117 布展须知文档下载链接（仅本展商可见，未配则隐藏） */
  setupGuideDoc?: LangText
}

/** 展商现场活动（不报名、不购票校验）。 */
export interface ExhibitorActivity {
  id: string
  exhibitorId: string
  title: LangText
  cover: string
  summary?: LangText
  exhibitorName: LangText
  startTime: string
  endTime: string
  location: LangText
  /** 现场图片 */
  images?: string[]
  /** 待审核/已开启/已关闭/审核驳回 */
  status: 'pending' | 'open' | 'closed' | 'rejected'
}

/**
 * 展商现场活动新增/编辑入参（US-063 展商活动编辑页）。
 * 表单为单语输入（原型仅一个名称/介绍输入框）→ title/summary 用 string；服务端按 LangText 落库（mock 包装 {zh,en} 同值）。
 * 归属当前展商主体由【服务端按登录态绑定】，客户端不传 exhibitorId、不可转移（AC#3）；
 * 地点（location）由所绑定展位派生，原型编辑页无 location 字段，故不在入参内。
 */
export interface ExhibitorActivityInput {
  /** 活动名称（必填）。 */
  title: string
  /** 活动介绍（选填）。 */
  summary?: string
  /** 活动头图（选填；端上传后回填的临时/远端路径）。 */
  cover?: string
  /** 现场图片（选填，最多 2 张，原型 gallery 两个预览槽）。 */
  images?: string[]
  /** 开始时间 'YYYY-MM-DD HH:mm'（必填）。 */
  startTime: string
  /** 结束时间 'YYYY-MM-DD HH:mm'（必填）。 */
  endTime: string
  /** 立即开启活动（审核通过后是否立即在前台展示，原型「立即开启活动」开关）。 */
  enabled: boolean
}

/** 展商产品。 */
export interface Product {
  id: string
  name: LangText
  image?: string
  description?: LangText
}

/** 展商联系信息二维码（微信公众号/微信小程序等）；image 缺失则前台渲染占位二维码。 */
export interface ExhibitorQr {
  /** 二维码用途标签（微信公众号 / 微信小程序…）。 */
  label: LangText
  /** 二维码图片地址；缺失则前台用确定性占位矩阵渲染。 */
  image?: string
}

/**
 * 展商详情（无活动则前台隐藏「现场活动」Tab）。
 * 详情专属可选字段（原型 exhibitor-detail.html 有、列表契约无）按既有约定加为可选：有值才展示、无值隐藏。
 */
export interface ExhibitorDetail extends Exhibitor {
  products?: Product[]
  activities?: ExhibitorActivity[]
  /** 企业视频封面图（缺失则视频卡渲染品牌渐变占位）。 */
  videoCover?: string
  /** 联系人姓名（联系方式区）。 */
  contactName?: LangText
  /** 联系电话（联系方式区，前台高亮色）。 */
  contactPhone?: string
  /** 联系信息二维码列表（微信公众号/小程序等；无则整段隐藏）。 */
  qrs?: ExhibitorQr[]
  /** 当前用户是否已收藏该展商。 */
  isFollowed?: boolean
}

/** 展商列表查询入参。 */
export interface ExhibitorListQuery {
  keyword?: string
  category?: ExhibitorCategory | 'all'
}
