/**
 * 合作域 api（后台 · US-092 合作申请管理）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端合作域写接口（hc_cooperation_*）：
 *  - 申请列表  ：GET  /admin/cooperation/applications
 *  - 申请详情  ：GET  /admin/cooperation/application
 *  - 审核状态写：POST /admin/cooperation/audit      （decision: follow/approve/reject/close）
 *  - 分配跟进人：POST /admin/cooperation/assign
 *  - 记录跟进  ：POST /admin/cooperation/follow      （remark + 可选 contact 刷新联系时间）
 *  - 入口配置  ：GET  /admin/cooperation/entries、POST /admin/cooperation/entry/save
 * mock 用进程内可变 store 模拟持久化：写操作即【不可变替换】并刷新 version、追加时间线，
 * 读取一律返回深拷贝（隔离 store 内部引用）。业务规则（决策映射 / 必填 / 类型合法性 / 首次联系时间）
 * 镜像后端 {@see \App\Domain\Cooperation\CooperationAdminService}，错误以 ApiError 抛出供请求层统一提示。
 */
import { http, ApiError } from '@/utils/request'
import type {
  ApplicationType,
  CooperationApplication,
  CooperationApplicationDetail,
  CooperationApplicationFilter,
  CooperationAssignResult,
  CooperationAssignee,
  CooperationAuditParams,
  CooperationAuditResult,
  CooperationConfigMeta,
  CooperationDecision,
  CooperationEntryConfig,
  CooperationEntrySaveResult,
  CooperationFollowLog,
  CooperationFollowParams,
  CooperationFollowResult,
  CooperationStatus,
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

/** 当前时间字符串（'Y-m-d H:i:s'，对齐后端 DATETIME 列写入口径）。 */
function now(): string {
  return new Date().toISOString().slice(0, 19).replace('T', ' ')
}

/** 合法申请类型（对齐前端 ApplicationType + 后端 APPLICATION_TYPES）。 */
const APPLICATION_TYPES: ApplicationType[] = ['become_exhibitor', 'roadshow', 'product', 'sponsor']

/** 审核决策 → 目标状态（镜像后端 CooperationAdminService::DECISIONS）。 */
const DECISIONS: Record<CooperationDecision, CooperationStatus> = {
  follow: 'following',
  approve: 'approved',
  reject: 'rejected',
  close: 'closed',
}

/** 模拟当前登录运营 user_id（真实后端取 currentUserId()，mock 固定为某运营便于名称解析）。 */
const MOCK_OPERATOR_ID = '201'

/** mock 跟进人 / 运营列表（供分配下拉 + 处理人 / 跟进人名称解析）。 */
const initialAssignees: CooperationAssignee[] = [
  { userId: '201', name: '王运营' },
  { userId: '202', name: '李商务' },
  { userId: '203', name: '张拓展' },
]

/** mock 初始合作入口配置（镜像 C 侧 cooperation.mock.ts 四入口文案 / 排序；subtitle = C 侧 desc）。 */
const initialEntries: CooperationEntryConfig[] = [
  {
    id: 'ce_1',
    type: 'become_exhibitor',
    title: { zh: '成为峰会展商', en: 'Become an Exhibitor' },
    subtitle: {
      zh: '申请展位，展示您的产品与服务',
      en: 'Apply for a booth to showcase your products and services',
    },
    helpText: {
      zh: '提交后主办方将在 3 个工作日内与您联系确认展位。',
      en: 'Our team will contact you within 3 business days to confirm your booth.',
    },
    icon: 'briefcase',
    link: '/pages/cooperation/exhibitor',
    visible: true,
    sortOrder: 1,
  },
  {
    id: 'ce_2',
    type: 'roadshow',
    title: { zh: '参加项目路演', en: 'Join the Roadshow' },
    subtitle: {
      zh: '展示项目，对接投资人与合作伙伴',
      en: 'Pitch your project to investors and partners',
    },
    helpText: { zh: '', en: '' },
    icon: 'users',
    link: '/pages/cooperation/roadshow',
    visible: true,
    sortOrder: 2,
  },
  {
    id: 'ce_3',
    type: 'product',
    title: { zh: '发布新产品', en: 'Launch a New Product' },
    subtitle: {
      zh: '在峰会上发布新产品，获取曝光',
      en: 'Debut your new product at the summit for exposure',
    },
    helpText: { zh: '', en: '' },
    icon: 'target',
    link: '/pages/cooperation/product',
    visible: true,
    sortOrder: 3,
  },
  {
    id: 'ce_4',
    type: 'sponsor',
    title: { zh: '成为合作伙伴', en: 'Become a Partner' },
    subtitle: { zh: '赞助峰会，提升品牌影响力', en: 'Sponsor the summit to boost your brand influence' },
    helpText: { zh: '', en: '' },
    icon: 'star',
    link: '/pages/cooperation/sponsor',
    visible: true,
    sortOrder: 4,
  },
]

/**
 * mock 初始合作申请（覆盖 4 类型 × 全状态 + payload + 联系字段 + 跟进人 + 联系时间），
 * 便于演示按类型 / 状态 / 跟进人筛选、审核流转、分配跟进人与联系时间回写。
 */
const initialApplications: CooperationApplication[] = [
  {
    id: 'coop_1',
    applicationType: 'become_exhibitor',
    contentPayload: {
      boothArea: '18㎡（标准展位）',
      bizDirection: '人工智能',
      message: '希望参展并寻求供应链与渠道合作，预计携带 3 款新品现场演示。',
    },
    contactName: '张明',
    contactMobile: '13900002222',
    contactEmail: 'zhangming@zhilian.com',
    contactCompany: '智链科技有限公司',
    submitterUserId: '1001',
    status: 'pending',
    rejectReason: '',
    followRemark: '',
    assigneeUserId: '',
    firstContactAt: '',
    lastContactAt: '',
    processedAt: '',
    processedBy: '',
    createdAt: '2026-05-20 09:12:00',
    updatedAt: '2026-05-20 09:12:00',
  },
  {
    id: 'coop_2',
    applicationType: 'roadshow',
    contentPayload: {
      projectName: '云图智能数据中台',
      stage: 'A 轮',
      financing: '3000 万人民币',
      message: '寻求与产业方对接，路演时段希望安排在主舞台。',
    },
    contactName: '李华',
    contactMobile: '13700003333',
    contactEmail: 'lihua@yuntu.io',
    contactCompany: '云图数据',
    submitterUserId: '1002',
    status: 'following',
    rejectReason: '',
    followRemark: '已电话沟通，等待补充商业计划书。',
    assigneeUserId: '201',
    firstContactAt: '2026-05-21 10:00:00',
    lastContactAt: '2026-05-22 15:30:00',
    processedAt: '2026-05-21 09:40:00',
    processedBy: '201',
    createdAt: '2026-05-19 03:40:00',
    updatedAt: '2026-05-22 15:30:00',
  },
  {
    id: 'coop_3',
    applicationType: 'product',
    contentPayload: {
      productName: '新一代储能一体机',
      scale: '100人以上',
      message: '计划在峰会期间举办新品发布会，需要媒体支持。',
    },
    contactName: '陈静',
    contactMobile: '13600004444',
    contactEmail: 'chenjing@greenpower.com',
    contactCompany: '绿能科技',
    submitterUserId: '1003',
    status: 'approved',
    rejectReason: '',
    followRemark: '已确认发布会时间与场地，进入执行阶段。',
    assigneeUserId: '202',
    firstContactAt: '2026-05-16 11:00:00',
    lastContactAt: '2026-05-18 16:20:00',
    processedAt: '2026-05-18 16:20:00',
    processedBy: '202',
    createdAt: '2026-05-15 06:25:00',
    updatedAt: '2026-05-18 16:20:00',
  },
  {
    id: 'coop_4',
    applicationType: 'sponsor',
    contentPayload: {
      sponsorLevel: '钻石赞助',
      budget: '面议',
      message: '希望获得主舞台冠名与展区核心位置。',
    },
    contactName: '赵强',
    contactMobile: '13500005555',
    contactEmail: '',
    contactCompany: '某品牌方',
    submitterUserId: '',
    status: 'rejected',
    rejectReason: '赞助权益与本届峰会档期冲突，建议关注下届合作。',
    followRemark: '',
    assigneeUserId: '203',
    firstContactAt: '2026-05-14 14:00:00',
    lastContactAt: '2026-05-14 14:00:00',
    processedAt: '2026-05-15 09:00:00',
    processedBy: '203',
    createdAt: '2026-05-14 08:00:00',
    updatedAt: '2026-05-15 09:00:00',
  },
  {
    id: 'coop_5',
    applicationType: 'become_exhibitor',
    contentPayload: {
      boothArea: '9㎡（标准展位）',
      bizDirection: '其他',
      message: '申请人已主动撤回，转线下洽谈。',
    },
    contactName: '孙琳',
    contactMobile: '13400006666',
    contactEmail: 'sunlin@oldco.com',
    contactCompany: '旧合作企业',
    submitterUserId: '1005',
    status: 'closed',
    rejectReason: '',
    followRemark: '申请人主动撤回，已关闭。',
    assigneeUserId: '',
    firstContactAt: '',
    lastContactAt: '',
    processedAt: '2026-05-13 10:00:00',
    processedBy: '201',
    createdAt: '2026-05-12 10:30:00',
    updatedAt: '2026-05-13 10:00:00',
  },
]

/** mock 初始时间线（覆盖审核 / 分配 / 联系 / 备注四类动作，演示详情时间线）。 */
const initialFollowLogs: CooperationFollowLog[] = [
  {
    id: 'cl_1',
    applicationId: 'coop_2',
    operatorUserId: '201',
    action: 'assign',
    statusFrom: '',
    statusTo: '',
    remark: '',
    createdAt: '2026-05-21 09:40:00',
  },
  {
    id: 'cl_2',
    applicationId: 'coop_2',
    operatorUserId: '201',
    action: 'audit',
    statusFrom: 'pending',
    statusTo: 'following',
    remark: '',
    createdAt: '2026-05-21 09:41:00',
  },
  {
    id: 'cl_3',
    applicationId: 'coop_2',
    operatorUserId: '201',
    action: 'contact',
    statusFrom: '',
    statusTo: '',
    remark: '已电话沟通，等待补充商业计划书。',
    createdAt: '2026-05-22 15:30:00',
  },
  {
    id: 'cl_4',
    applicationId: 'coop_3',
    operatorUserId: '202',
    action: 'audit',
    statusFrom: 'pending',
    statusTo: 'approved',
    remark: '',
    createdAt: '2026-05-18 16:20:00',
  },
  {
    id: 'cl_5',
    applicationId: 'coop_4',
    operatorUserId: '203',
    action: 'audit',
    statusFrom: 'pending',
    statusTo: 'rejected',
    remark: '赞助权益与本届峰会档期冲突，建议关注下届合作。',
    createdAt: '2026-05-15 09:00:00',
  },
]

/** 进程内可变 store（mock 持久化模拟）。每次写操作替换为新数组（不可变更新）。 */
const store: {
  version: string
  applications: CooperationApplication[]
  followLogs: CooperationFollowLog[]
  entries: CooperationEntryConfig[]
  assignees: CooperationAssignee[]
  logSeq: number
} = {
  version: '2026.05.25-1',
  applications: clone(initialApplications),
  followLogs: clone(initialFollowLogs),
  entries: clone(initialEntries),
  assignees: clone(initialAssignees),
  logSeq: initialFollowLogs.length,
}

function bumpVersion(): void {
  store.version = nextVersion(store.version)
}

/** 备注归一：trim + 限长 1000；空 → null（对齐后端 clampRemark）。 */
function clampRemark(value: string): string | null {
  const text = value.trim()
  if (text === '') return null
  return text.slice(0, 1000)
}

/** 追加一条时间线记录。 */
function appendLog(
  applicationId: string,
  action: string,
  remark: string | null,
  statusFrom: string,
  statusTo: string,
): void {
  store.logSeq += 1
  store.followLogs = [
    ...store.followLogs,
    {
      id: `cl_${store.logSeq}`,
      applicationId,
      operatorUserId: MOCK_OPERATOR_ID,
      action,
      statusFrom,
      statusTo,
      remark: remark ?? '',
      createdAt: now(),
    },
  ]
}

// ───────────────────────── 元信息 ─────────────────────────

/** 合作配置元信息（版本号），供页头展示。 */
export function getCooperationMeta(): Promise<CooperationConfigMeta> {
  return http<CooperationConfigMeta>({
    url: '/admin/cooperation/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

/** 跟进人 / 运营列表（供分配下拉与名称解析）。 */
export function getCooperationAssignees(): Promise<CooperationAssignee[]> {
  return http<CooperationAssignee[]>({
    url: '/admin/cooperation/assignees',
    silent: true,
    mock: () => clone(store.assignees),
  })
}

// ───────────────────────── 申请处理池：读 ─────────────────────────

/** 合作申请列表（按筛选，提交时间倒序）。 */
export function getCooperationApplications(
  filter: Partial<CooperationApplicationFilter> = {},
): Promise<CooperationApplication[]> {
  return http<CooperationApplication[]>({
    url: '/admin/cooperation/applications',
    params: { ...filter },
    mock: () => {
      const type = (filter.applicationType ?? '').trim()
      const status = (filter.status ?? '').trim()
      const name = (filter.name ?? '').trim().toLowerCase()
      const mobile = (filter.mobile ?? '').trim()
      const company = (filter.company ?? '').trim().toLowerCase()
      const assignee = (filter.assigneeUserId ?? '').trim()
      const dateFrom = (filter.dateFrom ?? '').trim()
      const dateTo = (filter.dateTo ?? '').trim()
      const list = store.applications.filter((app) => {
        if (type && app.applicationType !== type) return false
        if (status && app.status !== status) return false
        if (name && !app.contactName.toLowerCase().includes(name)) return false
        if (mobile && !app.contactMobile.includes(mobile)) return false
        if (company && !app.contactCompany.toLowerCase().includes(company)) return false
        if (assignee && app.assigneeUserId !== assignee) return false
        const day = app.createdAt.slice(0, 10)
        if (dateFrom && day < dateFrom) return false
        if (dateTo && day > dateTo) return false
        return true
      })
      return clone(list).sort((a, b) => b.createdAt.localeCompare(a.createdAt))
    },
  })
}

/** 单条合作申请详情（含时间线，按时间升序）。 */
export function getCooperationApplication(id: string): Promise<CooperationApplicationDetail> {
  return http<CooperationApplicationDetail>({
    url: '/admin/cooperation/application',
    params: { id },
    mock: () => {
      const app = store.applications.find((a) => a.id === id)
      if (!app) throw new ApiError('申请不存在')
      const logs = store.followLogs
        .filter((log) => log.applicationId === id)
        .sort((a, b) => a.createdAt.localeCompare(b.createdAt))
      return { ...clone(app), followLogs: clone(logs) }
    },
  })
}

// ───────────────────────── 申请处理池：写 ─────────────────────────

/**
 * 审核状态写（follow/approve/reject/close → following/approved/rejected/closed），回写处理人 / 处理时间，记日志。
 * reject 必填原因；reject / close 写入原因，follow / approve 不清空既有原因。
 */
export function auditCooperationApplication(
  id: string,
  params: CooperationAuditParams,
): Promise<CooperationAuditResult> {
  return http<CooperationAuditResult>({
    url: '/admin/cooperation/audit',
    method: 'POST',
    data: { id, decision: params.decision, reason: params.reason },
    loading: true,
    mock: () => {
      const index = store.applications.findIndex((a) => a.id === id)
      if (index < 0) throw new ApiError('申请不存在')
      const decision = params.decision
      const statusTo = DECISIONS[decision]
      if (!statusTo) throw new ApiError('审核决策非法')
      const reason = clampRemark(params.reason ?? '')
      if (decision === 'reject' && reason === null) throw new ApiError('请填写驳回原因')

      const app = store.applications[index]
      const statusFrom = app.status
      const next: CooperationApplication = {
        ...app,
        status: statusTo,
        processedAt: now(),
        processedBy: MOCK_OPERATOR_ID,
        updatedAt: now(),
        rejectReason:
          (decision === 'reject' || decision === 'close') && reason !== null
            ? reason
            : app.rejectReason,
      }
      store.applications = store.applications.map((a, i) => (i === index ? next : a))
      appendLog(id, 'audit', reason, statusFrom, statusTo)
      bumpVersion()
      return { id, status: statusTo }
    },
  })
}

/** 分配跟进人，记日志。 */
export function assignCooperationApplication(
  id: string,
  assigneeUserId: string,
): Promise<CooperationAssignResult> {
  return http<CooperationAssignResult>({
    url: '/admin/cooperation/assign',
    method: 'POST',
    data: { id, assigneeUserId },
    loading: true,
    mock: () => {
      const index = store.applications.findIndex((a) => a.id === id)
      if (index < 0) throw new ApiError('申请不存在')
      const assignee = assigneeUserId.trim()
      if (assignee === '') throw new ApiError('请选择跟进人')
      const next: CooperationApplication = {
        ...store.applications[index],
        assigneeUserId: assignee,
        updatedAt: now(),
      }
      store.applications = store.applications.map((a, i) => (i === index ? next : a))
      appendLog(id, 'assign', null, '', '')
      bumpVersion()
      return { id, assigneeUserId: assignee }
    },
  })
}

/**
 * 记录备注 / 跟进记录；可选标记为「联系」刷新最近联系时间（首次仅在尚未记录时回写），记日志。
 */
export function followCooperationApplication(
  id: string,
  params: CooperationFollowParams,
): Promise<CooperationFollowResult> {
  return http<CooperationFollowResult>({
    url: '/admin/cooperation/follow',
    method: 'POST',
    data: { id, remark: params.remark, contact: params.contact },
    loading: true,
    mock: () => {
      const index = store.applications.findIndex((a) => a.id === id)
      if (index < 0) throw new ApiError('申请不存在')
      const text = clampRemark(params.remark ?? '')
      if (text === null) throw new ApiError('请填写跟进内容')

      const app = store.applications[index]
      const next: CooperationApplication = { ...app, followRemark: text, updatedAt: now() }
      if (params.contact) {
        const stamp = now()
        next.lastContactAt = stamp
        if (app.firstContactAt.trim() === '') next.firstContactAt = stamp
      }
      store.applications = store.applications.map((a, i) => (i === index ? next : a))
      appendLog(id, params.contact ? 'contact' : 'remark', text, '', '')
      bumpVersion()
      return { id }
    },
  })
}

// ───────────────────────── 入口配置 ─────────────────────────

/** 全部合作入口配置（含隐藏项，按 sortOrder 升序）。 */
export function getCooperationEntries(): Promise<CooperationEntryConfig[]> {
  return http<CooperationEntryConfig[]>({
    url: '/admin/cooperation/entries',
    mock: () => clone(store.entries).sort((a, b) => a.sortOrder - b.sortOrder),
  })
}

/**
 * 保存合作入口配置（按 type 即 entry_key upsert：显隐 / 排序 / 跳转 / 图标 + zh-en 文案）。
 * 标题(zh) 与跳转链接必填，类型须为四入口之一（对齐后端 saveEntry / buildEntryAttributes 校验）。
 */
export function saveCooperationEntry(
  entry: CooperationEntryConfig,
): Promise<CooperationEntrySaveResult> {
  return http<CooperationEntrySaveResult>({
    url: '/admin/cooperation/entry/save',
    method: 'POST',
    data: {
      type: entry.type,
      titleZh: entry.title.zh,
      titleEn: entry.title.en,
      subtitleZh: entry.subtitle.zh,
      subtitleEn: entry.subtitle.en,
      helpTextZh: entry.helpText.zh,
      helpTextEn: entry.helpText.en,
      icon: entry.icon,
      link: entry.link,
      visible: entry.visible,
      sortOrder: entry.sortOrder,
    },
    loading: true,
    mock: () => {
      if (!APPLICATION_TYPES.includes(entry.type)) throw new ApiError('不支持的合作入口类型')
      if (entry.title.zh.trim() === '') throw new ApiError('请填写入口标题')
      if (entry.link.trim() === '') throw new ApiError('请填写跳转链接')

      const index = store.entries.findIndex((e) => e.type === entry.type)
      const saved: CooperationEntryConfig = { ...clone(entry) }
      if (index >= 0) {
        saved.id = store.entries[index].id
        store.entries = store.entries.map((e, i) => (i === index ? saved : e))
      } else {
        saved.id = `ce_${store.entries.length + 1}`
        store.entries = [...store.entries, saved]
      }
      bumpVersion()
      return { id: saved.id, type: entry.type }
    },
  })
}
