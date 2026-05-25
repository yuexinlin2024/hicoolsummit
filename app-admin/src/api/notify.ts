/**
 * 通知推送域 api（后台 · US-097 通知推送管理）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 *
 * 后端暂无 Admin 通知端点 → 前端按后端 {@see \App\Domain\Notice\NotificationService::create} 入参
 * 与 NotificationType / tone / channel 语义自建 mock 契约 + 端点 URL，待后端补端点后零改签名对接：
 *  - 元信息  ：GET  /admin/notify/meta（mock 便利接口，控页头版本展示）
 *  - 列表    ：GET  /admin/notify/notifications（多维筛选）
 *  - 保存    ：POST /admin/notify/notification/save（空 id → 新增 / 非空 id → 更新；仅持久化不投递）
 *  - 发送    ：POST /admin/notify/notification/send（对位后端 create：写站内通知 + 旁路推送）
 *  - 删除    ：POST /admin/notify/notification/delete（仅未发送可删）
 *
 * 校验镜像后端 create()：类型白名单（八类）、标题 / 内容至少一语种非空、缺少发送对象（自定义对象为空）报错；
 * 站内通知(insite)恒含，系统推送(push/wechat_subscribe/sms)为旁路通道；定时发送须给计划时间。
 * mock 用进程内可变 store 模拟持久化：写即【替换为新数组】（不可变更新）并刷新 version，读返回深拷贝。
 */
import { http, ApiError } from '@/utils/request'
import type {
  AdminNotification,
  NotificationFilter,
  NotificationSaveParams,
  NotificationSaveResult,
  NotificationSendResult,
  NotifyChannel,
  NotifyConfigMeta,
  NotifyTone,
  NotifyType,
} from '@/types'

/** 深拷贝（读取出参用，隔离 mock store 内部引用）。 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/** 生成版本号：yyyy.MM.dd-N（N 为当日保存序号）。 */
function nextVersion(prev: string): string {
  const d = new Date()
  const day = `${d.getFullYear()}.${String(d.getMonth() + 1).padStart(2, '0')}.${String(
    d.getDate(),
  ).padStart(2, '0')}`
  const seq = prev.startsWith(day) ? Number(prev.slice(day.length + 1) || '0') + 1 : 1
  return `${day}-${seq}`
}

/** 当前时间字符串（'Y-m-d H:i:s'，对齐后端 DATETIME 列写入口径）。 */
function now(): string {
  return new Date().toISOString().slice(0, 19).replace('T', ' ')
}

/** 合法通知类型白名单（镜像后端 NotificationType::ALL）。 */
const NOTIFY_TYPES: NotifyType[] = [
  'agenda',
  'signup',
  'live',
  'ticket',
  'invite',
  'connect',
  'card_request',
  'system',
]

/** 类型 → 默认标签语义色（镜像后端 NotificationType::DEFAULT_TONES）。 */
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

/** 发送对象范围 → 预估对象数（mock；真实后端按受众查询实际目标用户数）。 */
const AUDIENCE_ESTIMATE: Record<string, number> = {
  all: 1286,
  audience: 968,
  speaker: 86,
  exhibitor: 142,
  staff: 34,
}

function isValidType(value: string): value is NotifyType {
  return (NOTIFY_TYPES as string[]).includes(value)
}

/** 解析逗号分隔的 user_id 列表为去重正整数串数组（缺省 / 非正整数剔除）。 */
function parseUserIds(value: string): string[] {
  const seen = new Set<string>()
  for (const raw of value.split(/[,，\s]+/)) {
    const trimmed = raw.trim()
    if (/^[0-9]+$/.test(trimmed) && Number(trimmed) > 0) seen.add(trimmed)
  }
  return [...seen]
}

/** 归一投递通道：insite 恒含，追加合法外部通道（push/wechat_subscribe/sms），去重保序（镜像后端 normalizeChannels）。 */
function normalizeChannels(value: NotifyChannel[]): NotifyChannel[] {
  const out: NotifyChannel[] = ['insite']
  for (const ch of value) {
    if ((['push', 'wechat_subscribe', 'sms'] as NotifyChannel[]).includes(ch) && !out.includes(ch)) {
      out.push(ch)
    }
  }
  return out
}

