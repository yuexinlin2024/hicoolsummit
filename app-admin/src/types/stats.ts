/**
 * 数据统计看板域（后台运营）契约 · admin US-099。
 *
 * 后端有统计聚合纯类但【无 Admin 统计端点】（`App\Domain\Stats\OperationStatsService`（US-113）/
 * `App\Domain\Social\BusinessConnectionKpiService`（US-102）经各域调用、未暴露 Api\Admin\Stats），
 * 故前端按这些 Domain 服务出参【自建 mock 契约 + 端点 URL】，翻 VITE_USE_MOCK=false 待后端补
 * /admin/stats/* 端点后零改签名（沿用 US-097「后端有 Domain 纯类无 Admin 端点→镜像服务签名自建端点」）。
 *
 *  - ActivityStatsSummary / Item / Result：活动统计（浏览量 / 报名数 / 嘉宾数 / 议程数），
 *    对位 OperationStatsService::activityStats（summary + items + 分页）；
 *  - InviteConversion：邀请转化各状态计数 + 转化率，对位 OperationStatsService::inviteConversion；
 *  - BusinessConnectionKpi：商务连接 6 项 KPI，对位 BusinessConnectionKpiService::summary。
 */
import type { LangText } from './common'

/**
 * 活动统计汇总（跨【符合筛选】的全部活动，不分页）。
 * 对位 OperationStatsService::activityStats() 返回的 summary。
 */
export interface ActivityStatsSummary {
  /** 活动总数（符合筛选）。 */
  activityCount: number
  /** 浏览量合计（读 hc_activity.view_count，US-112）。 */
  viewCount: number
  /** 报名数合计（COUNT hc_activity_signup status=1）。 */
  signupCount: number
  /** 嘉宾数合计（COUNT hc_speaker）。 */
  speakerCount: number
  /** 议程数合计（COUNT hc_agenda）。 */
  agendaCount: number
}

/**
 * 逐活动统计明细（一行）。
 * 对位 OperationStatsService activityStats() items 元素（title 已解码为 {zh,en}）。
 */
export interface ActivityStatsItem {
  activityId: number
  /** 活动名称 {zh,en}。 */
  title: LangText
  /** 所属分舞台 id（0=未设分舞台）。 */
  stageId: number
  /** 活动日期 YYYY-MM-DD（null=未设）。 */
  activityDate: string | null
  viewCount: number
  signupCount: number
  speakerCount: number
  agendaCount: number
}

/**
 * 活动统计查询条件 + 分页（对位 ActivityStatsQuery::fromInputs 的入参语义）。
 * activityId/stageId<=0=不限；date 仅接受 YYYY-MM-DD（空=不限）；page≥1；pageSize 上限 100。
 */
export interface ActivityStatsQueryParams {
  /** 活动 id 筛选（0=不限）。 */
  activityId: number
  /** 分舞台 id 筛选（0=不限）。 */
  stageId: number
  /** 起始日期 YYYY-MM-DD（''=不限）。 */
  dateFrom: string
  /** 截止日期 YYYY-MM-DD（''=不限）。 */
  dateTo: string
  page: number
  pageSize: number
}

/**
 * 活动统计结果（汇总 + 逐活动明细分页）。
 * 对位 OperationStatsService::activityStats() 完整返回。
 */
export interface ActivityStatsResult {
  summary: ActivityStatsSummary
  items: ActivityStatsItem[]
  /** 符合筛选的活动总数（=summary.activityCount，作分页 total）。 */
  total: number
  page: number
  pageSize: number
}

/**
 * 邀请转化统计（各状态计数 + 总量 + 转化率）。
 * 对位 OperationStatsService::inviteConversion()。
 */
export interface InviteConversion {
  /** 邀请总量（notVisited+visited+registered）。 */
  total: number
  /** 未访问。 */
  notVisited: number
  /** 已访问未注册。 */
  visited: number
  /** 已注册成功。 */
  registered: number
  /** 转化率（registered/total，0-1，保留 4 位小数；total=0 时为 0）。 */
  conversionRate: number
}

/**
 * 商务连接 KPI 汇总。
 * 对位 BusinessConnectionKpiService::summary()（§十 M5 / US-ADM-009）。
 */
export interface BusinessConnectionKpi {
  /** 名片曝光（card_exposure 事件）。 */
  cardExposure: number
  /** 收藏（当前有效收藏 status=1）。 */
  favorite: number
  /** 发邮件点击（email_click 事件）。 */
  emailClick: number
  /** 交流意向提交（hc_intention 全量）。 */
  intentionSubmitted: number
  /** 被转达（已转达 / 已完成的交流意向）。 */
  delivered: number
  /** 有效对接（名片交换成功 agreed）。 */
  effectiveConnection: number
}

/** 活动统计筛选下拉选项（活动 / 分舞台）。 */
export interface StatsFilterOptions {
  /** 活动选项（id + 名称 {zh,en}）。 */
  activities: { id: number; title: LangText }[]
  /** 分舞台选项（id + 名称 {zh,en}）。 */
  stages: { id: number; name: LangText }[]
}

/** 导出列定义（格式无关；label 双语，前端按当前语言取表头）。 */
export interface StatsExportColumn {
  key: string
  label: LangText
}

/**
 * 活动统计导出结果（按当前筛选返回【全量】明细，不分页；前端据此生成 CSV）。
 * 沿用 InviteExportResult 的「后端导出格式无关、前端 toCsv 落地」口径（US-096）。
 */
export interface StatsExportResult {
  columns: StatsExportColumn[]
  rows: ActivityStatsItem[]
  total: number
}
