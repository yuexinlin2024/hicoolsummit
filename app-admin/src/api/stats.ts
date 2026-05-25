/**
 * 数据统计看板域 api（后台 · US-099 数据统计看板）。页面只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 *
 * 后端有统计聚合纯类但【无 Admin 统计端点】→ 前端按 Domain 服务出参自建 mock 契约 + 端点 URL，
 * 待后端补 /admin/stats/* 端点后零改签名对接（沿用 US-097「Domain 纯类有、Admin 端点无→镜像服务签名」）：
 *  - 筛选选项 ：GET /admin/stats/options              （活动 / 分舞台下拉）
 *  - 活动统计 ：GET /admin/stats/activity             （汇总 + 逐活动明细分页，对位 OperationStatsService::activityStats）
 *  - 活动导出 ：GET /admin/stats/activity/export      （按筛选返全量明细，格式无关，前端 toCsv 落地）
 *  - 邀请转化 ：GET /admin/stats/invite-conversion    （对位 OperationStatsService::inviteConversion）
 *  - 商务 KPI ：GET /admin/stats/business-kpi         （对位 BusinessConnectionKpiService::summary）
 *
 * 统计为【只读聚合】：mock 用进程内常量数据派生计数，无写操作 / 无版本号。
 * 筛选 / 分页 / 汇总口径严格镜像后端：summary 跨【符合筛选】全集计算（不受分页限制）、
 * items 按 activityDate、activityId 升序后分页、total=符合筛选的活动总数（与 summary.activityCount 同口径）。
 */
import { http } from '@/utils/request'
import type {
  ActivityStatsItem,
  ActivityStatsQueryParams,
  ActivityStatsResult,
  ActivityStatsSummary,
  BusinessConnectionKpi,
  InviteConversion,
  StatsExportColumn,
  StatsExportResult,
  StatsFilterOptions,
} from '@/types'

/** 深拷贝（读取出参用，隔离 mock 内部引用）。 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/** pageSize 上限（对位 ActivityStatsQuery::MAX_PAGE_SIZE）。 */
const MAX_PAGE_SIZE = 100
/** 默认每页条数（对位 ActivityStatsQuery::DEFAULT_PAGE_SIZE 的看板取值，看板用 10 便于分页演示）。 */
const DEFAULT_PAGE_SIZE = 10

// ───────────────────────── mock 数据（只读聚合源）─────────────────────────

/** 分舞台字典（id + 名称 {zh,en}），活动 stageId 引用之。 */
const MOCK_STAGES: { id: number; name: { zh: string; en: string } }[] = [
  { id: 1, name: { zh: '主舞台', en: 'Main Stage' } },
  { id: 2, name: { zh: '创投舞台', en: 'Venture Stage' } },
  { id: 3, name: { zh: '全球化舞台', en: 'Global Stage' } },
  { id: 4, name: { zh: '技术舞台', en: 'Tech Stage' } },
]

/**
 * 活动统计明细源（逐活动浏览量 / 报名数 / 嘉宾数 / 议程数）。
 * 覆盖边界：跨 4 分舞台、跨 3 天、含零报名 / 零议程活动、zh·en 长短混排，14 条便于分页（pageSize 10 → 2 页）。
 */