/** tone 归一：合法枚举原样、'' 或非法 → ''（'' 表示渲染时按类型默认色取，对位 DEFAULT_TONES）。 */
function resolveTone(tone: string): NotifyTone | '' {
  if ((['blue', 'green', 'gray', 'orange', 'red'] as string[]).includes(tone)) {
    return tone as NotifyTone
  }
  return ''
}

/** 预估送达对象数：自定义按有效 user_id 数，其余按受众范围估算。 */
function estimateRecipients(audienceType: string, targetUserIds: string): number {
  if (audienceType === 'custom') return parseUserIds(targetUserIds).length
  return AUDIENCE_ESTIMATE[audienceType] ?? 0
}

// —— mock 种子：覆盖边界（已发送 / 定时待发 / 草稿、站内 vs 多通道、全员 vs 自定义、zh·en、含 / 不含发送时间）——
const initialNotifications: AdminNotification[] = [
  {
    id: '1',
    type: 'system',
    title: { zh: 'HICOOL 2026 峰会开幕提醒', en: 'HICOOL 2026 Summit Opening Reminder' },
    content: {
      zh: '峰会将于 6 月 28 日上午 9:00 在北京经开区开幕，请提前规划行程。',
      en: 'The summit opens at 9:00 AM on June 28 in BDA, Beijing. Plan your trip ahead.',
    },
    tone: 'gray',
    link: '',
    targetPage: '/pages/home/index',
    channels: ['insite', 'push'],
    audienceType: 'all',
    targetUserIds: '',
    sendMode: 'immediate',
    sendAt: '',
    status: 'sent',
    sent: true,
    recipientCount: 1286,
    sentAt: '2026-05-20 10:05:00',
    createdAt: '2026-05-20 09:50:00',
    updatedAt: '2026-05-20 10:05:00',
  },
  {
    id: '2',
    type: 'signup',
    title: { zh: '报名确认通知', en: 'Registration Confirmed' },
    content: {
      zh: '您已成功报名「大模型应用实践」分论坛，请准时参会。',
      en: 'You have registered for the "LLM Practice" sub-forum. See you there.',
    },
    tone: 'green',
    link: '/pages/activity/detail?id=12',
    targetPage: '',
    channels: ['insite', 'wechat_subscribe', 'sms'],
    audienceType: 'audience',
    targetUserIds: '',
    sendMode: 'scheduled',
    sendAt: '2026-06-27 18:00:00',
    status: 'scheduled',
    sent: false,
    recipientCount: 968,
    sentAt: '',
    createdAt: '2026-05-22 14:20:00',
    updatedAt: '2026-05-22 14:20:00',
  },
  {
    id: '3',
    type: 'live',
    title: { zh: '主舞台直播即将开始', en: 'Main Stage Live Starting Soon' },
    content: {
      zh: '开幕主论坛直播 10 分钟后开始，点击进入观看。',
      en: 'The opening keynote live stream starts in 10 minutes. Tap to watch.',
    },
    tone: 'orange',
    link: '',
    targetPage: '/pages/activity/live',
    channels: ['insite', 'push', 'wechat_subscribe'],
    audienceType: 'all',
    targetUserIds: '',
    sendMode: 'immediate',
    sendAt: '',
    status: 'draft',
    sent: false,
    recipientCount: 1286,
    sentAt: '',
    createdAt: '2026-05-23 11:00:00',
    updatedAt: '2026-05-23 11:00:00',
  },
  {
    id: '4',
    type: 'connect',
    title: { zh: '您有一条新的交流意向', en: 'New Connection Intention' },
    content: {
      zh: '王小明希望与您交流，运营已为您转达，请在商务连接中查看。',
      en: 'Wang Xiaoming wants to connect; the team has forwarded it. Check Connections.',
    },
    tone: '',
    link: '/pages/social/message-list',
    targetPage: '',
    channels: ['insite'],
    audienceType: 'custom',
    targetUserIds: '101, 103, 208',
    sendMode: 'immediate',
    sendAt: '',
    status: 'draft',
    sent: false,
    recipientCount: 3,
    sentAt: '',
    createdAt: '2026-05-24 16:30:00',
    updatedAt: '2026-05-24 16:30:00',
  },
  {
    id: '5',
    type: 'ticket',
    title: { zh: '门票领取提醒', en: 'Ticket Pickup Reminder' },
    content: {
      zh: '您的 VIP 门票已就绪，请在「我的门票」中查看入场二维码。',
      en: 'Your VIP ticket is ready. View the entry QR code in "My Tickets".',
    },
    tone: 'blue',
    link: '',
    targetPage: '/pages/ticket/my-ticket',
    channels: ['insite', 'sms'],
    audienceType: 'exhibitor',
    targetUserIds: '',
    sendMode: 'immediate',
    sendAt: '',
    status: 'sent',
    sent: true,
    recipientCount: 142,
    sentAt: '2026-05-21 09:00:00',
    createdAt: '2026-05-21 08:40:00',
    updatedAt: '2026-05-21 09:00:00',
  },
]

