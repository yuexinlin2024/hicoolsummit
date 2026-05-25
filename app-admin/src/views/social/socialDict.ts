/**
 * 商务连接管理（US-093）的共享类型码与工具（独立 .ts，避免从 .vue export 在 vue-tsc 下易碎）。
 * 提供目标类型 / 交流类型 / 处理状态 / 决策 / 身份标签选项码、状态 → NTag 类型映射与「close 需原因」判定，
 * 供 SocialIntentionsPanel / SocialContactConfigPanel 复用。
 */
import type {
  CardExchangeStatus,
  ContactAccessStatus,
  IdentityTagCode,
  IntentionTargetType,
  IntentionType,
  SocialDecision,
  SocialIntentionStatus,
} from '@/types'

/** 目标对象类型选项码（i18n label key 见 social.targetTypeOptions.*）。 */
export const INTENTION_TARGET_TYPE_CODES: IntentionTargetType[] = ['user', 'exhibitor', 'activity']

/** 交流类型选项码（i18n label key 见 social.typeOptions.*）。 */
export const INTENTION_TYPE_CODES: IntentionType[] = ['cooperation', 'investment', 'media', 'other']

/** 处理状态选项码（i18n label key 见 social.statusOptions.*）。 */
export const SOCIAL_STATUS_CODES: SocialIntentionStatus[] = [
  'pending',
  'delivered',
  'completed',
  'closed',
]

/** 处理决策选项码（i18n label key 见 social.decisionOptions.*）。 */
export const SOCIAL_DECISION_CODES: SocialDecision[] = ['deliver', 'complete', 'close']

/** 身份标签选项码（与 C 侧 IdentityTagCode 一致；i18n label key 见 social.identityTagOptions.*）。 */
export const IDENTITY_TAG_CODES: IdentityTagCode[] = [
  'entrepreneur',
  'investor',
  'government',
  'enterprise',
  'media',
  'university',
  'audience',
  'other',
]

/** 处理状态 → NTag 类型（待处理=警告 / 已转达=信息 / 已完成=成功 / 已关闭=默认）。 */
export function socialStatusTagType(
  status: SocialIntentionStatus,
): 'warning' | 'info' | 'success' | 'default' {
  switch (status) {
    case 'delivered':
      return 'info'
    case 'completed':
      return 'success'
    case 'closed':
      return 'default'
    default:
      return 'warning'
  }
}

/** 仅 close 决策需要填写原因（关闭原因，后端必填）。 */
export function decisionNeedsReason(decision: SocialDecision): boolean {
  return decision === 'close'
}

/** 由当前状态推导默认处理决策（已处理态回显对应决策，pending / 未知默认转达）。 */
export function statusToDecision(status: SocialIntentionStatus): SocialDecision {
  switch (status) {
    case 'completed':
      return 'complete'
    case 'closed':
      return 'close'
    default:
      return 'deliver'
  }
}

// ───────────────────────── 名片交换申请管理（US-094） ─────────────────────────

/** 名片交换申请状态选项码（i18n label key 见 social.exchangeStatusOptions.*）。 */
export const CARD_EXCHANGE_STATUS_CODES: CardExchangeStatus[] = [
  'pending',
  'agreed',
  'rejected',
  'withdrawn',
]

/** 名片交换申请状态 → NTag 类型（待处理=警告 / 已同意=成功 / 已拒绝=错误 / 已撤回=默认）。 */
export function cardExchangeStatusTagType(
  status: CardExchangeStatus,
): 'warning' | 'success' | 'error' | 'default' {
  switch (status) {
    case 'agreed':
      return 'success'
    case 'rejected':
      return 'error'
    case 'withdrawn':
      return 'default'
    default:
      return 'warning'
  }
}

/** 联系方式授权态 → NTag 类型（已授权=成功 / 已撤销=错误 / 未授权=默认）。 */
export function contactAccessStatusTagType(
  status: ContactAccessStatus,
): 'success' | 'error' | 'default' {
  switch (status) {
    case 'active':
      return 'success'
    case 'revoked':
      return 'error'
    default:
      return 'default'
  }
}
