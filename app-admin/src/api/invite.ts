/**
 * 邀请域 api（后台 · US-095 内部员工账号关联管理 + US-096 邀请记录全量查询 / 导出）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端邀请域写 / 查接口（hc_staff_account_relation / hc_invite_record）：
 *  - 元信息      ：GET  /admin/invite/meta（mock 便利接口，控页头版本展示）
 *  - 关联列表    ：GET  /admin/invite/staff-relations
 *  - 关联详情    ：GET  /admin/invite/staff-relation
 *  - 保存关联    ：POST /admin/invite/staff-relation/save（空 id → 新增 / 非空 id → 更新）
 *  - 邀请记录列表：GET  /admin/invite/records（全量、多维筛选，对位后端 Admin_Invite.records）
 *  - 邀请记录导出：GET  /admin/invite/records/export（columns + rows + total，对位后端 Admin_Invite.export）
 *  - 重新生成二维码：POST /admin/invite/record/regenerate-qr（后端暂无端点，前端按 C 端邀请生成语义自建 mock 契约，待补后零改签名）
 * 业务规则镜像后端 {@see \App\Domain\Invite\InviteAdminService}：姓名必填、手机号必填且格式合法，
 * 手机号【过渡键唯一】、user_id【回写键唯一】（更新排除自身），错误以 ApiError 抛出供请求层统一提示。
 * 邀请记录筛选镜像后端 listAllInviteRecords：成功 / 发起时间区间、邀请人账号、是否内部员工、姓名 / 部门、页面类型、语种、被邀请状态。
 * mock 用进程内可变 store 模拟持久化：写即【替换为新数组】（不可变更新）并刷新 version，读返回深拷贝。
 */