const MOCK_ACTIVITIES: ActivityStatsItem[] = [
  { activityId: 1, title: { zh: '开幕主论坛', en: 'Opening Keynote Forum' }, stageId: 1, activityDate: '2026-06-28', viewCount: 8421, signupCount: 1180, speakerCount: 12, agendaCount: 9 },
  { activityId: 2, title: { zh: '全球独角兽峰会', en: 'Global Unicorn Summit' }, stageId: 2, activityDate: '2026-06-28', viewCount: 5230, signupCount: 642, speakerCount: 8, agendaCount: 6 },
  { activityId: 3, title: { zh: '大模型应用实践分论坛', en: 'LLM Applications Sub-forum' }, stageId: 4, activityDate: '2026-06-28', viewCount: 4675, signupCount: 588, speakerCount: 7, agendaCount: 8 },
  { activityId: 4, title: { zh: '出海与全球化圆桌', en: 'Going Global Roundtable' }, stageId: 3, activityDate: '2026-06-28', viewCount: 3110, signupCount: 410, speakerCount: 6, agendaCount: 5 },
  { activityId: 5, title: { zh: '硬科技投资专场', en: 'Deep Tech Investment Session' }, stageId: 2, activityDate: '2026-06-29', viewCount: 2890, signupCount: 356, speakerCount: 5, agendaCount: 4 },
  { activityId: 6, title: { zh: '青年创业者之夜', en: 'Young Founders Night' }, stageId: 1, activityDate: '2026-06-29', viewCount: 2540, signupCount: 298, speakerCount: 9, agendaCount: 3 },
  { activityId: 7, title: { zh: 'AI Agent 技术深潜', en: 'AI Agent Deep Dive' }, stageId: 4, activityDate: '2026-06-29', viewCount: 3980, signupCount: 472, speakerCount: 6, agendaCount: 7 },
  { activityId: 8, title: { zh: '跨境支付与合规', en: 'Cross-border Payment & Compliance' }, stageId: 3, activityDate: '2026-06-29', viewCount: 1760, signupCount: 184, speakerCount: 4, agendaCount: 4 },
  { activityId: 9, title: { zh: '女性创业力量', en: 'Women in Entrepreneurship' }, stageId: 1, activityDate: '2026-06-30', viewCount: 2210, signupCount: 265, speakerCount: 7, agendaCount: 5 },
  { activityId: 10, title: { zh: '早期项目路演专场', en: 'Early-stage Pitch Session' }, stageId: 2, activityDate: '2026-06-30', viewCount: 1985, signupCount: 0, speakerCount: 0, agendaCount: 12 },
  { activityId: 11, title: { zh: '绿色能源与可持续', en: 'Green Energy & Sustainability' }, stageId: 3, activityDate: '2026-06-30', viewCount: 1430, signupCount: 142, speakerCount: 5, agendaCount: 3 },
  { activityId: 12, title: { zh: '开发者工具生态', en: 'Developer Tooling Ecosystem' }, stageId: 4, activityDate: '2026-06-30', viewCount: 2675, signupCount: 320, speakerCount: 6, agendaCount: 6 },
  { activityId: 13, title: { zh: '产业数字化转型', en: 'Industrial Digital Transformation' }, stageId: 3, activityDate: '2026-06-30', viewCount: 1290, signupCount: 96, speakerCount: 3, agendaCount: 0 },
  { activityId: 14, title: { zh: '闭幕颁奖盛典', en: 'Closing Awards Ceremony' }, stageId: 1, activityDate: '2026-06-30', viewCount: 6140, signupCount: 905, speakerCount: 10, agendaCount: 2 },
]

/** 邀请记录各状态计数（对位 OperationStatsRepository::inviteStatusCounts）。 */
const MOCK_INVITE_COUNTS = {
  notVisited: 118,
  visited: 87,
  registered: 45,
}

/** 商务连接 KPI 计数（对位 BusinessConnectionStatsRepository 各 count*）。 */
const MOCK_BUSINESS_KPI: BusinessConnectionKpi = {
  cardExposure: 3284,
  favorite: 642,
  emailClick: 418,
  intentionSubmitted: 156,
  delivered: 98,
  effectiveConnection: 64,
}

// ───────────────────────── 归一 / 筛选辅助（镜像 ActivityStatsQuery）─────────────────────────

const DATE_RE = /^\d{4}-\d{2}-\d{2}$/

/** 仅接受 YYYY-MM-DD，其余（空白 / 非法）归一为 ''（不限）。 */
function normalizeDate(date: string): string {
  const trimmed = (date ?? '').trim()
  return DATE_RE.test(trimmed) ? trimmed : ''
}

/** pageSize 归一：<=0 取默认，超上限封顶（对位 clampPageSize）。 */
function clampPageSize(size: number): number {
  if (!Number.isFinite(size) || size <= 0) return DEFAULT_PAGE_SIZE
  return Math.min(Math.trunc(size), MAX_PAGE_SIZE)
}

/** 归一查询条件（系统边界归一，对位 ActivityStatsQuery::fromInputs）。 */
function normalizeQuery(params: Partial<ActivityStatsQueryParams>): ActivityStatsQueryParams {
  const activityId = Number(params.activityId)
  const stageId = Number(params.stageId)
  const page = Number(params.page)
  return {
    activityId: Number.isFinite(activityId) && activityId > 0 ? activityId : 0,
    stageId: Number.isFinite(stageId) && stageId > 0 ? stageId : 0,
    dateFrom: normalizeDate(params.dateFrom ?? ''),
    dateTo: normalizeDate(params.dateTo ?? ''),
    page: Number.isFinite(page) && page > 0 ? Math.trunc(page) : 1,
    pageSize: clampPageSize(Number(params.pageSize)),
  }
}

/** 按归一后的筛选条件过滤活动明细（不分页）。 */
function filterActivities(query: ActivityStatsQueryParams): ActivityStatsItem[] {
  return MOCK_ACTIVITIES.filter((a) => {
    if (query.activityId > 0 && a.activityId !== query.activityId) return false
    if (query.stageId > 0 && a.stageId !== query.stageId) return false
    const date = a.activityDate ?? ''
    if (query.dateFrom !== '' && (date === '' || date < query.dateFrom)) return false
    if (query.dateTo !== '' && (date === '' || date > query.dateTo)) return false
    return true
  })
}