const store: {
  version: string
  notifications: AdminNotification[]
  idSeq: number
} = {
  version: '2026.05.25-1',
  notifications: clone(initialNotifications),
  idSeq: initialNotifications.length,
}

function bumpVersion(): void {
  store.version = nextVersion(store.version)
}

/** 校验并归一保存入参为可落库字段（镜像后端 create() 的边界校验，违规抛 ApiError）。 */
function buildFields(params: NotificationSaveParams): {
  type: NotifyType
  title: { zh: string; en: string }
  content: { zh: string; en: string }
  tone: NotifyTone | ''
  link: string
  targetPage: string
  channels: NotifyChannel[]
  audienceType: NotificationSaveParams['audienceType']
  targetUserIds: string
  sendMode: NotificationSaveParams['sendMode']
  sendAt: string
  recipientCount: number
} {
  const type = String(params.type).trim()
  if (!isValidType(type)) throw new ApiError('未知的通知类型')

  const titleZh = (params.title?.zh ?? '').trim()
  const titleEn = (params.title?.en ?? '').trim()
  if (titleZh === '' && titleEn === '') throw new ApiError('通知标题不能为空')

  const contentZh = (params.content?.zh ?? '').trim()
  const contentEn = (params.content?.en ?? '').trim()
  if (contentZh === '' && contentEn === '') throw new ApiError('通知内容不能为空')

  const audienceType = params.audienceType
  const targetUserIds = (params.targetUserIds ?? '').trim()
  if (audienceType === 'custom' && parseUserIds(targetUserIds).length === 0) {
    throw new ApiError('请填写发送对象 user_id')
  }

  const sendMode = params.sendMode
  const sendAt = (params.sendAt ?? '').trim()
  if (sendMode === 'scheduled' && sendAt === '') throw new ApiError('请选择计划发送时间')

  return {
    type,
    title: { zh: titleZh, en: titleEn },
    content: { zh: contentZh, en: contentEn },
    tone: resolveTone(String(params.tone ?? '')),
    link: (params.link ?? '').trim(),
    targetPage: (params.targetPage ?? '').trim(),
    channels: normalizeChannels(params.channels ?? []),
    audienceType,
    targetUserIds: audienceType === 'custom' ? targetUserIds : '',
    sendMode,
    sendAt: sendMode === 'scheduled' ? sendAt : '',
    recipientCount: estimateRecipients(audienceType, targetUserIds),
  }
}

// ───────────────────────── 元信息 ─────────────────────────

