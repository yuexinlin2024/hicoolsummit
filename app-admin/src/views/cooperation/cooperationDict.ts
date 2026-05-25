/**
 * 合作申请管理（US-092）的共享类型与工具（独立 .ts，避免从 .vue export 在 vue-tsc 下易碎）。
 * 提供申请类型 / 审核状态 / 决策 / 时间线动作选项码、状态 → NTag 类型映射与入口深拷贝，
 * 供 CooperationApplicationsPanel / CooperationEntriesPanel 复用。
 */
import type {
  ApplicationType,
  CooperationDecision,
  CooperationEntryConfig,
  CooperationStatus,
} from '@/types'

/** 申请类型选项码（i18n label key 见 cooperation.typeOptions.*）。 */
export const APPLICATION_TYPE_CODES: ApplicationType[] = [
  'become_exhibitor',
  'roadshow',
  'product',
  'sponsor',
]

/** 审核 / 跟进状态选项码（i18n label key 见 cooperation.statusOptions.*）。 */
export const COOPERATION_STATUS_CODES: CooperationStatus[] = [
  'pending',
  'following',
  'approved',
  'rejected',
  'closed',
]

/** 审核决策选项码（i18n label key 见 cooperation.decisionOptions.*）。 */
export const DECISION_CODES: CooperationDecision[] = ['follow', 'approve', 'reject', 'close']

/** 时间线动作选项码（i18n label key 见 cooperation.logAction.*）。 */
export const LOG_ACTION_CODES = ['audit', 'assign', 'contact', 'remark'] as const

/** 审核 / 跟进状态 → NTag 类型（待处理=警告 / 跟进中=信息 / 通过=成功 / 驳回=错误 / 关闭=默认）。 */
export function cooperationStatusTagType(
  status: CooperationStatus,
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

/** 仅 reject / close 决策需要原因输入（reject 必填、close 可选）。 */
export function decisionNeedsReason(decision: CooperationDecision): boolean {
  return decision === 'reject' || decision === 'close'
}

/** 深拷贝单个入口（编辑抽屉打开时隔离引用，避免直接改列表项）。 */
export function cloneEntry(entry: CooperationEntryConfig): CooperationEntryConfig {
  return {
    ...entry,
    title: { ...entry.title },
    subtitle: { ...entry.subtitle },
    helpText: { ...entry.helpText },
  }
}