/** 排序：按 activityDate、activityId 升序（对位仓储 activityItems 排序口径）。 */
function sortActivities(list: ActivityStatsItem[]): ActivityStatsItem[] {
  return [...list].sort((a, b) => {
    const da = a.activityDate ?? ''
    const db = b.activityDate ?? ''
    if (da !== db) return da < db ? -1 : 1
    return a.activityId - b.activityId
  })
}

/** 跨【符合筛选】全集汇总（不受分页限制，对位 activityTotals）。 */
function summarize(list: ActivityStatsItem[]): ActivityStatsSummary {
  return list.reduce<ActivityStatsSummary>(
    (acc, a) => ({
      activityCount: acc.activityCount + 1,
      viewCount: acc.viewCount + a.viewCount,
      signupCount: acc.signupCount + a.signupCount,
      speakerCount: acc.speakerCount + a.speakerCount,
      agendaCount: acc.agendaCount + a.agendaCount,
    }),
    { activityCount: 0, viewCount: 0, signupCount: 0, speakerCount: 0, agendaCount: 0 },
  )
}

/** 活动统计导出列（对位前端表格列，label 双语）。 */
const EXPORT_COLUMNS: StatsExportColumn[] = [
  { key: 'title', label: { zh: '活动名称', en: 'Activity' } },
  { key: 'stageId', label: { zh: '分舞台', en: 'Stage' } },
  { key: 'activityDate', label: { zh: '活动日期', en: 'Date' } },
  { key: 'viewCount', label: { zh: '浏览量', en: 'Views' } },
  { key: 'signupCount', label: { zh: '报名数', en: 'Signups' } },
  { key: 'speakerCount', label: { zh: '嘉宾数', en: 'Speakers' } },
  { key: 'agendaCount', label: { zh: '议程数', en: 'Agendas' } },
]

// ───────────────────────── 接口 ─────────────────────────

/** 活动统计筛选下拉选项（活动 / 分舞台）。 */
export function getStatsFilterOptions(): Promise<StatsFilterOptions> {
  return http<StatsFilterOptions>({
    url: '/admin/stats/options',
    silent: true,
    mock: () => ({
      activities: MOCK_ACTIVITIES.map((a) => ({ id: a.activityId, title: a.title })),
      stages: clone(MOCK_STAGES),
    }),
  })
}

/** 活动统计：汇总 + 逐活动明细（分页）。对位 OperationStatsService::activityStats。 */
export function getActivityStats(
  params: Partial<ActivityStatsQueryParams> = {},
): Promise<ActivityStatsResult> {
  return http<ActivityStatsResult>({
    url: '/admin/stats/activity',
    params: { ...params },
    mock: () => {
      const query = normalizeQuery(params)
      const filtered = sortActivities(filterActivities(query))
      const summary = summarize(filtered)
      const start = (query.page - 1) * query.pageSize
      const items = filtered.slice(start, start + query.pageSize)
      return {
        summary,
        items: clone(items),
        total: summary.activityCount,
        page: query.page,
        pageSize: query.pageSize,
      }
    },
  })
}

/** 活动统计导出（按当前筛选返【全量】明细，不分页）。前端据此生成 CSV。 */
export function exportActivityStats(
  params: Partial<ActivityStatsQueryParams> = {},
): Promise<StatsExportResult> {
  return http<StatsExportResult>({
    url: '/admin/stats/activity/export',
    params: { ...params },
    loading: true,
    mock: () => {
      const query = normalizeQuery(params)
      const filtered = sortActivities(filterActivities(query))
      return {
        columns: clone(EXPORT_COLUMNS),
        rows: clone(filtered),
        total: filtered.length,
      }
    },
  })
}

/** 邀请转化：各状态计数 + 总量 + 转化率。对位 OperationStatsService::inviteConversion。 */
export function getInviteConversion(): Promise<InviteConversion> {
  return http<InviteConversion>({
    url: '/admin/stats/invite-conversion',
    mock: () => {
      const { notVisited, visited, registered } = MOCK_INVITE_COUNTS
      const total = notVisited + visited + registered
      return {
        total,
        notVisited,
        visited,
        registered,
        conversionRate: total > 0 ? Math.round((registered / total) * 10000) / 10000 : 0,
      }
    },
  })
}

/** 商务连接 KPI 汇总。对位 BusinessConnectionKpiService::summary。 */
export function getBusinessKpi(): Promise<BusinessConnectionKpi> {
  return http<BusinessConnectionKpi>({
    url: '/admin/stats/business-kpi',
    mock: () => clone(MOCK_BUSINESS_KPI),
  })
}
