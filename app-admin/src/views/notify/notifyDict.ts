/**
 * 通知推送域展示字典（US-097）：类型 / 标签色 / 状态 → Naive 标签类型映射 + 默认色派生。
 * 纯映射函数，供 NotifyPushPanel 渲染列表标签复用（共享逻辑放独立 .ts，勿从 .vue export）。
 * DEFAULT_TONES 为展示副本，与 api/notify.ts 内自包含的同名映射对位（api mock 自包含、不反向依赖 views）。
 */
import type { NotifyStatus, NotifyTone, NotifyType } from '@/types'

/** 类型 → 默认标签语义色（镜像后端 NotificationType::DEFAULT_TONES；展示用副本）。 */
const DEFAULT_TONES: Record<NotifyType, NotifyTone> = {
  agenda: 'blue',
  signup: 'green',
  live: 'orange',
  ticket: 'blue',
  invite: 'gray',
  connect: 'blue',
  card_request: 'blue',
  system: 'gray',
}

/** 取通知的展示色：显式 tone 优先，'' 回退按类型默认色。 */
export function displayTone(type: NotifyType, tone: NotifyTone | ''): NotifyTone {
  return tone !== '' ? tone : (DEFAULT_TONES[type] ?? 'gray')
}

/** 语义色 → Naive NTag 类型（驱动类型标签配色）。 */
export function toneTagType(tone: NotifyTone): 'default' | 'success' | 'info' | 'warning' | 'error' {
  switch (tone) {
    case 'green':
      return 'success'
    case 'blue':
      return 'info'
    case 'orange':
      return 'warning'
    case 'red':
      return 'error'
    default:
      return 'default'
  }
}

/** 状态 → Naive NTag 类型（草稿=default / 定时待发=warning / 已发送=success）。 */
export function statusTagType(status: NotifyStatus): 'default' | 'success' | 'warning' {
  switch (status) {
    case 'sent':
      return 'success'
    case 'scheduled':
      return 'warning'
    default:
      return 'default'
  }
}
