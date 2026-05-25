/**
 * 商务连接域 api（后台 · US-093 交流意向处理池 + 联系能力统一配置）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端 {@see \App\Api\Admin\Social}（US-109）：
 *  - 意向列表  ：GET  /admin/social/intentions
 *  - 意向详情  ：GET  /admin/social/intention
 *  - 处理写    ：POST /admin/social/process            （decision: deliver/complete/close；close 必填 reason）
 *  - 分配跟进人：POST /admin/social/assign
 *  - 联系能力读：GET  /admin/social/contact-config       （按 userId 回填）
 *  - 联系能力写：POST /admin/social/contact-config/save
 * mock 用进程内可变 store 模拟持久化：写操作即【不可变替换】并刷新 version，读取一律返回深拷贝
 * （隔离 store 内部引用）。业务规则（决策状态机 / close 必填 / 身份标签归一 / 首次转达时间）镜像后端
 * {@see \App\Domain\Social\SocialAdminService}，错误以 ApiError 抛出供请求层统一提示。
 *
 * 说明：getSocialAssignees / getSocialCardUsers / getSocialExhibitorOptions 为前端便利接口
 * （供下拉选项与名称解析），真实后端由运营用户检索 / 展商列表接口承载，此处以 mock 兜底。
 */
import { http, ApiError } from '@/utils/request'
import type {
  CardExchangeDecision,
  CardExchangeFilter,
  CardExchangeRequest,
  CardExchangeRespondResult,
  ContactAccessRevokeResult,
  ContactCapabilityConfig,
  ContactConfigSaveParams,
  IntentionTargetType,
  SocialAssignee,
  SocialAssignResult,
  SocialCardUser,
  SocialConfigMeta,
  SocialDecision,
  SocialExhibitorOption,
  SocialIntention,
  SocialIntentionFilter,
  SocialIntentionStatus,
  SocialProcessParams,
  SocialProcessResult,
} from '@/types'

/** 深拷贝（读取出参用，隔离 mock store 内部引用）。 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/** 生成版本号：yyyy.MM.dd-N（N 为当日保存序号，控制前台缓存失效）。 */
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

/** 处理决策 → 目标状态（镜像后端 SocialAdminService::DECISIONS）。 */
const DECISIONS: Record<SocialDecision, SocialIntentionStatus> = {
  deliver: 'delivered',
  complete: 'completed',
  close: 'closed',
}

/** 合法目标类型（对齐后端 SocialAdminService::TARGET_TYPES）。 */
const TARGET_TYPES: IntentionTargetType[] = ['user', 'exhibitor', 'activity']

/** 身份标签上限（对齐后端 MAX_IDENTITY_TAGS）。 */
const MAX_IDENTITY_TAGS = 20

/** 备注 / 原因长度上限（对齐后端 MAX_REMARK）。 */
const MAX_REMARK = 1000

/** 模拟当前登录运营 user_id（真实后端取 currentUserId()）。 */
const MOCK_OPERATOR_ID = '201'

/** mock 跟进人 / 运营列表（供分配下拉 + 处理人 / 跟进人名称解析）。 */
const initialAssignees: SocialAssignee[] = [
  { userId: '201', name: '王运营' },
  { userId: '202', name: '李商务' },
  { userId: '203', name: '张拓展' },
]

/** mock 关联活动展商选项（id 为数字串，对齐 hc_exhibitor BIGINT 主键）。 */
const initialExhibitors: SocialExhibitorOption[] = [
  { id: '5001', name: '智链科技有限公司' },
  { id: '5002', name: '云图数据' },
  { id: '5003', name: '绿能科技' },
]

/** mock 可配置联系能力的候选用户（供配置面板用户选择器）。 */
const initialCardUsers: SocialCardUser[] = [
  { userId: '1002', name: '李华', roleLabel: 'guest' },
  { userId: '301', name: '王教授', roleLabel: 'guest' },
  { userId: '1001', name: '张明', roleLabel: 'audience' },
  { userId: '302', name: '刘观众', roleLabel: 'audience' },
]

