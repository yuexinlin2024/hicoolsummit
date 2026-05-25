/**
 * 通知视觉派生（US-057）——纯函数，列表与详情共用，保证两页配色/图标/标签一致。
 *
 * AC#3「通知类型按颜色与跳转规则区分」：tone（颜色）/ icon / 标签文案 默认【按 type 派生】，
 * 数据可覆盖 tone/icon（名片申请 pending/approved/rejected 同 type 不同结果态需不同色）。
 * 标签文案走 i18n key（notification.tag.<type>），由组件 t() 取（此处只返回 key，保持 util 纯净）。
 */
import type { Notice, NoticeTone, NoticeType } from '@/types'

/** StatusTag 语义色集合（与 StatusTag 组件 type 联合一致）。 */
export type StatusTagType = 'default' | 'brand' | 'success' | 'warning' | 'error' | 'info'

/** 默认 tone（按 type；canonical 取自原型 notification-detail.html noticeMap 调色板）。 */
const DEFAULT_TONE: Record<NoticeType, NoticeTone> = {
  agenda: 'orange',
  signup: 'green',
  live: 'blue',
  ticket: 'blue',
  invite: 'gray',
  connect: 'blue',
  card_request: 'blue',
  system: 'gray',
}

/** 默认图标语义名（按 type；Icon.vue NAME_MAP）。 */
const DEFAULT_ICON: Record<NoticeType, string> = {
  agenda: 'clock',
  signup: 'checkCircle',
  live: 'live',
  ticket: 'ticket',
  invite: 'users',
  connect: 'exchange',
  card_request: 'exchange',
  system: 'notification',
}

/** 标签文案 i18n key（notification.tag.<type>）。 */
const TAG_LABEL_KEY: Record<NoticeType, string> = {
  agenda: 'notification.tag.agenda',
  signup: 'notification.tag.signup',
  live: 'notification.tag.live',
  ticket: 'notification.tag.ticket',
  invite: 'notification.tag.invite',
  connect: 'notification.tag.connect',
  card_request: 'notification.tag.cardRequest',
  system: 'notification.tag.system',
}

/** tone → StatusTag 语义色（标签复用 StatusTag 组件渲染）。 */
const TONE_TO_STATUS: Record<NoticeTone, StatusTagType> = {
  blue: 'brand',
  green: 'success',
  gray: 'default',
  orange: 'warning',
  red: 'error',
}

/** 通知 tone（数据优先，缺省按 type）。 */
export function noticeTone(notice: Notice): NoticeTone {
  return notice.tone ?? DEFAULT_TONE[notice.type]
}

/** 通知图标语义名（数据优先，缺省按 type）。 */
export function noticeIconName(notice: Notice): string {
  return notice.icon ?? DEFAULT_ICON[notice.type]
}

/** 通知标签文案 i18n key（按 type）。 */
export function noticeTagKey(type: NoticeType): string {
  return TAG_LABEL_KEY[type]
}

/** tone → StatusTag 语义色。 */
export function toneToStatusType(tone: NoticeTone): StatusTagType {
  return TONE_TO_STATUS[tone]
}
