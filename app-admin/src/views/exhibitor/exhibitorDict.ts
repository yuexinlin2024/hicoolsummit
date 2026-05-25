/**
 * 展商主体管理（US-088）的共享类型与工具（独立 .ts，避免从 .vue export 在 vue-tsc 下易碎）。
 * 提供空白展商构造、深拷贝、分类 / 审核状态选项码，供 ExhibitorEntitiesPanel 复用。
 */
import type {
  AdminExhibitor,
  AdminExhibitorQr,
  ExhibitorActivityAuditStatus,
  ExhibitorActivityFrontStatus,
  ExhibitorApplicationStatus,
  ExhibitorAuditStatus,
  ExhibitorCategory,
  ExhibitorSyncStatus,
} from '@/types'
import { emptyLangText } from '@/utils/lang'

/** 分类选项码（i18n label key 见 exhibitor.categoryOptions.*）。 */
export const CATEGORY_CODES: ExhibitorCategory[] = [
  'startup',
  'investor',
  'leading',
  'government',
  'university',
]

/** 审核状态选项码（i18n label key 见 exhibitor.auditOptions.*）。 */
export const AUDIT_CODES: ExhibitorAuditStatus[] = ['pending', 'approved', 'rejected']

/** 审核状态 → StatusTag 类型（待审核=警告 / 通过=成功 / 驳回=错误）。 */
export function auditTagType(status: ExhibitorAuditStatus): 'warning' | 'success' | 'error' {
  if (status === 'approved') return 'success'
  if (status === 'rejected') return 'error'
  return 'warning'
}

/** 申请审核状态选项码（US-089，i18n label key 见 exhibitor.applicationStatus.*）。 */
export const APPLICATION_STATUS_CODES: ExhibitorApplicationStatus[] = [
  'pending',
  'following',
  'approved',
  'rejected',
  'closed',
]

/** 申请审核状态 → NTag 类型（待处理=警告 / 跟进中=信息 / 通过=成功 / 驳回=错误 / 关闭=默认）。 */
export function applicationStatusTagType(
  status: ExhibitorApplicationStatus,
): 'warning' | 'info' | 'success' | 'error' | 'default' {
  switch (status) {
    case 'approved':
      return 'success'
    case 'rejected':
      return 'error'
    case 'following':
      return 'info'
    case 'closed':
      return 'default'
    default:
      return 'warning'
  }
}

/** 一键同步状态选项码（US-090，i18n label key 见 exhibitor.syncStatus.*）。 */
export const SYNC_STATUS_CODES: ExhibitorSyncStatus[] = ['success', 'degraded', 'failed']

/** 同步状态 → NTag 类型（成功=成功 / 降级=警告 / 失败=错误）。 */
export function syncStatusTagType(status: ExhibitorSyncStatus): 'success' | 'warning' | 'error' {
  if (status === 'success') return 'success'
  if (status === 'failed') return 'error'
  return 'warning'
}

/** 展商活动审核状态选项码（US-091，复用 exhibitor.auditOptions.* 的 label）。 */
export const ACTIVITY_AUDIT_CODES: ExhibitorActivityAuditStatus[] = ['pending', 'approved', 'rejected']

/** 展商活动前台派生状态选项码（US-091，i18n label key 见 exhibitor.activityStatus.*）。 */
export const ACTIVITY_FRONT_STATUS_CODES: ExhibitorActivityFrontStatus[] = [
  'pending',
  'open',
  'closed',
  'rejected',
]

/**
 * 由 auditStatus + enabled 派生展商活动前台状态（对位 C 侧 ExhibitorActivity.status）。
 * 审核通过且已开启才进入前台展示候选（AC2）。
 */
export function activityFrontStatus(activity: {
  auditStatus: ExhibitorActivityAuditStatus
  enabled: boolean
}): ExhibitorActivityFrontStatus {
  if (activity.auditStatus === 'rejected') return 'rejected'
  if (activity.auditStatus === 'pending') return 'pending'
  return activity.enabled ? 'open' : 'closed'
}

/** 前台派生状态 → NTag 类型（待审核=警告 / 已开启=成功 / 已关闭=默认 / 审核驳回=错误）。 */
export function activityFrontStatusTagType(
  status: ExhibitorActivityFrontStatus,
): 'warning' | 'success' | 'default' | 'error' {
  switch (status) {
    case 'open':
      return 'success'
    case 'rejected':
      return 'error'
    case 'closed':
      return 'default'
    default:
      return 'warning'
  }
}

/** 空白联系二维码（新增二维码条目初值）。 */
export function blankQr(): AdminExhibitorQr {
  return { label: emptyLangText(), image: '' }
}

/** 空白展商（新增抽屉初值）。 */
export function blankExhibitor(): AdminExhibitor {
  return {
    id: '',
    name: emptyLangText(),
    logo: '',
    intro: emptyLangText(),
    category: 'startup',
    auditStatus: 'pending',
    publishStatus: false,
    recommended: false,
    sortOrder: 0,
    venueName: emptyLangText(),
    boothNo: '',
    navNote: emptyLangText(),
    website: '',
    video: '',
    contactName: emptyLangText(),
    contactPhone: '',
    qrs: [],
    benefits: [],
    setupGuideDoc: emptyLangText(),
    boundUserAccount: '',
    sourceExhibitorId: '',
  }
}

/** 深拷贝单个展商（编辑抽屉打开时隔离引用，避免直接改列表项）。 */
export function cloneExhibitor(item: AdminExhibitor): AdminExhibitor {
  return {
    ...item,
    name: { ...item.name },
    intro: { ...item.intro },
    venueName: { ...item.venueName },
    navNote: { ...item.navNote },
    contactName: { ...item.contactName },
    setupGuideDoc: { ...item.setupGuideDoc },
    qrs: item.qrs.map((q) => ({ label: { ...q.label }, image: q.image })),
    benefits: item.benefits.map((b) => ({ ...b })),
  }
}