/**
 * mock 初始交流意向（覆盖 3 目标类型 × 4 交流类型 × 全状态 + 提交人 / 跟进人 / 转达-关闭字段），
 * 便于演示按目标 / 类型 / 状态 / 跟进人 / 时间筛选与处理流转。
 */
const initialIntentions: SocialIntention[] = [
  {
    id: '9001',
    targetType: 'user',
    targetId: '1002',
    intentionType: 'cooperation',
    submitterUserId: '1001',
    submitterName: '张明',
    submitterCompany: '智链科技有限公司',
    submitterTitle: '商务总监',
    submitterEmail: 'zhangming@zhilian.com',
    submitterMobile: '13900002222',
    message: '希望就供应链数字化方案与贵方深入交流，期待对接。',
    purpose: '寻求合作',
    status: 'pending',
    assigneeUserId: '',
    deliveredAt: '',
    processRemark: '',
    closeReason: '',
    processedAt: '',
    processedBy: '',
    createdAt: '2026-05-20 09:12:00',
    updatedAt: '2026-05-20 09:12:00',
  },
  {
    id: '9002',
    targetType: 'exhibitor',
    targetId: '5002',
    intentionType: 'investment',
    submitterUserId: '1002',
    submitterName: '李华',
    submitterCompany: '云图数据',
    submitterTitle: '创始人',
    submitterEmail: 'lihua@yuntu.io',
    submitterMobile: '13700003333',
    message: '关注贵展商的数据中台项目，希望了解融资计划。',
    purpose: '投资意向',
    status: 'delivered',
    assigneeUserId: '201',
    deliveredAt: '2026-05-22 15:30:00',
    processRemark: '已转达至展商商务对接人，等待回复。',
    closeReason: '',
    processedAt: '2026-05-22 15:30:00',
    processedBy: '201',
    createdAt: '2026-05-19 03:40:00',
    updatedAt: '2026-05-22 15:30:00',
  },
  {
    id: '9003',
    targetType: 'activity',
    targetId: '7003',
    intentionType: 'media',
    submitterUserId: '1003',
    submitterName: '陈静',
    submitterCompany: '绿能传媒',
    submitterTitle: '主编',
    submitterEmail: 'chenjing@greenmedia.com',
    submitterMobile: '13600004444',
    message: '计划报道该主题论坛，希望安排嘉宾专访。',
    purpose: '媒体采访',
    status: 'completed',
    assigneeUserId: '202',
    deliveredAt: '2026-05-17 11:00:00',
    processRemark: '已安排专访并完成对接。',
    closeReason: '',
    processedAt: '2026-05-18 16:20:00',
    processedBy: '202',
    createdAt: '2026-05-15 06:25:00',
    updatedAt: '2026-05-18 16:20:00',
  },
  {
    id: '9004',
    targetType: 'user',
    targetId: '301',
    intentionType: 'other',
    submitterUserId: '',
    submitterName: '赵强',
    submitterCompany: '某品牌方',
    submitterTitle: '',
    submitterEmail: '',
    submitterMobile: '13500005555',
    message: '希望与王教授交流学术合作，但联系方式无效。',
    purpose: '学术交流',
    status: 'closed',
    assigneeUserId: '203',
    deliveredAt: '',
    processRemark: '',
    closeReason: '提交人联系方式无效，多次联系未果，关闭。',
    processedAt: '2026-05-15 09:00:00',
    processedBy: '203',
    createdAt: '2026-05-14 08:00:00',
    updatedAt: '2026-05-15 09:00:00',
  },
  {
    id: '9005',
    targetType: 'user',
    targetId: '1002',
    intentionType: 'cooperation',
    submitterUserId: '1005',
    submitterName: '孙琳',
    submitterCompany: '旧合作企业',
    submitterTitle: '渠道经理',
    submitterEmail: 'sunlin@oldco.com',
    submitterMobile: '13400006666',
    message: '续签渠道合作，希望面谈细节。',
    purpose: '寻求合作',
    status: 'pending',
    assigneeUserId: '',
    deliveredAt: '',
    processRemark: '',
    closeReason: '',
    processedAt: '',
    processedBy: '',
    createdAt: '2026-05-21 10:30:00',
    updatedAt: '2026-05-21 10:30:00',
  },
]

