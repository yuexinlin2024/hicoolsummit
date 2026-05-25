/**
 * 票务域 api（后台 · US-087 票种配置与第三方映射）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端票务域写接口（hc_ticket_type）：
 *  - 元信息    ：GET      /admin/ticket/meta
 *  - 票种配置  ：GET/PUT  /admin/ticket/types
 *  - 异常映射  ：GET      /admin/ticket/mapping-exceptions
 * mock 用进程内可变 store 模拟持久化：保存即【替换为新数组】（不可变更新）并刷新 version，
 * 读取一律返回深拷贝（隔离 store 内部引用）并按 sortOrder 升序。
 * 初值镜像 C 侧 app/mock/ticket.mock.ts 的票种，保证后台录入形态 = 前台消费契约。
 */
import { http } from '@/utils/request'
import type {
  AdminTicketType,
  TicketConfigMeta,
  TicketConfigSaveResult,
  TicketMappingException,
} from '@/types'

/** 深拷贝（读取出参用，隔离 mock store 内部引用）。 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/** 生成版本号：yyyy.MM.dd-N（N 为当日保存序号，控制前台缓存失效）。 */
function nextVersion(prev: string): string {
  const now = new Date()
  const day = `${now.getFullYear()}.${String(now.getMonth() + 1).padStart(2, '0')}.${String(
    now.getDate(),
  ).padStart(2, '0')}`
  const seq = prev.startsWith(day) ? Number(prev.slice(day.length + 1) || '0') + 1 : 1
  return `${day}-${seq}`
}

/** mock 初始票种（镜像 C 侧 ticket.mock.ts；theme 全字段给值，badgeColor 为后台超集）。 */
const initialTypes: AdminTicketType[] = [
  {
    id: 'tt_general',
    name: { zh: '观众票', en: 'General Pass' },
    code: 'GENERAL',
    supplierTicketCode: 'SUP-GEN-000',
    description: { zh: '免费观众票，开放报名领取', en: 'Free general admission pass' },
    benefits: [
      { zh: '主论坛（闭门会除外）', en: 'Main forum (excl. closed sessions)' },
      { zh: '分舞台活动', en: 'Stage activities' },
      { zh: '全展区通行', en: 'All-area exhibition access' },
    ],
    theme: { primary: '#2563eb', gradient: ['#2563eb', '#4f46e5'], textColor: '#ffffff', badgeColor: '#93c5fd' },
    defaultRoleCode: 'audience',
    enabled: true,
    sortOrder: 1,
  },
  {
    id: 'tt_vip',
    name: { zh: 'VIP贵宾票', en: 'VIP Guest Pass' },
    code: 'VIP',
    supplierTicketCode: 'SUP-VIP-001',
    description: { zh: '尊享开幕式与专属权益', en: 'Premium access with exclusive perks' },
    benefits: [
      { zh: '开幕式', en: 'Opening ceremony' },
      { zh: '主论坛（闭门会除外）', en: 'Main forum (excl. closed sessions)' },
      { zh: '全展区通行', en: 'All-area exhibition access' },
      { zh: '每日一份商务简餐', en: 'Daily business meal' },
      { zh: '下届购票8折', en: '20% off next year' },
    ],
    theme: { primary: '#7c3aed', gradient: ['#7c3aed', '#4f46e5'], textColor: '#ffffff', badgeColor: '#facc15' },
    defaultRoleCode: 'guest',
    enabled: true,
    sortOrder: 2,
  },
  {
    id: 'tt_exhibitor',
    name: { zh: '展商票', en: 'Exhibitor Pass' },
    code: 'EXHIBITOR',
    supplierTicketCode: 'SUP-EXH-005',
    description: { zh: '展商主体专属，含展区布展通行', en: 'For exhibitors, incl. booth setup access' },
    benefits: [
      { zh: '展区全程通行', en: 'Full expo access' },
      { zh: '布展与撤展时段入场', en: 'Setup & teardown access' },
    ],
    theme: { primary: '#b45309', gradient: ['#b45309', '#d97706'], textColor: '#fffbeb', badgeColor: '#fcd34d' },
    defaultRoleCode: 'exhibitor',
    enabled: true,
    sortOrder: 3,
  },
  {
    id: 'tt_guest',
    name: { zh: '嘉宾票', en: 'Guest Pass' },
    code: 'GUEST',
    supplierTicketCode: 'SUP-GUEST-003',
    description: { zh: '受邀嘉宾专属票，走默认票面主题', en: 'Invited-guest pass with default ticket theme' },
    benefits: [{ zh: '全场通行', en: 'All-area access' }],
    theme: { primary: '#4f46e5', gradient: ['#4f46e5', '#7c3aed'], textColor: '#ffffff', badgeColor: '#c7d2fe' },
    defaultRoleCode: 'guest',
    enabled: true,
    sortOrder: 4,
  },
  {
    id: 'tt_staff',
    name: { zh: '工作人员票', en: 'Staff Pass' },
    code: 'STAFF',
    // 故意留空：演示「供应商内部标识缺失」→ 走默认票面兜底并进异常映射记录。
    supplierTicketCode: '',
    description: { zh: '内部工作人员通行票', en: 'Internal staff access pass' },
    benefits: [{ zh: '全区通行', en: 'All-areas access' }],
    theme: { primary: '#0f766e', gradient: ['#0f766e', '#0891b2'], textColor: '#ffffff', badgeColor: '#5eead4' },
    defaultRoleCode: 'staff',
    enabled: false,
    sortOrder: 5,
  },
]