import { http, ApiError } from '@/utils/request'
import type {
  AdminStaffRelation,
  InviteAdminRecord,
  InviteConfigMeta,
  InviteExportColumn,
  InviteExportResult,
  InviteQrResult,
  InviteRecordFilter,
  StaffRelationFilter,
  StaffRelationSaveParams,
  StaffRelationSaveResult,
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

/** 手机号格式（镜像后端 AccountFormat::isMobile：可选 + 前缀 + 6~15 位数字）。 */
function isMobile(value: string): boolean {
  return /^\+?[0-9]{6,15}$/.test(value.trim())
}

/** 备注归一：trim + 限长 512；空 → ''（对齐后端 clampRemark 的 NULL 在出参回退空串）。 */
function clampRemark(value: string): string {
  return value.trim().slice(0, 512)
}

/** 状态归一为 1/0（接受 number / 布尔；缺省 1=正常，对齐后端 normalizeStatus）。 */
function normalizeStatus(value: number): number {
  return value === 0 ? 0 : 1
}

/** id 解析为正整数；空 / 非纯数字 / 非正 → 0。 */
function parseId(value: string): number {
  const trimmed = value.trim()
  return /^[0-9]+$/.test(trimmed) && Number(trimmed) > 0 ? Number(trimmed) : 0
}

// —— mock 种子：覆盖「已回写 user_id / 仅手机号过渡键 / 禁用态 / 多部门」边界 ——
const initialRelations: AdminStaffRelation[] = [
  {
    id: '1',
    staffName: '王志远',
    department: '市场部',
    staffNo: 'HC-1001',
    mobile: '13800001001',
    userId: '101',
    status: 1,
    remark: '渠道邀请主力，已绑定前台账号',
    createdAt: '2026-05-10 09:12:00',
    updatedAt: '2026-05-20 14:08:00',
  },
  {
    id: '2',
    staffName: '李思颖',
    department: '商务拓展部',
    staffNo: 'HC-1042',
    mobile: '13800001002',
    userId: '',
    status: 1,
    remark: '尚未注册，待回写 user_id',
    createdAt: '2026-05-12 10:30:00',
    updatedAt: '2026-05-12 10:30:00',
  },
  {
    id: '3',
    staffName: '陈昊',
    department: '市场部',
    staffNo: '',
    mobile: '13800001003',
    userId: '103',
    status: 0,
    remark: '已离职，关联停用',
    createdAt: '2026-05-08 16:45:00',
    updatedAt: '2026-05-22 11:20:00',
  },
  {
    id: '4',
    staffName: 'Grace Liu',
    department: '国际合作部',
    staffNo: 'HC-1100',
    mobile: '+85291234567',
    userId: '',
    status: 1,
    remark: '',
    createdAt: '2026-05-15 08:00:00',
    updatedAt: '2026-05-15 08:00:00',
  },
]

// —— mock 种子：邀请记录全量，覆盖边界（内部员工 / 外部用户 / 游客、三种页面类型、zh·en、三种被邀请状态、含 / 不含成功时间）——
const initialRecords: InviteAdminRecord[] = [
  {
    id: '1',
    inviteCode: 'INV-20260512-0001',
    inviterUserId: '101',
    isInternalStaff: true,
    staffName: '王志远',
    department: '市场部',
    pageType: 'mp',
    lang: 'zh',
    targetPage: '/pages/home/index',
    status: 'registered',
    succeededAt: '2026-05-18 15:20:00',
    createdAt: '2026-05-12 09:30:00',
  },
  {
    id: '2',
    inviteCode: 'INV-20260512-0002',
    inviterUserId: '101',
    isInternalStaff: true,
    staffName: '王志远',
    department: '市场部',
    pageType: 'h5',
    lang: 'zh',
    targetPage: '/activity/keynote',
    status: 'visited',
    succeededAt: '',
    createdAt: '2026-05-12 14:05:00',
  },
  {
    id: '3',
    inviteCode: 'INV-20260514-0003',
    inviterUserId: '103',
    isInternalStaff: true,
    staffName: '陈昊',
    department: '市场部',
    pageType: 'en_page',
    lang: 'en',
    targetPage: '/en/register',
    status: 'not_visited',
    succeededAt: '',
    createdAt: '2026-05-14 11:48:00',
  },
  {
    id: '4',
    inviteCode: 'INV-20260515-0004',
    inviterUserId: '208',
    isInternalStaff: false,
    staffName: '',
    department: '',
    pageType: 'mp',
    lang: 'zh',
    targetPage: '/pages/exhibitor/list',
    status: 'registered',
    succeededAt: '2026-05-19 10:02:00',
    createdAt: '2026-05-15 16:20:00',
  },
  {
    id: '5',
    inviteCode: 'INV-20260516-0005',
    inviterUserId: '',
    isInternalStaff: false,
    staffName: '',
    department: '',
    pageType: 'h5',
    lang: 'en',
    targetPage: '/en/home',
    status: 'visited',
    succeededAt: '',
    createdAt: '2026-05-16 08:11:00',
  },
  {
    id: '6',
    inviteCode: 'INV-20260520-0006',
    inviterUserId: '101',
    isInternalStaff: true,
    staffName: '王志远',
    department: '市场部',
    pageType: 'mp',
    lang: 'zh',
    targetPage: '/pages/home/index',
    status: 'registered',
    succeededAt: '2026-05-21 09:45:00',
    createdAt: '2026-05-20 17:30:00',
  },
]

const store: {
  version: string
  relations: AdminStaffRelation[]
  records: InviteAdminRecord[]
  idSeq: number
} = {
  version: '2026.05.25-1',
  relations: clone(initialRelations),
  records: clone(initialRecords),
  idSeq: initialRelations.length,
}

function bumpVersion(): void {
  store.version = nextVersion(store.version)
}

// ───────────────────────── 元信息 ─────────────────────────

/** 邀请域配置元信息（版本号），供页头展示。 */
export function getInviteMeta(): Promise<InviteConfigMeta> {
  return http<InviteConfigMeta>({
    url: '/admin/invite/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

// ───────────────────────── 内部员工账号关联 ─────────────────────────

/** 内部员工账号关联列表（按筛选，含禁用项；对位后端 staffRelations）。 */
export function getStaffRelations(
  filter: Partial<StaffRelationFilter> = {},
): Promise<AdminStaffRelation[]> {
  return http<AdminStaffRelation[]>({
    url: '/admin/invite/staff-relations',
    params: { ...filter },
    mock: () => {
      const name = (filter.name ?? '').trim().toLowerCase()
      const department = (filter.department ?? '').trim().toLowerCase()
      const mobile = (filter.mobile ?? '').trim()
      const status = (filter.status ?? '').trim()
      const list = store.relations.filter((r) => {
        if (name && !r.staffName.toLowerCase().includes(name)) return false
        if (department && !r.department.toLowerCase().includes(department)) return false
        if (mobile && !r.mobile.includes(mobile)) return false
        if (status !== '' && String(r.status) !== status) return false
        return true
      })
      return clone(list)
    },
  })
}

/** 单条内部员工账号关联详情（供编辑表单预填）。 */
export function getStaffRelation(id: string): Promise<AdminStaffRelation> {
  return http<AdminStaffRelation>({
    url: '/admin/invite/staff-relation',
    params: { id },
    mock: () => {
      const found = store.relations.find((r) => r.id === id)
      if (!found) throw new ApiError('关联记录不存在')
      return clone(found)
    },
  })
}

/**
 * 保存内部员工账号关联（空 id → 新增 / 非空 id → 更新）。
 * 校验镜像后端：姓名必填、手机号必填且格式合法；手机号过渡键唯一、user_id 回写唯一（更新排除自身）。
 */
export function saveStaffRelation(
  params: StaffRelationSaveParams,
): Promise<StaffRelationSaveResult> {
  return http<StaffRelationSaveResult>({
    url: '/admin/invite/staff-relation/save',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => {
      const staffName = params.staffName.trim()
      if (staffName === '') throw new ApiError('请填写员工姓名')

      const mobile = params.mobile.trim()
      if (mobile === '') throw new ApiError('请填写绑定手机号')
      if (!isMobile(mobile)) throw new ApiError('手机号格式不正确')

      const userId = parseId(params.userId)
      const id = params.id.trim()

      // 唯一性：手机号过渡键 + user_id 回写键（更新时排除自身）。
      const byMobile = store.relations.find((r) => r.mobile === mobile)
      if (byMobile && byMobile.id !== id) throw new ApiError('该手机号已关联其他员工')
      if (userId > 0) {
        const byUser = store.relations.find((r) => parseId(r.userId) === userId)
        if (byUser && byUser.id !== id) throw new ApiError('该账号已关联其他员工')
      }

      const fields = {
        staffName,
        department: params.department.trim(),
        staffNo: params.staffNo.trim(),
        mobile,
        userId: userId > 0 ? String(userId) : '',
        status: normalizeStatus(params.status),
        remark: clampRemark(params.remark),
      }

      if (id === '') {
        store.idSeq += 1
        const newId = String(store.idSeq)
        const created: AdminStaffRelation = {
          id: newId,
          ...fields,
          createdAt: now(),
          updatedAt: now(),
        }
        store.relations = [...store.relations, created]
        bumpVersion()
        return { id: newId }
      }

      const index = store.relations.findIndex((r) => r.id === id)
      if (index < 0) throw new ApiError('关联记录不存在')
      const next: AdminStaffRelation = {
        ...store.relations[index],
        ...fields,
        updatedAt: now(),
      }
      store.relations = store.relations.map((r, i) => (i === index ? next : r))
      bumpVersion()
      return { id }
    },
  })
}

// ───────────────────────── 邀请记录全量查询 / 导出 ─────────────────────────

/** 邀请链接（二维码内容 = 链接，对齐 C 端 invite.mock 口径；邀请码为归因键）。 */
export function buildInviteLink(record: InviteAdminRecord): string {
  const code = encodeURIComponent(record.inviteCode)
  const target = encodeURIComponent(record.targetPage)
  return `https://hicool.com/invite?code=${code}&p=${record.pageType}&lang=${record.lang}&to=${target}`
}

/**
 * 导出列定义（镜像后端 InviteAdminPresenter::exportColumns，key 与记录输出键对齐）。
 * 导出格式（CSV）由前端按 columns + rows 生成，后端保持格式无关。
 */
const EXPORT_COLUMNS: InviteExportColumn[] = [
  { key: 'inviteCode', label: { zh: '邀请码', en: 'Invite Code' } },
  { key: 'inviterUserId', label: { zh: '邀请人账号', en: 'Inviter' } },
  { key: 'isInternalStaff', label: { zh: '是否内部员工', en: 'Internal Staff' } },
  { key: 'staffName', label: { zh: '员工姓名', en: 'Staff Name' } },
  { key: 'department', label: { zh: '部门', en: 'Department' } },
  { key: 'pageType', label: { zh: '页面类型', en: 'Page Type' } },
  { key: 'lang', label: { zh: '语种', en: 'Language' } },
  { key: 'targetPage', label: { zh: '跳转页面', en: 'Target Page' } },
  { key: 'status', label: { zh: '被邀请状态', en: 'Invite Status' } },
  { key: 'createdAt', label: { zh: '发起时间', en: 'Created At' } },
  { key: 'succeededAt', label: { zh: '成功时间', en: 'Succeeded At' } },
]

/** 日期上界补当日 23:59:59（对齐后端「仅日期补当日末刻」）。 */
function endOfDay(date: string): string {
  const d = date.trim()
  if (d === '') return ''
  return d.length <= 10 ? `${d} 23:59:59` : d
}

/** 按筛选过滤邀请记录（mock，镜像后端 listAllInviteRecords；按 createdAt、id 倒序）。 */
function filterRecords(filter: Partial<InviteRecordFilter>): InviteAdminRecord[] {
  const successFrom = (filter.successFrom ?? '').trim()
  const successTo = endOfDay(filter.successTo ?? '')
  const dateFrom = (filter.dateFrom ?? '').trim()
  const dateTo = endOfDay(filter.dateTo ?? '')
  const inviterUserId = parseId(filter.inviterUserId ?? '')
  const isInternalStaff = (filter.isInternalStaff ?? '').trim()
  const staffName = (filter.staffName ?? '').trim().toLowerCase()
  const department = (filter.department ?? '').trim().toLowerCase()
  const pageType = (filter.pageType ?? '').trim()
  const lang = (filter.lang ?? '').trim()
  const visitStatus = (filter.visitStatus ?? '').trim()

  const list = store.records.filter((r) => {
    // 成功时间区间：未成功（succeededAt 为空）不参与 >= / <= 比较，直接排除（同后端 NULL 比较为假）。
    if (successFrom !== '' && (r.succeededAt === '' || r.succeededAt < successFrom)) return false
    if (successTo !== '' && (r.succeededAt === '' || r.succeededAt > successTo)) return false
    if (dateFrom !== '' && r.createdAt < dateFrom) return false
    if (dateTo !== '' && r.createdAt > dateTo) return false
    if (inviterUserId > 0 && parseId(r.inviterUserId) !== inviterUserId) return false
    if (isInternalStaff !== '' && String(r.isInternalStaff ? 1 : 0) !== isInternalStaff) return false
    if (staffName && !r.staffName.toLowerCase().includes(staffName)) return false
    if (department && !r.department.toLowerCase().includes(department)) return false
    if (pageType && r.pageType !== pageType) return false
    if (lang && r.lang !== lang) return false
    if (visitStatus && r.status !== visitStatus) return false
    return true
  })

  // 按 createdAt 倒序、id 倒序（对齐后端排序）。
  return [...list].sort((a, b) => {
    if (a.createdAt !== b.createdAt) return a.createdAt < b.createdAt ? 1 : -1
    return parseId(a.id) < parseId(b.id) ? 1 : -1
  })
}

/** 邀请记录全量列表（按筛选，不受单邀请人限制；对位后端 records）。 */
export function getInviteRecords(
  filter: Partial<InviteRecordFilter> = {},
): Promise<InviteAdminRecord[]> {
  return http<InviteAdminRecord[]>({
    url: '/admin/invite/records',
    params: { ...filter },
    mock: () => clone(filterRecords(filter)),
  })
}

/** 按筛选导出邀请记录（columns + rows + total；对位后端 export，格式无关）。 */
export function exportInviteRecords(
  filter: Partial<InviteRecordFilter> = {},
): Promise<InviteExportResult> {
  return http<InviteExportResult>({
    url: '/admin/invite/records/export',
    params: { ...filter },
    loading: true,
    mock: () => {
      const rows = filterRecords(filter)
      return { columns: clone(EXPORT_COLUMNS), rows: clone(rows), total: rows.length }
    },
  })
}

/**
 * 重新生成邀请二维码（生成新邀请码，回写记录，返回新链接 + 二维码内容）。
 * 后端暂无该端点 → 前端按 C 端邀请生成语义自建 mock 契约，待后端补端点后翻 VITE_USE_MOCK=false 零改签名。
 */
export function regenerateInviteQr(id: string): Promise<InviteQrResult> {
  return http<InviteQrResult>({
    url: '/admin/invite/record/regenerate-qr',
    method: 'POST',
    data: { id },
    loading: true,
    mock: () => {
      const index = store.records.findIndex((r) => r.id === id)
      if (index < 0) throw new ApiError('邀请记录不存在')
      const d = new Date()
      const day = `${d.getFullYear()}${String(d.getMonth() + 1).padStart(2, '0')}${String(
        d.getDate(),
      ).padStart(2, '0')}`
      const rand = String(Math.floor(1000 + Math.random() * 9000))
      const newCode = `INV-${day}-${rand}`
      const next: InviteAdminRecord = { ...store.records[index], inviteCode: newCode }
      store.records = store.records.map((r, i) => (i === index ? next : r))
      const link = buildInviteLink(next)
      return { inviteCode: newCode, link, qrContent: link }
    },
  })
}