/**
 * mock 初始联系能力配置（按 userId；覆盖「已公开嘉宾 + 含身份标签 / 关联展商」与「默认观众」）。
 * 未在此表的用户 getContactConfig 返回默认配置（始终输出键，供表单初始化），同后端无名片行口径。
 */
const initialCards: Record<string, ContactCapabilityConfig> = {
  '1002': {
    userId: '1002',
    publicEmail: 'lihua@yuntu.io',
    allowMessage: true,
    allowContact: true,
    publishStatus: true,
    cardStatus: 'active',
    cardVisibilityScope: 'public',
    identityTags: ['investor', 'enterprise'],
    affiliatedEntity: '云图数据',
    relatedExhibitorId: '5002',
  },
  '301': {
    userId: '301',
    publicEmail: '',
    allowMessage: true,
    allowContact: false,
    publishStatus: true,
    cardStatus: 'active',
    cardVisibilityScope: 'public',
    identityTags: ['university', 'government'],
    affiliatedEntity: '某高校人工智能研究院',
    relatedExhibitorId: '',
  },
}

/**
 * mock 初始名片交换申请（US-094）。覆盖 全状态 × 全授权态边界：
 *  - pending（待处理·无授权）→ 可同意 / 拒绝；
 *  - agreed + active（已同意·授权有效）→ 可撤销；
 *  - agreed + active + targetCardClosed（嘉宾已关闭名片但历史授权仍有效，AC#2）；
 *  - rejected（已拒绝·无授权）/ withdrawn（申请人撤回）/ agreed + revoked（授权已撤销）→ 终态无操作。
 */
const initialCardExchanges: CardExchangeRequest[] = [
  {
    id: '8001',
    applicantUserId: '1001',
    applicantName: '张明',
    applicantCompany: '智链科技有限公司',
    applicantTitle: '商务总监',
    applicantMobile: '13900002222',
    applicantEmail: 'zhangming@zhilian.com',
    targetUserId: '1002',
    targetName: '李华',
    targetCompany: '云图数据',
    applyMessage: '李总您好，希望交换名片就供应链数字化方案深入沟通。',
    status: 'pending',
    accessStatus: 'none',
    grantedAt: '',
    revokedAt: '',
    targetCardClosed: false,
    createdAt: '2026-05-23 10:20:00',
    respondedAt: '',
    respondedBy: '',
  },
  {
    id: '8002',
    applicantUserId: '1003',
    applicantName: '陈静',
    applicantCompany: '绿能传媒',
    applicantTitle: '主编',
    applicantMobile: '13600004444',
    applicantEmail: 'chenjing@greenmedia.com',
    targetUserId: '301',
    targetName: '王教授',
    targetCompany: '某高校人工智能研究院',
    applyMessage: '王教授您好，想就 AI 学术报道交换名片后续对接。',
    status: 'agreed',
    accessStatus: 'active',
    grantedAt: '2026-05-22 14:05:00',
    revokedAt: '',
    targetCardClosed: false,
    createdAt: '2026-05-21 09:10:00',
    respondedAt: '2026-05-22 14:05:00',
    respondedBy: '301',
  },
  {
    id: '8003',
    applicantUserId: '1005',
    applicantName: '孙琳',
    applicantCompany: '旧合作企业',
    applicantTitle: '渠道经理',
    applicantMobile: '13400006666',
    applicantEmail: 'sunlin@oldco.com',
    targetUserId: '1002',
    targetName: '李华',
    targetCompany: '云图数据',
    applyMessage: '李总，渠道续签事宜希望交换名片当面沟通。',
    status: 'agreed',
    accessStatus: 'active',
    grantedAt: '2026-05-20 16:40:00',
    revokedAt: '',
    targetCardClosed: true,
    createdAt: '2026-05-19 11:00:00',
    respondedAt: '2026-05-20 16:40:00',
    respondedBy: '1002',
  },
  {
    id: '8004',
    applicantUserId: '1006',
    applicantName: '周凯',
    applicantCompany: '远见投资机构',
    applicantTitle: '投资经理',
    applicantMobile: '13300007777',
    applicantEmail: 'zhoukai@vcfund.com',
    targetUserId: '301',
    targetName: '王教授',
    targetCompany: '某高校人工智能研究院',
    applyMessage: '希望就产业投资合作交流。',
    status: 'rejected',
    accessStatus: 'none',
    grantedAt: '',
    revokedAt: '',
    targetCardClosed: false,
    createdAt: '2026-05-18 08:30:00',
    respondedAt: '2026-05-18 20:00:00',
    respondedBy: '301',
  },
  {
    id: '8005',
    applicantUserId: '1007',
    applicantName: '吴敏',
    applicantCompany: '初创团队',
    applicantTitle: '联合创始人',
    applicantMobile: '13200008888',
    applicantEmail: 'wumin@startup.io',
    targetUserId: '1002',
    targetName: '李华',
    targetCompany: '云图数据',
    applyMessage: '此前发起的交换申请，已由本人撤回。',
    status: 'withdrawn',
    accessStatus: 'none',
    grantedAt: '',
    revokedAt: '',
    targetCardClosed: false,
    createdAt: '2026-05-17 13:15:00',
    respondedAt: '',
    respondedBy: '',
  },
  {
    id: '8006',
    applicantUserId: '1008',
    applicantName: '郑伟',
    applicantCompany: '泛科技术公司',
    applicantTitle: 'CTO',
    applicantMobile: '13100009999',
    applicantEmail: 'zhengwei@fankej.com',
    targetUserId: '301',
    targetName: '王教授',
    targetCompany: '某高校人工智能研究院',
    applyMessage: '此前已同意，后因故由运营撤销授权。',
    status: 'agreed',
    accessStatus: 'revoked',
    grantedAt: '2026-05-16 10:00:00',
    revokedAt: '2026-05-22 09:30:00',
    targetCardClosed: false,
    createdAt: '2026-05-15 15:00:00',
    respondedAt: '2026-05-16 10:00:00',
    respondedBy: '301',
  },
]