/** 通知域配置元信息（版本号），供页头展示。 */
export function getNotifyMeta(): Promise<NotifyConfigMeta> {
  return http<NotifyConfigMeta>({
    url: '/admin/notify/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

// ───────────────────────── 通知列表 ─────────────────────────

/** 通知推送列表（按筛选；按 createdAt、id 倒序）。 */
export function getNotifications(
  filter: Partial<NotificationFilter> = {},
): Promise<AdminNotification[]> {
  return http<AdminNotification[]>({
    url: '/admin/notify/notifications',
    params: { ...filter },
    mock: () => {
      const keyword = (filter.keyword ?? '').trim().toLowerCase()
      const type = (filter.type ?? '').trim()
      const channel = (filter.channel ?? '').trim()
      const status = (filter.status ?? '').trim()
      const list = store.notifications.filter((n) => {
        if (type && n.type !== type) return false
        if (channel && !n.channels.includes(channel as NotifyChannel)) return false
        if (status && n.status !== status) return false
        if (keyword) {
          const hay = `${n.title.zh} ${n.title.en}`.toLowerCase()
          if (!hay.includes(keyword)) return false
        }
        return true
      })
      const sorted = [...list].sort((a, b) => {
        if (a.createdAt !== b.createdAt) return a.createdAt < b.createdAt ? 1 : -1
        return Number(a.id) < Number(b.id) ? 1 : -1
      })
      return clone(sorted)
    },
  })
}

/**
 * 保存通知（空 id → 新增 / 非空 id → 更新；仅持久化配置，不投递）。
 * 已发送的通知不可再编辑。
 */
export function saveNotification(
  params: NotificationSaveParams,
): Promise<NotificationSaveResult> {
  return http<NotificationSaveResult>({
    url: '/admin/notify/notification/save',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => {
      const fields = buildFields(params)
      const id = params.id.trim()
      const status = fields.sendMode === 'scheduled' ? 'scheduled' : 'draft'

      if (id === '') {
        store.idSeq += 1
        const newId = String(store.idSeq)
        const created: AdminNotification = {
          id: newId,
          ...fields,
          status,
          sent: false,
          sentAt: '',
          createdAt: now(),
          updatedAt: now(),
        }
        store.notifications = [...store.notifications, created]
        bumpVersion()
        return { id: newId }
      }

      const index = store.notifications.findIndex((n) => n.id === id)
      if (index < 0) throw new ApiError('通知不存在')
      if (store.notifications[index].sent) throw new ApiError('该通知已发送，不可修改')
      const next: AdminNotification = {
        ...store.notifications[index],
        ...fields,
        status,
        updatedAt: now(),
      }
      store.notifications = store.notifications.map((n, i) => (i === index ? next : n))
      bumpVersion()
      return { id }
    },
  })
}

/**
 * 立即发送通知（对位后端 NotificationService::create：写站内通知 + 旁路推送）。
 * 已发送的不可重复发送；发送后置为 sent，回写实际送达数与发送时间。
 */
export function sendNotification(id: string): Promise<NotificationSendResult> {
  return http<NotificationSendResult>({
    url: '/admin/notify/notification/send',
    method: 'POST',
    data: { id },
    loading: true,
    mock: () => {
      const index = store.notifications.findIndex((n) => n.id === id)
      if (index < 0) throw new ApiError('通知不存在')
      const target = store.notifications[index]
      if (target.sent) throw new ApiError('该通知已发送，不可重复发送')

      const titleEmpty = target.title.zh.trim() === '' && target.title.en.trim() === ''
      if (titleEmpty) throw new ApiError('通知标题不能为空')
      const contentEmpty = target.content.zh.trim() === '' && target.content.en.trim() === ''
      if (contentEmpty) throw new ApiError('通知内容不能为空')
      if (target.audienceType === 'custom' && parseUserIds(target.targetUserIds).length === 0) {
        throw new ApiError('缺少发送对象')
      }

      const channels = normalizeChannels(target.channels)
      const recipientCount = estimateRecipients(target.audienceType, target.targetUserIds)
      const sentAt = now()
      const next: AdminNotification = {
        ...target,
        channels,
        recipientCount,
        status: 'sent',
        sent: true,
        sentAt,
        updatedAt: sentAt,
      }
      store.notifications = store.notifications.map((n, i) => (i === index ? next : n))
      bumpVersion()
      return { id, sent: true, recipientCount, channels, sentAt }
    },
  })
}

/** 删除通知（仅未发送可删；已发送为留痕记录不可删）。 */
export function deleteNotification(id: string): Promise<{ id: string }> {
  return http<{ id: string }>({
    url: '/admin/notify/notification/delete',
    method: 'POST',
    data: { id },
    loading: true,
    mock: () => {
      const found = store.notifications.find((n) => n.id === id)
      if (!found) throw new ApiError('通知不存在')
      if (found.sent) throw new ApiError('已发送的通知不可删除')
      store.notifications = store.notifications.filter((n) => n.id !== id)
      bumpVersion()
      return { id }
    },
  })
}
