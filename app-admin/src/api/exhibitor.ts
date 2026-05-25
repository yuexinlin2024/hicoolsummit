/**
 * 展商域 api（后台 · US-088 展商主体管理）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端展商域写接口（hc_exhibitor）：
 *  - 元信息    ：GET      /admin/exhibitor/meta
 *  - 主体配置  ：GET/PUT  /admin/exhibitor/entities
 * mock 用进程内可变 store 模拟持久化：保存即【替换为新数组】（不可变更新）并刷新 version，
 * 读取一律返回深拷贝（隔离 store 内部引用）并按 sortOrder 升序。
 * 初值镜像 C 侧 app/mock/exhibitor.mock.ts 的展商主体，保证后台录入形态 = 前台消费契约
 * （含审核 / 发布双字段的各种组合：已发布、已审核未发布、待审核，便于演示前台过滤与筛选）。
 */
import { http, ApiError } from '@/utils/request'
import type {
  AdminExhibitor,
  AdminExhibitorActivity,
  ExhibitorActivityAuditParams,
  ExhibitorActivityAuditResult,
  ExhibitorApplication,
  ExhibitorApplicationAuditParams,
  ExhibitorApplicationAuditResult,
  ExhibitorAuditStatus,
  ExhibitorCategory,
  ExhibitorConfigMeta,
  ExhibitorConfigSaveResult,
  ExhibitorSyncLog,
  LangText,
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

/** 展商主体默认值（mock seed 用；所有可选字段给空值，对齐契约，新建逻辑见 exhibitorDict.blankExhibitor）。 */
const EXHIBITOR_DEFAULTS: Omit<AdminExhibitor, 'id' | 'name'> = {
  logo: '',
  intro: { zh: '', en: '' },
  category: 'startup',
  auditStatus: 'pending',
  publishStatus: false,
  recommended: false,
  sortOrder: 0,
  venueName: { zh: '', en: '' },
  boothNo: '',
  navNote: { zh: '', en: '' },
  website: '',
  video: '',
  contactName: { zh: '', en: '' },
  contactPhone: '',
  qrs: [],
  benefits: [],
  setupGuideDoc: { zh: '', en: '' },
  boundUserAccount: '',
  sourceExhibitorId: '',
}

/** 构造展商：以默认值为底，覆盖给定字段（保证所有可选字段都有值，对齐契约）。 */
function makeExhibitor(
  patch: Partial<AdminExhibitor> & Pick<AdminExhibitor, 'id' | 'name'>,
): AdminExhibitor {
  return { ...EXHIBITOR_DEFAULTS, ...patch }
}

/** mock 初始展商主体（镜像 C 侧 exhibitor.mock.ts；补全后台超集字段）。 */
const initialExhibitors: AdminExhibitor[] = [
  makeExhibitor({
    id: 'ex_1',
    name: { zh: '智造未来', en: 'SmartMfg' },
    intro: {
      zh: '工业智能解决方案提供商，覆盖产线视觉质检、预测性维护与能耗优化。',
      en: 'Industrial AI solutions: vision QC, predictive maintenance and energy optimization.',
    },
    category: 'leading',
    auditStatus: 'approved',
    publishStatus: true,
    recommended: true,
    sortOrder: 1,
    venueName: { zh: 'A 馆', en: 'Hall A' },
    boothNo: 'A02',
    navNote: { zh: '主入口右转第二排', en: 'Turn right at main entrance, 2nd row' },
    website: 'https://example.com',
    video: 'https://example.com/video/ex1.mp4',
    contactName: { zh: '王晓', en: 'Wang Xiao' },
    contactPhone: '13800001111',
    qrs: [{ label: { zh: '微信公众号', en: 'WeChat Official' }, image: '' }],
    benefits: [
      { zh: '现场技术咨询', en: 'On-site tech consulting' },
      { zh: '产线方案试评估', en: 'Trial line assessment' },
    ],
    setupGuideDoc: {
      zh: 'https://example.com/docs/setup-zh.pdf',
      en: 'https://example.com/docs/setup-en.pdf',
    },
    boundUserAccount: '13800001111',
  }),
  makeExhibitor({
    id: 'ex_2',
    name: { zh: '绿能科技', en: 'GreenEnergy' },
    intro: { zh: '新能源储能系统服务商。', en: 'New-energy storage systems provider.' },
    category: 'startup',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 2,
    venueName: { zh: 'B 馆', en: 'Hall B' },
    boothNo: 'B01',
    boundUserAccount: 'green@example.com',
  }),
  makeExhibitor({
    id: 'ex_3',
    name: {
      zh: '某顶尖高校创新创业学院产业转化中心',
      en: 'Tech Transfer Center, Innovation & Entrepreneurship College',
    },
    intro: {
      zh: '聚焦前沿科研成果的产业化转化，提供从专利到样机再到规模化落地的全链条孵化与对接服务。',
      en: 'Bridging frontier research to industry with full-chain incubation from patent to prototype to scale.',
    },
    category: 'university',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 3,
    venueName: { zh: 'C 馆', en: 'Hall C' },
    boothNo: 'C03',
    website: 'https://example.edu',
  }),
  makeExhibitor({
    id: 'ex_4',
    name: { zh: '隐藏展商（未发布）', en: 'Hidden (unpublished)' },
    intro: { zh: '已审核通过但前台发布开关关闭，不进前台列表。', en: 'Approved but publish off; excluded from app list.' },
    category: 'investor',
    auditStatus: 'approved',
    publishStatus: false,
    sortOrder: 4,
  }),
  makeExhibitor({
    id: 'ex_5',
    name: { zh: '待审核展商', en: 'Pending exhibitor' },
    intro: { zh: '审核状态待审核，不进前台列表。', en: 'Audit pending; excluded from app list.' },
    category: 'government',
    auditStatus: 'pending',
    publishStatus: true,
    sortOrder: 5,
    boundUserAccount: 'pending@example.com',
  }),
  makeExhibitor({
    id: 'ex_6',
    name: { zh: '远联资本管理有限公司', en: 'Yuanlian Capital' },
    intro: {
      zh: '聚焦早期科技创业投资，累计管理规模超 50 亿，已投企业 200+。',
      en: 'Early-stage tech VC, AUM over ¥5B, 200+ portfolio companies.',
    },
    category: 'investor',
    auditStatus: 'approved',
    publishStatus: true,
    recommended: true,
    sortOrder: 6,
    venueName: { zh: 'D 馆', en: 'Hall D' },
    boothNo: 'D01',
    website: 'https://example.vc',
    contactName: { zh: '投资者关系部', en: 'IR Dept.' },
    contactPhone: '13800006666',
  }),
  makeExhibitor({
    id: 'ex_7',
    name: { zh: '海创孵化加速器', en: 'HiCreate Incubator' },
    intro: {
      zh: '北京市重点孵化器，服务创业团队 300 余家，提供从注册到上市全链路支持。',
      en: 'A key Beijing incubator serving 300+ startups with end-to-end support.',
    },
    category: 'government',
    auditStatus: 'rejected',
    publishStatus: false,
    sortOrder: 7,
    venueName: { zh: 'E 馆', en: 'Hall E' },
    boothNo: 'E01',
    website: 'https://example.gov.cn',
  }),
]

/**
 * mock 初始展商申请（US-089）：覆盖待处理 / 跟进中 / 已通过(绑定 ex_2 绿能科技) / 未通过(含驳回原因) / 已关闭，
 * 便于演示审核流转、账号绑定与「一账号一主体」唯一性校验。已通过项的 boundUserAccount 与 ex_2 既有绑定保持一致。
 */
const initialApplications: ExhibitorApplication[] = [
  {
    id: 'ea_1',
    applicationType: 'become_exhibitor',
    contactName: '张明',
    phone: '13900002222',
    email: 'zhangming@zhilian.com',
    company: '智链科技有限公司',
    position: '市场总监',
    intendedArea: '18㎡（标准展位）',
    businessDirection: '人工智能',
    message: '希望参展并寻求供应链与渠道合作，预计携带 3 款新品现场演示。',
    status: 'pending',
    rejectReason: '',
    boundUserAccount: '',
    boundExhibitorId: '',
    createdAt: '2026-05-20T09:12:00.000Z',
  },
  {
    id: 'ea_2',
    applicationType: 'become_exhibitor',
    contactName: '李华',
    phone: '13700003333',
    email: 'lihua@yuntu.io',
    company: '云图数据',
    position: '联合创始人',
    intendedArea: '36㎡（特装展位）',
    businessDirection: '大数据 / 云服务',
    message: '已与组委会初步沟通，确认特装搭建方案。',
    status: 'following',
    rejectReason: '',
    boundUserAccount: '',
    boundExhibitorId: '',
    createdAt: '2026-05-19T03:40:00.000Z',
  },
  {
    id: 'ea_3',
    applicationType: 'become_exhibitor',
    contactName: '陈静',
    phone: '13600004444',
    email: 'green@example.com',
    company: '绿能科技',
    position: '总经理',
    intendedArea: '18㎡（标准展位）',
    businessDirection: '新能源',
    message: '储能系统现场展示，需电力接入支持。',
    status: 'approved',
    rejectReason: '',
    boundUserAccount: 'green@example.com',
    boundExhibitorId: 'ex_2',
    createdAt: '2026-05-15T06:25:00.000Z',
  },
  {
    id: 'ea_4',
    applicationType: 'become_exhibitor',
    contactName: '赵强',
    phone: '13500005555',
    email: '',
    company: '某贸易公司',
    position: '',
    intendedArea: '9㎡（标准展位）',
    businessDirection: '其他',
    message: '',
    status: 'rejected',
    rejectReason: '业务方向与本届峰会主题不符，建议关注下届招商。',
    boundUserAccount: '',
    boundExhibitorId: '',
    createdAt: '2026-05-14T08:00:00.000Z',
  },
  {
    id: 'ea_5',
    applicationType: 'become_exhibitor',
    contactName: '孙琳',
    phone: '13400006666',
    email: 'sunlin@oldco.com',
    company: '旧合作企业',
    position: '商务经理',
    intendedArea: '18㎡（标准展位）',
    businessDirection: '智能制造',
    message: '申请人已主动撤回，转线下洽谈。',
    status: 'closed',
    rejectReason: '',
    boundUserAccount: '',
    boundExhibitorId: '',
    createdAt: '2026-05-12T10:30:00.000Z',
  },
]

/**
 * mock 初始同步日志（US-090）：一条历史成功记录 + 一条降级记录，
 * 便于演示日志列表（时间倒序、状态标签、各项计数、结果摘要）。
 */
const initialSyncLogs: ExhibitorSyncLog[] = [
  {
    id: 'sl_2',
    cursorFrom: 'c_100',
    nextCursor: 'c_140',
    status: 'success',
    totalCount: 4,
    createdCount: 2,
    updatedCount: 1,
    skippedCount: 1,
    failedCount: 0,
    message: '同步完成：新增 2、更新 1、跳过 1、失败 0',
    createdAt: '2026-05-23T08:30:00.000Z',
  },
  {
    id: 'sl_1',
    cursorFrom: '',
    nextCursor: '',
    status: 'degraded',
    totalCount: 0,
    createdCount: 0,
    updatedCount: 0,
    skippedCount: 0,
    failedCount: 0,
    message: '老展商系统未接入，已跳过同步',
    createdAt: '2026-05-21T02:10:00.000Z',
  },
]

/**
 * mock 初始展商活动（US-091）：覆盖前台四态——
 *  - 已开启（approved + enabled）：进入前台展示候选；
 *  - 已关闭（approved + !enabled）：审核通过但启停关闭，不展示；
 *  - 待审核（pending）：等待运营审核；
 *  - 审核驳回（rejected）：含驳回原因。
 * 便于演示审核流转（通过 / 驳回）与启停。归属既有展商主体（exhibitorId + 冗余 exhibitorName）。
 */
const initialExhibitorActivities: AdminExhibitorActivity[] = [
  {
    id: 'eact_1',
    exhibitorId: 'ex_1',
    exhibitorName: { zh: '智造未来', en: 'SmartMfg' },
    title: { zh: '展台技术沙龙', en: 'Booth Tech Salon' },
    cover: '',
    summary: { zh: '现场演示与交流，工作人员实时讲解。', en: 'Live demo and networking with on-site experts.' },
    location: { zh: 'A02 展台', en: 'Booth A02' },
    startTime: '2026-08-18 14:00',
    endTime: '2026-08-18 15:00',
    images: [],
    auditStatus: 'approved',
    enabled: true,
    rejectReason: '',
    createdAt: '2026-05-20T02:30:00.000Z',
  },
  {
    id: 'eact_2',
    exhibitorId: 'ex_1',
    exhibitorName: { zh: '智造未来', en: 'SmartMfg' },
    title: { zh: '往期回顾（已关闭）', en: 'Past session (closed)' },
    cover: '',
    summary: { zh: '审核通过但启停关闭，不在前台展示。', en: 'Approved but disabled; hidden from the app.' },
    location: { zh: 'A02 展台', en: 'Booth A02' },
    startTime: '2026-08-17 14:00',
    endTime: '2026-08-17 15:00',
    images: [],
    auditStatus: 'approved',
    enabled: false,
    rejectReason: '',
    createdAt: '2026-05-19T06:10:00.000Z',
  },
  {
    id: 'eact_3',
    exhibitorId: 'ex_2',
    exhibitorName: { zh: '绿能科技', en: 'GreenEnergy' },
    title: { zh: '绿能储能新品现场体验', en: 'GreenEnergy New Storage Live Demo' },
    cover: '',
    summary: {
      zh: '在展位现场体验新一代储能系统，需电力接入支持。',
      en: 'Hands-on with the next-gen storage system; needs power hookup.',
    },
    location: { zh: 'B01 展台', en: 'Booth B01' },
    startTime: '2026-08-18 10:30',
    endTime: '2026-08-18 12:00',
    images: [],
    auditStatus: 'pending',
    enabled: false,
    rejectReason: '',
    createdAt: '2026-05-22T01:45:00.000Z',
  },
  {
    id: 'eact_4',
    exhibitorId: 'ex_6',
    exhibitorName: { zh: '远联资本管理有限公司', en: 'Yuanlian Capital' },
    title: { zh: '现场抽奖（含商业推广）', en: 'On-site Lucky Draw (with promotion)' },
    cover: '',
    summary: { zh: '含与峰会主题无关的商业推广内容。', en: 'Contains promotion unrelated to the summit theme.' },
    location: { zh: 'D01 展台', en: 'Booth D01' },
    startTime: '2026-08-19 09:00',
    endTime: '2026-08-19 10:00',
    images: [],
    auditStatus: 'rejected',
    enabled: false,
    rejectReason: '活动内容含与峰会主题无关的商业推广，请调整后重新提交。',
    createdAt: '2026-05-18T08:00:00.000Z',
  },
  {
    id: 'eact_5',
    exhibitorId: 'ex_3',
    exhibitorName: {
      zh: '某顶尖高校创新创业学院产业转化中心',
      en: 'Tech Transfer Center, Innovation & Entrepreneurship College',
    },
    title: { zh: '高校成果转化开放洽谈时段', en: 'University Tech-Transfer Open Office Hours' },
    cover: '',
    summary: { zh: '', en: '' },
    location: { zh: 'C03 展台', en: 'Booth C03' },
    startTime: '2026-08-18 16:00',
    endTime: '2026-08-18 17:00',
    images: [],
    auditStatus: 'pending',
    enabled: true,
    rejectReason: '',
    createdAt: '2026-05-21T09:20:00.000Z',
  },
]

/** 进程内可变 store（mock 持久化模拟）。每次保存替换为新数组（不可变更新）。 */
const store: {
  version: string
  entities: AdminExhibitor[]
  applications: ExhibitorApplication[]
  syncLogs: ExhibitorSyncLog[]
  syncSeq: number
  activities: AdminExhibitorActivity[]
} = {
  version: '2026.05.24-1',
  entities: clone(initialExhibitors),
  applications: clone(initialApplications),
  syncLogs: clone(initialSyncLogs),
  syncSeq: initialSyncLogs.length,
  activities: clone(initialExhibitorActivities),
}

function bumpVersion(): ExhibitorConfigSaveResult {
  store.version = nextVersion(store.version)
  return { version: store.version }
}

/** 展商配置元信息（版本号），供页头展示。 */
export function getExhibitorMeta(): Promise<ExhibitorConfigMeta> {
  return http<ExhibitorConfigMeta>({
    url: '/admin/exhibitor/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

/** 读取展商主体列表（按 sortOrder 升序）。 */
export function getExhibitors(): Promise<AdminExhibitor[]> {
  return http<AdminExhibitor[]>({
    url: '/admin/exhibitor/entities',
    mock: () => clone(store.entities).sort((a, b) => a.sortOrder - b.sortOrder),
  })
}

/** 保存展商主体列表（整表覆盖，刷新 version）。 */
export function saveExhibitors(items: AdminExhibitor[]): Promise<ExhibitorConfigSaveResult> {
  return http<ExhibitorConfigSaveResult>({
    url: '/admin/exhibitor/entities',
    method: 'PUT',
    data: { items },
    loading: true,
    mock: () => {
      store.entities = clone(items)
      return bumpVersion()
    },
  })
}

/** 读取展商申请列表（US-089，按提交时间倒序）。 */
export function getExhibitorApplications(): Promise<ExhibitorApplication[]> {
  return http<ExhibitorApplication[]>({
    url: '/admin/exhibitor/applications',
    mock: () =>
      clone(store.applications).sort((a, b) => b.createdAt.localeCompare(a.createdAt)),
  })
}

/**
 * 释放某申请此前建立的账号↔主体绑定（状态从 approved 流转出时回收，避免「一账号一主体」残留占用）。
 * 仅当该主体当前确实绑定的是本申请账号时才清空，避免误伤其他绑定。
 */
function releaseBinding(app: ExhibitorApplication): void {
  if (app.status !== 'approved' || !app.boundExhibitorId || !app.boundUserAccount) return
  store.entities = store.entities.map((e) =>
    e.id === app.boundExhibitorId && e.boundUserAccount === app.boundUserAccount
      ? { ...e, boundUserAccount: '' }
      : e,
  )
}

/**
 * 审核展商申请（US-089）。
 *  - approved：必须指定绑定账号 + 展商主体，并校验「一账号一主体」唯一性（账号未绑其他主体、主体未绑其他账号），
 *    通过后把绑定账号回写到该展商主体（store.entities），实现账号↔主体唯一绑定；
 *  - rejected：必须填写驳回原因；
 *  - pending / following / closed：仅状态流转。
 * 任何状态流转都会先释放该申请此前的绑定（再按目标状态重建），保证唯一绑定不残留。
 */
export function auditExhibitorApplication(
  id: string,
  params: ExhibitorApplicationAuditParams,
): Promise<ExhibitorApplicationAuditResult> {
  return http<ExhibitorApplicationAuditResult>({
    url: `/admin/exhibitor/applications/${id}/audit`,
    method: 'PUT',
    data: { ...params },
    loading: true,
    mock: () => {
      const index = store.applications.findIndex((a) => a.id === id)
      if (index < 0) throw new ApiError('申请记录不存在')
      const app = store.applications[index]
      const status = params.status

      // 先回收旧绑定（含重新绑定到另一主体的情形），再按目标状态重建。
      releaseBinding(app)

      let next: ExhibitorApplication
      if (status === 'approved') {
        const account = (params.boundUserAccount ?? '').trim()
        const exhibitorId = params.boundExhibitorId ?? ''
        if (!account) throw new ApiError('请填写要绑定的用户账号')
        if (!exhibitorId) throw new ApiError('请选择要绑定的展商主体')
        const entity = store.entities.find((e) => e.id === exhibitorId)
        if (!entity) throw new ApiError('所选展商主体不存在')
        // 一账号一主体：该账号是否已绑定其他主体？
        const accountBoundElsewhere = store.entities.some(
          (e) => e.id !== exhibitorId && e.boundUserAccount === account,
        )
        if (accountBoundElsewhere) throw new ApiError('该账号已绑定其他展商主体（一账号一主体）')
        // 该主体是否已绑定其他账号？
        if (entity.boundUserAccount && entity.boundUserAccount !== account) {
          throw new ApiError('该展商主体已绑定其他账号（一主体一账号）')
        }
        // 通过：把绑定账号回写到展商主体，建立唯一绑定。
        store.entities = store.entities.map((e) =>
          e.id === exhibitorId ? { ...e, boundUserAccount: account } : e,
        )
        next = {
          ...app,
          status,
          rejectReason: '',
          boundUserAccount: account,
          boundExhibitorId: exhibitorId,
        }
      } else if (status === 'rejected') {
        const reason = (params.rejectReason ?? '').trim()
        if (!reason) throw new ApiError('请填写驳回原因')
        next = { ...app, status, rejectReason: reason, boundUserAccount: '', boundExhibitorId: '' }
      } else {
        // pending / following / closed：仅状态流转，清空绑定（关闭保留历史驳回原因）。
        next = {
          ...app,
          status,
          rejectReason: status === 'closed' ? app.rejectReason : '',
          boundUserAccount: '',
          boundExhibitorId: '',
        }
      }

      store.applications = store.applications.map((a, i) => (i === index ? next : a))
      return { application: clone(next), version: bumpVersion().version }
    },
  })
}

// —————————————————————————————————————————————————————————————————————————————
// 老展商一键同步与同步日志（US-090）
//
// mock 在前端镜像后端 ExhibitorSyncMapper / ExhibitorSyncService（US-107）的归一与 upsert 语义：
// 拉取老系统增量（LEGACY_SOURCE 模拟适配层 pull）→ 逐条经 mapLegacyItem 归一（空值 / 图片 / 多语言 /
// 状态转换）→ 按 source_exhibitor_id upsert（命中仅更新内容字段、保留运营审核/发布/推荐/排序/绑定决策；
// 未命中新建并套用源状态）→ 缺源 ID / 缺名称跳过、单条异常计入失败（不中断、不影响前台已有数据）→ 落一行日志。
// 翻 VITE_USE_MOCK=false 即接真后端（POST /admin/exhibitor/sync、GET /admin/exhibitor/sync-logs），签名不变。
// —————————————————————————————————————————————————————————————————————————————

/** 老系统条目（异构源，字段名因系统而异 → 候选键回退）。 */
type LegacyItem = Record<string, unknown>

/** 合法展商分类集合（mapLegacyItem 归一用）。 */
const CATEGORY_SET: ExhibitorCategory[] = ['startup', 'investor', 'leading', 'government', 'university']

/** 源分类同义词 → 标准分类（镜像后端 ExhibitorSyncMapper::CATEGORY_ALIASES）。 */
const CATEGORY_ALIASES: Record<string, ExhibitorCategory> = {
  'start-up': 'startup',
  start_up: 'startup',
  vc: 'investor',
  investment: 'investor',
  fund: 'investor',
  enterprise: 'leading',
  corporate: 'leading',
  company: 'leading',
  gov: 'government',
  'gov.': 'government',
  edu: 'university',
  school: 'university',
  college: 'university',
}

/** 源状态 → 审核通过 / 驳回 / 已发布 同义词。 */
const APPROVED_STATUSES = ['approved', 'active', 'published', 'online', 'enabled', 'normal', '1']
const REJECTED_STATUSES = ['rejected', 'disabled', 'offline', 'banned', 'denied']
const PUBLISHED_STATUSES = ['published', 'online', 'active', 'enabled', '1']

/** 取第一个非空字符串键值（trim；兼容数字标量）。 */
function firstString(item: LegacyItem, keys: string[]): string {
  for (const key of keys) {
    const value = item[key]
    if (typeof value === 'string' || typeof value === 'number') {
      const text = String(value).trim()
      if (text) return text
    }
  }
  return ''
}

/** 取多语言 {zh,en}：优先整对象键（{zh,en}），回退 zh 单键、en 单键。 */
function toLang(item: LegacyItem, objectKeys: string[], zhKeys: string[], enKeys: string[]): LangText {
  for (const key of objectKeys) {
    const value = item[key]
    if (value && typeof value === 'object' && !Array.isArray(value)) {
      const obj = value as Record<string, unknown>
      const zh = typeof obj.zh === 'string' ? obj.zh.trim() : ''
      const en = typeof obj.en === 'string' ? obj.en.trim() : ''
      if (zh || en) {
        return { zh: zh || firstString(item, zhKeys), en: en || firstString(item, enKeys) }
      }
    }
  }
  return { zh: firstString(item, [...objectKeys, ...zhKeys]), en: firstString(item, enKeys) }
}

/** 源分类归一：标准分类原样、同义词映射，未知 / 空 → null（新建时由默认值兜底）。 */
function resolveCategory(raw: string): ExhibitorCategory | null {
  const value = raw.toLowerCase().trim()
  if (!value) return null
  if ((CATEGORY_SET as string[]).includes(value)) return value as ExhibitorCategory
  return CATEGORY_ALIASES[value] ?? null
}

/** 源状态串 → {auditStatus, publishStatus}。 */
function convertStatus(raw: string): { auditStatus: ExhibitorAuditStatus; publishStatus: boolean } {
  const value = raw.toLowerCase().trim()
  let auditStatus: ExhibitorAuditStatus = 'pending'
  if (APPROVED_STATUSES.includes(value)) auditStatus = 'approved'
  else if (REJECTED_STATUSES.includes(value)) auditStatus = 'rejected'
  const publishStatus = auditStatus === 'approved' && PUBLISHED_STATUSES.includes(value)
  return { auditStatus, publishStatus }
}

/** mapLegacyItem 产物：内容字段（含 source ID + 名称）+ 源状态（新建套用、更新剔除）。 */
interface SyncMapped {
  content: Partial<AdminExhibitor> & { sourceExhibitorId: string; name: LangText }
  status: { auditStatus: ExhibitorAuditStatus; publishStatus: boolean }
}

/**
 * 老系统条目 → 展商内容字段映射；无法落地返回 null（缺源 ID / 缺名称 → 调用方计入 skipped）。
 * 仅产出【非空】内容字段，避免更新时用空值覆盖既有数据；多语言缺 zh 用 en 兜底（对齐后端 JSON NOT NULL）。
 */
function mapLegacyItem(item: LegacyItem): SyncMapped | null {
  const sourceExhibitorId = firstString(item, ['source_exhibitor_id', 'source_id', 'id', 'exhibitor_id'])
  if (!sourceExhibitorId) return null

  const name = toLang(item, ['name', 'company_name', 'title'], ['name_zh', 'company'], ['name_en'])
  if (!name.zh && !name.en) return null
  if (!name.zh) name.zh = name.en

  const content: SyncMapped['content'] = { sourceExhibitorId, name }

  const logo = firstString(item, ['logo', 'logo_url', 'logo_image'])
  if (logo) content.logo = logo
  const intro = toLang(item, ['intro', 'description', 'desc'], ['intro_zh'], ['intro_en', 'description_en'])
  if (intro.zh || intro.en) content.intro = intro
  const category = resolveCategory(firstString(item, ['category', 'type', 'industry']))
  if (category) content.category = category
  const venueName = toLang(item, ['venue_name', 'venue', 'hall'], ['venue_zh'], ['venue_en'])
  if (venueName.zh || venueName.en) content.venueName = venueName
  const boothNo = firstString(item, ['booth_no', 'booth', 'booth_number'])
  if (boothNo) content.boothNo = boothNo
  const website = firstString(item, ['website', 'url', 'homepage'])
  if (website) content.website = website
  const video = firstString(item, ['video_url', 'video'])
  if (video) content.video = video
  const contactName = toLang(item, ['contact_name', 'contact'], ['contact_name_zh'], ['contact_name_en'])
  if (contactName.zh || contactName.en) content.contactName = contactName
  const contactPhone = firstString(item, ['contact_phone', 'phone', 'mobile', 'tel'])
  if (contactPhone) content.contactPhone = contactPhone

  return { content, status: convertStatus(firstString(item, ['status', 'state', 'audit_status'])) }
}

/**
 * 老系统增量（mock 适配层 pull 兜底）。覆盖：状态转换（published/active/pending）、分类同义词（vc/edu）、
 * 多语言整对象与单键回退、图片缺失（logo null）、跳过态（缺名称 / 缺源 ID）、单条异常（__simulateError）。
 * 首次同步：3 新建 + 2 跳过 + 1 失败；再次同步命中 source ID → 3 更新（验 upsert 幂等与运营决策保留）。
 */
const LEGACY_SOURCE: LegacyItem[] = [
  {
    source_exhibitor_id: 'L001',
    name: { zh: '寰宇智能', en: 'Cosmos AI' },
    intro: { zh: '老系统迁移：边缘 AI 推理一体机供应商。', en: 'Legacy migration: edge AI appliance vendor.' },
    logo: 'https://example.com/legacy/l001-logo.png',
    category: 'vc',
    status: 'published',
    venue: { zh: 'A 馆', en: 'Hall A' },
    booth_no: 'A18',
    website: 'https://cosmos.example.com',
    video: 'https://example.com/legacy/l001.mp4',
    contact_name: { zh: '周磊', en: 'Zhou Lei' },
    phone: '13800009001',
  },
  {
    source_id: 'L002',
    name_zh: '碧水环境',
    name_en: 'BlueWater Env',
    description_en: 'Water treatment & environmental engineering.',
    type: 'edu',
    state: 'active',
    hall: '环保专区',
    contact: '环境事业部',
    tel: '13800009002',
    // logo 缺失（前端列表用占位）
  },
  {
    source_exhibitor_id: 'L003',
    company_name: '初芯半导体',
    industry: '未知行业',
    audit_status: 'pending',
    // 仅中文名、无英文 / 无图片 / 分类未知 → 新建为待审核、分类回退默认
  },
  {
    // 缺名称（仅源 ID + 状态）→ 跳过
    source_exhibitor_id: 'L004',
    status: 'pending',
  },
  {
    // 缺源 ID（无法去重 / 追溯）→ 跳过
    name: { zh: '无源 ID 展商', en: 'No Source ID' },
    status: 'active',
  },
  {
    // 单条解析异常 → 计入失败，不中断其余、不影响前台已有数据（AC2）
    source_exhibitor_id: 'L006',
    name: { zh: '异常源记录', en: 'Broken Record' },
    status: 'active',
    __simulateError: true,
  },
]

/**
 * 执行一次同步：归一 + upsert + 落日志（mock）。
 * 命中 source ID → 仅合并内容字段（剔除状态，保留运营审核 / 发布 / 推荐 / 排序 / 绑定）；未命中 → 新建套用源状态。
 */
function runSync(cursor: string): ExhibitorSyncLog {
  let entities = store.entities
  let maxSort = entities.reduce((max, e) => Math.max(max, e.sortOrder), 0)
  let created = 0
  let updated = 0
  let skipped = 0
  let failed = 0

  for (const item of LEGACY_SOURCE) {
    try {
      if (item.__simulateError === true) {
        throw new Error('源记录解析失败（模拟单条异常）')
      }
      const mapped = mapLegacyItem(item)
      if (!mapped) {
        skipped++
        continue
      }
      const index = entities.findIndex((e) => e.sourceExhibitorId === mapped.content.sourceExhibitorId)
      if (index >= 0) {
        // 命中：仅更新内容字段，保留后台运营的审核 / 发布 / 推荐 / 排序 / 绑定决策（不套用源状态）。
        const merged: AdminExhibitor = { ...entities[index], ...mapped.content }
        entities = entities.map((e, i) => (i === index ? merged : e))
        updated++
      } else {
        maxSort += 1
        entities = [
          ...entities,
          makeExhibitor({
            ...mapped.content,
            id: `ex_src_${mapped.content.sourceExhibitorId}`,
            name: mapped.content.name,
            auditStatus: mapped.status.auditStatus,
            publishStatus: mapped.status.publishStatus,
            sortOrder: maxSort,
          }),
        ]
        created++
      }
    } catch {
      // 单条失败：计入失败，不中断其余、不影响前台已有数据（AC2）。
      failed++
    }
  }

  store.entities = entities
  store.syncSeq += 1
  const log: ExhibitorSyncLog = {
    id: `sl_${store.syncSeq}`,
    cursorFrom: cursor,
    nextCursor: `c_${200 + store.syncSeq}`,
    status: 'success',
    totalCount: LEGACY_SOURCE.length,
    createdCount: created,
    updatedCount: updated,
    skippedCount: skipped,
    failedCount: failed,
    message: `同步完成：新增 ${created}、更新 ${updated}、跳过 ${skipped}、失败 ${failed}`,
    createdAt: new Date().toISOString(),
  }
  store.syncLogs = [log, ...store.syncLogs]
  bumpVersion()
  return log
}

/** 读取同步日志列表（US-090，按同步时间倒序）。 */
export function getExhibitorSyncLogs(): Promise<ExhibitorSyncLog[]> {
  return http<ExhibitorSyncLog[]>({
    url: '/admin/exhibitor/sync-logs',
    mock: () => clone(store.syncLogs).sort((a, b) => b.createdAt.localeCompare(a.createdAt)),
  })
}

/**
 * 触发一键同步（US-090）。返回本次同步日志（含各项计数与结果摘要）。
 * @param cursor 增量游标（空串=全量起点）
 */
export function syncExhibitors(cursor = ''): Promise<ExhibitorSyncLog> {
  return http<ExhibitorSyncLog>({
    url: '/admin/exhibitor/sync',
    method: 'POST',
    data: { cursor },
    loading: true,
    mock: () => clone(runSync(cursor)),
  })
}

// —————————————————————————————————————————————————————————————————————————————
// 展商活动审核（US-091）
//
// 展商提交的现场活动经后台审核：通过 / 驳回（含驳回原因）+ 启停。auditStatus + enabled 双字段，
// 前台展示候选 = auditStatus==='approved' AND enabled===true（AC2，前台派生状态见 exhibitorDict.activityFrontStatus）。
// 翻 VITE_USE_MOCK=false 即接真后端（GET /admin/exhibitor/activities、PUT /admin/exhibitor/activities/:id/audit），签名不变。
// —————————————————————————————————————————————————————————————————————————————

/** 读取展商活动列表（US-091，按提交时间倒序）。 */
export function getExhibitorActivities(): Promise<AdminExhibitorActivity[]> {
  return http<AdminExhibitorActivity[]>({
    url: '/admin/exhibitor/activities',
    mock: () => clone(store.activities).sort((a, b) => b.createdAt.localeCompare(a.createdAt)),
  })
}

/**
 * 审核展商活动（US-091）。
 *  - approved：进入前台展示候选门槛，enabled 取入参（控制前台开启 / 关闭，即启停），清空驳回原因；
 *  - rejected：必须填写驳回原因，强制 enabled=false（驳回活动不可在前台开启）；
 *  - pending ：退回待审核，强制 enabled=false（未通过不进前台），清空驳回原因。
 */
export function auditExhibitorActivity(
  id: string,
  params: ExhibitorActivityAuditParams,
): Promise<ExhibitorActivityAuditResult> {
  return http<ExhibitorActivityAuditResult>({
    url: `/admin/exhibitor/activities/${id}/audit`,
    method: 'PUT',
    data: { ...params },
    loading: true,
    mock: () => {
      const index = store.activities.findIndex((a) => a.id === id)
      if (index < 0) throw new ApiError('活动记录不存在')
      const act = store.activities[index]
      const auditStatus = params.auditStatus

      let next: AdminExhibitorActivity
      if (auditStatus === 'rejected') {
        const reason = (params.rejectReason ?? '').trim()
        if (!reason) throw new ApiError('请填写驳回原因')
        next = { ...act, auditStatus, enabled: false, rejectReason: reason }
      } else if (auditStatus === 'approved') {
        // 审核通过：enabled 取入参（启停），进入前台展示候选门槛。
        next = { ...act, auditStatus, enabled: params.enabled === true, rejectReason: '' }
      } else {
        // 退回待审核：未通过不进前台，强制关闭并清空驳回原因。
        next = { ...act, auditStatus, enabled: false, rejectReason: '' }
      }

      store.activities = store.activities.map((a, i) => (i === index ? next : a))
      return { activity: clone(next), version: bumpVersion().version }
    },
  })
}