/** 进程内可变 store（mock 持久化模拟）。每次写操作替换为新数组 / 新对象（不可变更新）。 */
const store: {
  version: string
  intentions: SocialIntention[]
  cards: Record<string, ContactCapabilityConfig>
  assignees: SocialAssignee[]
  cardUsers: SocialCardUser[]
  exhibitors: SocialExhibitorOption[]
  cardExchanges: CardExchangeRequest[]
} = {
  version: '2026.05.25-1',
  intentions: clone(initialIntentions),
  cards: clone(initialCards),
  assignees: clone(initialAssignees),
  cardUsers: clone(initialCardUsers),
  exhibitors: clone(initialExhibitors),
  cardExchanges: clone(initialCardExchanges),
}

function bumpVersion(): void {
  store.version = nextVersion(store.version)
}

/** 文本归一：trim + 限长；空 → null（对齐后端 clampText / stringOrNull）。 */
function clampText(value: string): string | null {
  const text = value.trim()
  if (text === '') return null
  return text.slice(0, MAX_REMARK)
}

/** 身份标签归一：去空白非空、去重保序、限量（对齐后端 normalizeIdentityTags）。 */
function normalizeIdentityTags(tags: string[]): string[] {
  const out: string[] = []
  for (const raw of tags) {
    const text = String(raw ?? '').trim()
    if (text !== '' && !out.includes(text)) {
      out.push(text)
      if (out.length >= MAX_IDENTITY_TAGS) break
    }
  }
  return out
}

/** 默认联系能力配置（无名片行时回填，始终输出键，对齐后端 SocialAdminPresenter::card({user_id})）。 */
function defaultCard(userId: string): ContactCapabilityConfig {
  return {
    userId,
    publicEmail: '',
    allowMessage: false,
    allowContact: false,
    publishStatus: false,
    cardStatus: 'active',
    cardVisibilityScope: 'public',
    identityTags: [],
    affiliatedEntity: '',
    relatedExhibitorId: '',
  }
}

// ───────────────────────── 元信息 / 选项 ─────────────────────────

