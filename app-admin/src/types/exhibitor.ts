/**
 * 展商域后台配置契约（US-088 · 展商主体管理）。
 *
 * 镜像 C 侧 app/types/exhibitor.ts 的 Exhibitor / ExhibitorQr，保证后台录入的数据形态 = 前台消费契约：
 * 名称 / 简介 / 分类 / 展位信息 / 官网 / 视频 / 二维码 / 联系方式 / 布展须知文档驱动【展商列表 exhibitor.html
 * 与详情 exhibitor-detail.html】，前台展示条件 = auditStatus(approved) AND publishStatus(true) 双字段。
 *
 * AdminExhibitor 在 C 侧 Exhibitor 基础上做超集（沿用「后端为 AC 完整性做超集、前端按需暴露」既有范式）：
 *  - recommended（推荐位）、navNote（导航补充）、benefits（权益文案列表）、contactName/contactPhone/qrs
 *    （联系方式与二维码）、boundUserAccount（绑定用户账号）—— 后台运营录入字段，C 侧列表契约按需消费；
 *  - 所有可选字段在后台一律给值（多语言给空对象、字符串给空串），空值前台视作缺省并隐藏对应区块。
 * 翻 VITE_USE_MOCK=false 即接真后端（hc_exhibitor），签名不变。
 */
import type { LangText } from './common'

/** 展商分类（与 C 侧 ExhibitorCategory 对齐：初创 / 投资 / 头部 / 政府 / 高校）。 */
export type ExhibitorCategory = 'startup' | 'investor' | 'leading' | 'government' | 'university'

/** 审核状态（与 C 侧 ExhibitorAuditStatus 对齐）。 */
export type ExhibitorAuditStatus = 'pending' | 'approved' | 'rejected'

/**
 * 展商联系信息二维码（微信公众号 / 小程序等）。
 * 对位 C 侧 ExhibitorQr：label=用途标签（双语）、image=二维码图片地址（空串=前台占位渲染）。
 */
export interface AdminExhibitorQr {
  /** 二维码用途标签（双语） */
  label: LangText
  /** 二维码图片地址（空串=前台占位渲染） */
  image: string
}

/**
 * 展商主体（后台）。前台展示 = auditStatus==='approved' AND publishStatus===true（双字段独立判断）。
 * 多语言字段统一 LangText；可选展示字段在后台一律给值（空对象 / 空串）。
 */
export interface AdminExhibitor {
  id: string
  /** 展商名称（双语，必填） */
  name: LangText
  /** Logo 图片地址（空串=列表用占位） */
  logo: string
  /** 简介（双语） */
  intro: LangText
  /** 展商分类 */
  category: ExhibitorCategory
  /** 审核状态（双字段之一） */
  auditStatus: ExhibitorAuditStatus
  /** 前台发布开关（双字段之一） */
  publishStatus: boolean
  /** 推荐位（前台优先展示 / 推荐栏） */
  recommended: boolean
  /** 展示排序值（升序） */
  sortOrder: number
  /** 展馆位置（展位信息，双语） */
  venueName: LangText
  /** 展位号（展位信息） */
  boothNo: string
  /** 导航补充说明（双语，前台「展位 + 导航」旁的补充指引） */
  navNote: LangText
  /** 官网链接 */
  website: string
  /** 企业视频链接 */
  video: string
  /** 联系人姓名（双语） */
  contactName: LangText
  /** 联系电话 */
  contactPhone: string
  /** 联系信息二维码列表（微信公众号 / 小程序等） */
  qrs: AdminExhibitorQr[]
  /** 权益文案列表（双语，逐条） */
  benefits: LangText[]
  /** 布展须知文档下载链接（双语上传；US-117 仅对已绑定本主体的展商可见） */
  setupGuideDoc: LangText
  /** 绑定的用户账号（手机号 / 邮箱；空串=未绑定。绑定建立在 US-089 申请审核通过流程） */
  boundUserAccount: string
  /**
   * 老系统同步源 ID（US-090，对位 hc_exhibitor.source_exhibitor_id）。
   * 一键同步按此去重 upsert：命中则更新内容字段、未命中则新建；手工新建展商为空串（不参与同步覆盖）。
   */
  sourceExhibitorId: string
}

