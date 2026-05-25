/**
 * 邀请域（后台运营）契约 · admin US-095/096。
 * 镜像后端 {@see \App\Domain\Invite\InviteAdminPresenter}：
 *  - AdminStaffRelation：内部员工账号关联编辑契约（始终输出键，便于表单双向绑定）；
 *  - InviteAdminRecord ：邀请记录全量查询契约（含归因快照，US-096 使用）。
 * 翻 VITE_USE_MOCK=false 即接真后端（/admin/invite/*），签名不变。
 */
import type { LangText } from './common'

/** 内部员工账号关联（对位后端 InviteAdminPresenter::staffRelation）。 */
export interface AdminStaffRelation {
  id: string
  /** 员工姓名（必填，内部运营录入的单语言文本）。 */
  staffName: string
  /** 部门（可选）。 */
  department: string
  /** 工号（可选）。 */
  staffNo: string
  /** 绑定手机号（过渡键，必填且唯一）。 */
  mobile: string
  /** 统一 user_id（最终回写键，唯一；空串=尚未回写账号）。 */
  userId: string
  /** 关联状态：1 正常 / 0 禁用（控制 app 端观众邀请入口显隐与归因）。 */
  status: number
  /** 备注（可选，≤512）。 */
  remark: string
  createdAt: string
  updatedAt: string
}

/** 保存内部员工账号关联入参（空 id → 新增 / 非空 id → 更新；对位后端 saveStaffRelation）。 */
export interface StaffRelationSaveParams {
  id: string
  staffName: string
  department: string
  staffNo: string
  mobile: string
  userId: string
  status: number
  remark: string
}

/** 保存结果（后端返回 {id}）。 */
export interface StaffRelationSaveResult {
  id: string
}

/** 内部员工账号关联列表筛选（对位后端 staffRelations 入参；空=不过滤）。 */
export interface StaffRelationFilter {
  /** 姓名关键词 */
  name: string
  /** 部门关键词 */
  department: string
  /** 手机号关键词 */
  mobile: string
  /** 状态：'' 全部 / '1' 正常 / '0' 禁用 */
  status: string
}

/** 邀请域配置元信息（版本号，供页头展示）。 */
export interface InviteConfigMeta {
  version: string
}

// ───────────────────────── 邀请记录全量查询 / 导出（US-096） ─────────────────────────

/** 邀请页面类型：英文页 / 小程序 / H5（对齐 C 端 app/types/invite.ts InvitePageType）。 */
export type InvitePageType = 'en_page' | 'mp' | 'h5'

/** 被邀请用户状态：未访问 / 已访问 / 已注册成功（对齐 C 端 InviteStatus）。 */
export type InviteVisitStatus = 'not_visited' | 'visited' | 'registered'

/**
 * 邀请记录全量查询契约（对位后端 InviteAdminPresenter::inviteRecord，始终输出键）。
 * 含归因快照（is_internal_staff/staff_name/staff_department，生成时冗余存，便于全量筛选导出不实时 join）。
 */
export interface InviteAdminRecord {
  id: string
  /** 邀请码（唯一；邀请链接 / 二维码内容据此生成）。 */
  inviteCode: string
  /** 邀请人账号 user_id（空串=游客 / 未登录归因）。 */
  inviterUserId: string
  /** 邀请人是否内部员工（归因快照）。 */
  isInternalStaff: boolean
  /** 邀请人员工姓名（内部员工归因快照；非内部员工为空串）。 */
  staffName: string
  /** 邀请人员工部门（内部员工归因快照）。 */
  department: string
  /** 被邀请页面类型。 */
  pageType: InvitePageType
  /** 被邀请页面语种（zh/en）。 */
  lang: string
  /** 跳转页面。 */
  targetPage: string
  /** 被邀请状态。 */
  status: InviteVisitStatus
  /** 邀请成功时间（未成功为空串）。 */
  succeededAt: string
  /** 发起时间。 */
  createdAt: string
}

/** 邀请记录全量筛选（对位后端 records / export 入参；空=不过滤）。 */
export interface InviteRecordFilter {
  /** 成功时间下界（YYYY-MM-DD）。 */
  successFrom: string
  /** 成功时间上界（YYYY-MM-DD）。 */
  successTo: string
  /** 发起时间下界（YYYY-MM-DD）。 */
  dateFrom: string
  /** 发起时间上界（YYYY-MM-DD）。 */
  dateTo: string
  /** 邀请人账号 user_id（精确匹配，纯数字 >0 才过滤）。 */
  inviterUserId: string
  /** 是否内部员工：'' 全部 / '1' 是 / '0' 否。 */
  isInternalStaff: string
  /** 员工姓名关键词（模糊）。 */
  staffName: string
  /** 员工部门关键词（模糊）。 */
  department: string
  /** 页面类型：'' 全部 / en_page / mp / h5。 */
  pageType: string
  /** 语种：'' 全部 / zh / en。 */
  lang: string
  /** 被邀请状态：'' 全部 / not_visited / visited / registered。 */
  visitStatus: string
}

/** 导出列定义（key 对齐 InviteAdminRecord 输出键；{zh,en} 标签）。 */
export interface InviteExportColumn {
  key: string
  label: LangText
}

/** 邀请记录导出结果（columns + rows + total，格式无关；前端据此生成 CSV）。 */
export interface InviteExportResult {
  columns: InviteExportColumn[]
  rows: InviteAdminRecord[]
  total: number
}

/** 重新生成二维码结果（新邀请码 + 链接 + 二维码内容，qrContent === link）。 */
export interface InviteQrResult {
  inviteCode: string
  link: string
  qrContent: string
}
