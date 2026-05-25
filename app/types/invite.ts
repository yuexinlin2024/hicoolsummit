/**
 * 邀请域契约：内部员工关联 / 邀请生成 / 邀请记录。
 * 字段对齐 PRD US-API-INVITE-001。二维码内容 = 邀请链接。
 */
import type { Lang } from './common'

/** 邀请页面类型：英文页/小程序/H5。 */
export type InvitePageType = 'en_page' | 'mp' | 'h5'

/** 被邀请用户状态：未访问/已访问/已注册成功。 */
export type InviteStatus = 'not_visited' | 'visited' | 'registered'

/** 内部员工关联状态（控制观众邀请入口显隐）。 */
export interface StaffRelation {
  linked: boolean
  staffName?: string
  department?: string
}

/** 邀请生成入参。 */
export interface InviteParams {
  pageType: InvitePageType
  lang: Lang
  targetPage: string
  remark?: string
}

/** 邀请生成结果（二维码内容即 link）。 */
export interface InviteResult {
  link: string
  qrContent: string
}

/** 邀请记录（含归因字段：是否内部员工/姓名/部门，由后端生成时快照）。 */
export interface InviteRecord {
  id: string
  pageType: InvitePageType
  lang: Lang
  targetPage: string
  remark?: string
  status: InviteStatus
  /** 邀请人是否内部员工（归因快照） */
  isInternalStaff?: boolean
  /** 邀请人员工姓名（内部员工归因快照） */
  staffName?: string
  /** 邀请人员工部门（内部员工归因快照） */
  department?: string
  /** 被邀请用户（已注册时） */
  invitedUser?: string
  /** 邀请成功时间 */
  succeededAt?: string
  createdAt: string
}