/** mock 初始异常映射记录（只读；典型第三方映射失败场景）。 */
const initialExceptions: TicketMappingException[] = [
  {
    id: 'ex-1',
    ticketName: { zh: '工作人员票', en: 'Staff Pass' },
    supplierTicketCode: '',
    reason: { zh: '供应商内部标识未配置，已回退默认票面', en: 'Supplier code missing; fell back to default ticket theme' },
    occurredAt: '2026-05-23 09:12',
    resolved: false,
  },
  {
    id: 'ex-2',
    ticketName: { zh: '早鸟票', en: 'Early Bird Pass' },
    supplierTicketCode: 'SUP-EARLY-099',
    reason: { zh: '供应商未返回匹配票种（映射码不存在）', en: 'Supplier returned no matching ticket (unknown code)' },
    occurredAt: '2026-05-23 14:38',
    resolved: false,
  },
  {
    id: 'ex-3',
    ticketName: { zh: '标准观众票', en: 'Standard Pass' },
    supplierTicketCode: 'SUP-STD-002',
    reason: { zh: '同一供应商码映射到多个票种，已人工修正', en: 'Duplicate supplier-code mapping; resolved manually' },
    occurredAt: '2026-05-22 18:05',
    resolved: true,
  },
]

/** 进程内可变 store（mock 持久化模拟）。每次保存替换为新数组（不可变更新）。 */
const store: {
  version: string
  types: AdminTicketType[]
  exceptions: TicketMappingException[]
} = {
  version: '2026.05.24-1',
  types: clone(initialTypes),
  exceptions: clone(initialExceptions),
}

function bumpVersion(): TicketConfigSaveResult {
  store.version = nextVersion(store.version)
  return { version: store.version }
}

/** 票务配置元信息（版本号），供页头展示。 */
export function getTicketMeta(): Promise<TicketConfigMeta> {
  return http<TicketConfigMeta>({
    url: '/admin/ticket/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

/** 读取票种列表（按 sortOrder 升序）。 */
export function getTicketTypes(): Promise<AdminTicketType[]> {
  return http<AdminTicketType[]>({
    url: '/admin/ticket/types',
    mock: () => clone(store.types).sort((a, b) => a.sortOrder - b.sortOrder),
  })
}

/** 保存票种列表（整表覆盖，刷新 version）。 */
export function saveTicketTypes(items: AdminTicketType[]): Promise<TicketConfigSaveResult> {
  return http<TicketConfigSaveResult>({
    url: '/admin/ticket/types',
    method: 'PUT',
    data: { items },
    loading: true,
    mock: () => {
      store.types = clone(items)
      return bumpVersion()
    },
  })
}

/** 读取异常映射记录（按发生时间倒序）。 */
export function getMappingExceptions(): Promise<TicketMappingException[]> {
  return http<TicketMappingException[]>({
    url: '/admin/ticket/mapping-exceptions',
    mock: () => clone(store.exceptions).sort((a, b) => b.occurredAt.localeCompare(a.occurredAt)),
  })
}