/** 展商配置元信息（版本号，供页头展示与前台缓存失效）。 */
export interface ExhibitorConfigMeta {
  version: string
}

/** 展商配置保存结果（刷新后的版本号）。 */
export interface ExhibitorConfigSaveResult {
  version: string
}

/**
 * 展商申请审核状态（US-089）：待处理 / 跟进中 / 已通过 / 未通过 / 已关闭。
 * 对位 hc_exhibitor_application.audit_status（与 C 侧 CooperationStatus 同字面量集合）。
 */
export type ExhibitorApplicationStatus =
  | 'pending'
  | 'following'
  | 'approved'
  | 'rejected'
  | 'closed'

/**
 * 成为展商申请（US-066 提交 → US-089 后台审核与账号绑定）。
 *
 * 各字段均为申请人单语录入（VARCHAR，对位 hc_exhibitor_application，非前台可翻译业务文本故不用 LangText）。
 * 审核通过（approved）时回写 boundUserAccount + boundExhibitorId，建立「用户账号 ↔ 展商主体」唯一绑定
 * （一账号一主体，FR-24）。翻 VITE_USE_MOCK=false 即接真后端（hc_exhibitor_application），签名不变。
 */
export interface ExhibitorApplication {
  id: string
  /** 申请类型（展商专属申请固定 become_exhibitor） */
  applicationType: 'become_exhibitor'
  /** 申请人（联系人姓名） */
  contactName: string
  /** 手机号 */
  phone: string
  /** 邮箱（可空） */
  email: string
  /** 公司名称 */
  company: string
  /** 职位（可空） */
  position: string
  /** 意向展位面积 */
  intendedArea: string
  /** 业务方向（可空） */
  businessDirection: string
  /** 留言（可空） */
  message: string
  /** 审核状态 */
  status: ExhibitorApplicationStatus
  /** 驳回原因（status==='rejected' 时填写） */
  rejectReason: string
  /** 通过后绑定的用户账号（手机 / 邮箱；空串=未绑定） */
  boundUserAccount: string
  /** 通过后绑定的展商主体 id（空串=未绑定） */
  boundExhibitorId: string
  /** 提交时间（ISO 串） */
  createdAt: string
}

/** 申请审核入参（US-089）。 */
export interface ExhibitorApplicationAuditParams {
  /** 目标审核状态 */
  status: ExhibitorApplicationStatus
  /** 驳回原因（status==='rejected' 必填） */
  rejectReason?: string
  /** 绑定用户账号（status==='approved' 必填，建立账号↔主体唯一绑定） */
  boundUserAccount?: string
  /** 绑定展商主体 id（status==='approved' 必填） */
  boundExhibitorId?: string
}

/** 申请审核结果（US-089）：返回更新后的申请 + 刷新后的版本号。 */
export interface ExhibitorApplicationAuditResult {
  application: ExhibitorApplication
  version: string
}

/**
 * 老展商一键同步状态（US-090，对位 hc_exhibitor_sync_log.status）。
 *  - success ：成功拉取并归一 upsert；
 *  - degraded：老系统未接入（适配层降级），空增量、静默跳过；
 *  - failed  ：同步调用失败（不触碰本地数据，前台已有数据不受影响）。
 */
export type ExhibitorSyncStatus = 'success' | 'degraded' | 'failed'

/**
 * 一键同步日志（US-090，镜像后端 hc_exhibitor_sync_log / ExhibitorAdminPresenter::syncLog）。
 *
 * 每次同步落一行：游标 + 各项计数 + 状态 + 摘要 + 时间。计数语义：
 *  - totalCount  ：本次拉取的源条目数；
 *  - createdCount：source_exhibitor_id 未命中 → 新建；
 *  - updatedCount：命中 → 仅更新内容字段（保留后台审核 / 发布 / 推荐 / 排序 / 绑定决策）；
 *  - skippedCount：缺源 ID / 缺名称无法映射 → 跳过、不写库；
 *  - failedCount ：单条处理异常 → 计入失败、不中断其余、不影响前台已有数据（AC2）。
 * 翻 VITE_USE_MOCK=false 即接真后端（GET /admin/exhibitor/sync-logs、POST /admin/exhibitor/sync），签名不变。
 */