/** 配置元信息（版本号），供页头展示。 */
export function getSocialMeta(): Promise<SocialConfigMeta> {
  return http<SocialConfigMeta>({
    url: '/admin/social/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

/** 跟进人 / 运营列表（供分配下拉与名称解析）。 */
export function getSocialAssignees(): Promise<SocialAssignee[]> {
  return http<SocialAssignee[]>({
    url: '/admin/social/assignees',
    silent: true,
    mock: () => clone(store.assignees),
  })
}

/** 可配置联系能力的候选用户（供配置面板用户选择器）。 */
export function getSocialCardUsers(): Promise<SocialCardUser[]> {
  return http<SocialCardUser[]>({
    url: '/admin/social/card-users',
    silent: true,
    mock: () => clone(store.cardUsers),
  })
}

/** 关联活动展商选项（供配置面板下拉）。 */
export function getSocialExhibitorOptions(): Promise<SocialExhibitorOption[]> {
  return http<SocialExhibitorOption[]>({
    url: '/admin/social/exhibitors',
    silent: true,
    mock: () => clone(store.exhibitors),
  })
}

// ───────────────────────── 交流意向处理池：读 ─────────────────────────

/** 交流意向列表（按筛选，提交时间倒序）。 */
export function getSocialIntentions(
  filter: Partial<SocialIntentionFilter> = {},
): Promise<SocialIntention[]> {
  return http<SocialIntention[]>({
    url: '/admin/social/intentions',
    params: { ...filter },
    mock: () => {
      const targetType = (filter.targetType ?? '').trim()
      const intentionType = (filter.intentionType ?? '').trim()
      const status = (filter.status ?? '').trim()
      const name = (filter.name ?? '').trim().toLowerCase()
      const company = (filter.company ?? '').trim().toLowerCase()
      const assignee = (filter.assigneeUserId ?? '').trim()
      const dateFrom = (filter.dateFrom ?? '').trim()
      const dateTo = (filter.dateTo ?? '').trim()
      const list = store.intentions.filter((it) => {
        if (targetType && it.targetType !== targetType) return false
        if (intentionType && it.intentionType !== intentionType) return false
        if (status && it.status !== status) return false
        if (name && !it.submitterName.toLowerCase().includes(name)) return false
        if (company && !it.submitterCompany.toLowerCase().includes(company)) return false
        if (assignee && it.assigneeUserId !== assignee) return false
        const day = it.createdAt.slice(0, 10)
        if (dateFrom && day < dateFrom) return false
        if (dateTo && day > dateTo) return false
        return true
      })
      return clone(list).sort((a, b) => b.createdAt.localeCompare(a.createdAt))
    },
  })
}

/** 单条交流意向详情。 */
export function getSocialIntention(id: string): Promise<SocialIntention> {
  return http<SocialIntention>({
    url: '/admin/social/intention',
    params: { id },
    mock: () => {
      const it = store.intentions.find((i) => i.id === id)
      if (!it) throw new ApiError('交流意向不存在')
      return clone(it)
    },
  })
}

// ───────────────────────── 交流意向处理池：写 ─────────────────────────

/**
 * 处理写（deliver/complete/close → delivered/completed/closed），回写转达时间 / 备注 / 关闭原因 /
 * 处理人 / 处理时间。close 必填关闭原因；deliver 回写转达时间（触发后端 US-101 通知，mock 不发）。
 */
export function processSocialIntention(
  id: string,
  params: SocialProcessParams,
): Promise<SocialProcessResult> {
  return http<SocialProcessResult>({
    url: '/admin/social/process',
    method: 'POST',
    data: { id, decision: params.decision, remark: params.remark, reason: params.reason },
    loading: true,
    mock: () => {
      const index = store.intentions.findIndex((i) => i.id === id)
      if (index < 0) throw new ApiError('交流意向不存在')
      const statusTo = DECISIONS[params.decision]
      if (!statusTo) throw new ApiError('处理决策非法')

      const it = store.intentions[index]
      const stamp = now()
      const remark = clampText(params.remark ?? '')
      const next: SocialIntention = {
        ...it,
        status: statusTo,
        processedAt: stamp,
        processedBy: MOCK_OPERATOR_ID,
        updatedAt: stamp,
      }
      if (remark !== null) next.processRemark = remark
      if (params.decision === 'deliver') next.deliveredAt = stamp
      if (params.decision === 'close') {
        const reason = clampText(params.reason ?? '')
        if (reason === null) throw new ApiError('请填写关闭原因')
        next.closeReason = reason
      }
      store.intentions = store.intentions.map((i, idx) => (idx === index ? next : i))
      bumpVersion()
      return { id, status: statusTo }
    },
  })
}

/** 分配跟进人。 */
export function assignSocialIntention(
  id: string,
  assigneeUserId: string,
): Promise<SocialAssignResult> {
  return http<SocialAssignResult>({
    url: '/admin/social/assign',
    method: 'POST',
    data: { id, assigneeUserId },
    loading: true,
    mock: () => {
      const index = store.intentions.findIndex((i) => i.id === id)
      if (index < 0) throw new ApiError('交流意向不存在')
      const assignee = assigneeUserId.trim()
      if (assignee === '') throw new ApiError('请选择跟进人')
      const stamp = now()
      const next: SocialIntention = {
        ...store.intentions[index],
        assigneeUserId: assignee,
        processedBy: MOCK_OPERATOR_ID,
        processedAt: stamp,
        updatedAt: stamp,
      }
      store.intentions = store.intentions.map((i, idx) => (idx === index ? next : i))
      bumpVersion()
      return { id, assigneeUserId: assignee }
    },
  })
}

// ───────────────────────── 联系能力统一配置（hc_audience_card） ─────────────────────────

/** 读取某用户当前联系能力配置（无名片行返回默认配置，便于表单回填）。 */
export function getContactConfig(userId: string): Promise<ContactCapabilityConfig> {
  return http<ContactCapabilityConfig>({
    url: '/admin/social/contact-config',
    params: { userId },
    mock: () => {
      const uid = userId.trim()
      if (uid === '') throw new ApiError('请指定用户')
      const card = store.cards[uid]
      return card ? clone(card) : defaultCard(uid)
    },
  })
}

/**
 * 联系能力统一配置写（按 userId upsert：公开邮箱 / 允许留言 / 允许展示名片 / 身份标签 / 所属主体 / 关联展商）。
 * 只读派生字段（allowContact / cardStatus / cardVisibilityScope）保留既有 / 默认值，对齐后端口径。
 */
export function saveContactConfig(
  userId: string,
  params: ContactConfigSaveParams,
): Promise<ContactCapabilityConfig> {
  return http<ContactCapabilityConfig>({
    url: '/admin/social/contact-config/save',
    method: 'POST',
    data: {
      userId,
      publicEmail: params.publicEmail,
      allowMessage: params.allowMessage,
      publishStatus: params.publishStatus,
      identityTags: params.identityTags,
      affiliatedEntity: params.affiliatedEntity,
      relatedExhibitorId: params.relatedExhibitorId,
    },
    loading: true,
    mock: () => {
      const uid = userId.trim()
      if (uid === '') throw new ApiError('请指定用户')
      const relatedRaw = params.relatedExhibitorId.trim()
      const relatedExhibitorId = /^\d+$/.test(relatedRaw) ? relatedRaw : ''
      const prev = store.cards[uid] ?? defaultCard(uid)
      const saved: ContactCapabilityConfig = {
        ...prev,
        userId: uid,
        publicEmail: params.publicEmail.trim(),
        allowMessage: params.allowMessage,
        publishStatus: params.publishStatus,
        identityTags: normalizeIdentityTags(params.identityTags),
        affiliatedEntity: params.affiliatedEntity.trim(),
        relatedExhibitorId,
      }
      store.cards = { ...store.cards, [uid]: saved }
      bumpVersion()
      return clone(saved)
    },
  })
}

// ───────────────────────── 名片交换申请管理（US-094 · hc_card_exchange_request / hc_contact_access） ─────────────────────────

/** 名片交换申请列表（按筛选，发起时间倒序）。 */
export function getCardExchangeRequests(
  filter: Partial<CardExchangeFilter> = {},
): Promise<CardExchangeRequest[]> {
  return http<CardExchangeRequest[]>({
    url: '/admin/social/card-exchanges',
    params: { ...filter },
    mock: () => {
      const status = (filter.status ?? '').trim()
      const applicant = (filter.applicantName ?? '').trim().toLowerCase()
      const target = (filter.targetName ?? '').trim().toLowerCase()
      const dateFrom = (filter.dateFrom ?? '').trim()
      const dateTo = (filter.dateTo ?? '').trim()
      const list = store.cardExchanges.filter((req) => {
        if (status && req.status !== status) return false
        if (applicant && !req.applicantName.toLowerCase().includes(applicant)) return false
        if (target && !req.targetName.toLowerCase().includes(target)) return false
        const day = req.createdAt.slice(0, 10)
        if (dateFrom && day < dateFrom) return false
        if (dateTo && day > dateTo) return false
        return true
      })
      return clone(list).sort((a, b) => b.createdAt.localeCompare(a.createdAt))
    },
  })
}

/** 单条名片交换申请详情。 */
export function getCardExchangeRequest(id: string): Promise<CardExchangeRequest> {
  return http<CardExchangeRequest>({
    url: '/admin/social/card-exchange',
    params: { id },
    mock: () => {
      const req = store.cardExchanges.find((r) => r.id === id)
      if (!req) throw new ApiError('名片交换申请不存在')
      return clone(req)
    },
  })
}

/**
 * 处理名片交换申请（同意 / 拒绝，镜像后端 {@see \App\Domain\Social\CardExchangeService::respond}）。
 * 仅 pending 可处理（否则报已处理）；同意 → status=agreed 并自动生成长期联系方式查看授权
 * （accessStatus=active，对应后端 grantContactAccess）；拒绝 → status=rejected，不生成授权。
 */
export function respondCardExchange(
  id: string,
  decision: CardExchangeDecision,
): Promise<CardExchangeRespondResult> {
  return http<CardExchangeRespondResult>({
    url: '/admin/social/card-exchange/respond',
    method: 'POST',
    data: { id, decision },
    loading: true,
    mock: () => {
      const index = store.cardExchanges.findIndex((r) => r.id === id)
      if (index < 0) throw new ApiError('名片交换申请不存在')
      const req = store.cardExchanges[index]
      if (req.status !== 'pending') throw new ApiError('该名片交换申请已处理')
      if (decision !== 'agree' && decision !== 'reject') throw new ApiError('不支持的处理方式')
      const stamp = now()
      const agreed = decision === 'agree'
      const next: CardExchangeRequest = {
        ...req,
        status: agreed ? 'agreed' : 'rejected',
        accessStatus: agreed ? 'active' : 'none',
        grantedAt: agreed ? stamp : req.grantedAt,
        respondedAt: stamp,
        respondedBy: MOCK_OPERATOR_ID,
      }
      store.cardExchanges = store.cardExchanges.map((r, idx) => (idx === index ? next : r))
      bumpVersion()
      return { id, status: next.status, accessStatus: next.accessStatus }
    },
  })
}

/**
 * 手动撤销联系方式查看授权（AC#2：已同意历史授权默认长期有效，除非手动撤销；嘉宾关闭名片不自动撤销）。
 * 仅 accessStatus=active 可撤销；撤销后 accessStatus=revoked 并回写撤销时间，申请状态（agreed）不变。
 */
export function revokeContactAccess(id: string): Promise<ContactAccessRevokeResult> {
  return http<ContactAccessRevokeResult>({
    url: '/admin/social/contact-access/revoke',
    method: 'POST',
    data: { id },
    loading: true,
    mock: () => {
      const index = store.cardExchanges.findIndex((r) => r.id === id)
      if (index < 0) throw new ApiError('名片交换申请不存在')
      const req = store.cardExchanges[index]
      if (req.accessStatus !== 'active') throw new ApiError('该授权不可撤销')
      const next: CardExchangeRequest = {
        ...req,
        accessStatus: 'revoked',
        revokedAt: now(),
      }
      store.cardExchanges = store.cardExchanges.map((r, idx) => (idx === index ? next : r))
      bumpVersion()
      return { id, accessStatus: next.accessStatus }
    },
  })
}