export interface ExhibitorSyncLog {
  id: string
  /** 增量起始游标（空串=全量起点） */
  cursorFrom: string
  /** 下次增量游标（空串=无更多） */
  nextCursor: string
  status: ExhibitorSyncStatus
  totalCount: number
  createdCount: number
  updatedCount: number
  skippedCount: number
  failedCount: number
  /** 结果摘要（成功统计 / 降级 / 失败原因，用户可见提示） */
  message: string
  /** 同步时间（ISO 串） */
  createdAt: string
}

/**
 * 展商活动审核状态（US-091）：待审核 / 已通过 / 已驳回。
 * 对位 hc_exhibitor_activity.audit_status（与展商主体 ExhibitorAuditStatus 同字面量集合）。
 */
export type ExhibitorActivityAuditStatus = 'pending' | 'approved' | 'rejected'

/**
 * 展商活动前台派生状态（US-091）：待审核 / 已开启 / 已关闭 / 审核驳回（对位 C 侧 ExhibitorActivity.status）。
 * 由 auditStatus + enabled 双字段派生（见 exhibitorDict.activityFrontStatus）：
 *  - rejected             → 审核驳回；
 *  - pending              → 待审核；
 *  - approved && enabled  → 已开启（进入前台展示候选，AC2）；
 *  - approved && !enabled → 已关闭。
 */
export type ExhibitorActivityFrontStatus = 'pending' | 'open' | 'closed' | 'rejected'

/**
 * 展商现场活动（后台审核视角，US-091）。
 *
 * 镜像 C 侧 app/types/exhibitor.ts 的 ExhibitorActivity，但把前台派生 status 拆回 auditStatus + enabled 双字段
 * （对位 hc_exhibitor_activity.audit_status + enabled），供后台审核（通过 / 驳回 + 驳回原因）与启停维护。
 * 前台展示候选 = auditStatus==='approved' AND enabled===true（AC2）。归属展商主体不可转移（exhibitorId 固定）。
 * 翻 VITE_USE_MOCK=false 即接真后端（hc_exhibitor_activity），签名不变。
 */
export interface AdminExhibitorActivity {
  id: string
  /** 归属展商主体 id（不可转移） */
  exhibitorId: string
  /** 归属展商名称（双语，冗余展示用，审核列表无需 join 展商表） */
  exhibitorName: LangText
  /** 活动名称（双语，必填） */
  title: LangText
  /** 活动头图（空串=列表用占位） */
  cover: string
  /** 活动介绍（双语） */
  summary: LangText
  /** 活动地点（双语，由所绑定展位派生） */
  location: LangText
  /** 开始时间 'YYYY-MM-DD HH:mm' */
  startTime: string
  /** 结束时间 'YYYY-MM-DD HH:mm' */
  endTime: string
  /** 现场图片地址列表 */
  images: string[]
  /** 审核状态（双字段之一） */
  auditStatus: ExhibitorActivityAuditStatus
  /** 启停开关（双字段之一；审核通过后控制前台开启 / 关闭） */
  enabled: boolean
  /** 驳回原因（auditStatus==='rejected' 时填写） */
  rejectReason: string
  /** 提交时间（ISO 串） */
  createdAt: string
}

/** 展商活动审核入参（US-091）。 */
export interface ExhibitorActivityAuditParams {
  /** 目标审核状态 */
  auditStatus: ExhibitorActivityAuditStatus
  /** 启停开关（审核通过后控制前台开启 / 关闭；非通过状态由后端强制为关闭） */
  enabled: boolean
  /** 驳回原因（auditStatus==='rejected' 必填） */
  rejectReason?: string
}

/** 展商活动审核结果（US-091）：返回更新后的活动 + 刷新后的版本号。 */
export interface ExhibitorActivityAuditResult {
  activity: AdminExhibitorActivity
  version: string
}
