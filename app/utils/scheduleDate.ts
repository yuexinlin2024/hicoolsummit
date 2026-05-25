/**
 * 日程日期工具（US-033 日程列表 / US-034 我的日程共用）。
 *
 * 日期 Tab 两行文案与卡片时间列日期均【由 ScheduleDay.date(YYYY-MM-DD) 派生】，
 * 以 1:1 还原原型 schedule.html 的「8月18日 / 周四」两行样式（契约 label 为合并文案不适配两行，故另算）。
 * 默认选中日期：含当前自然日则选当天，否则选首个可用（见 pickDefaultDate）。
 */
import type { Lang } from '@/types/common'

const WEEK_ZH = ['周日', '周一', '周二', '周三', '周四', '周五', '周六']
const WEEK_EN = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const MONTH_EN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

interface DateParts {
  m: number
  d: number
  weekday: number
}

function parseYmd(date: string): DateParts | null {
  const seg = date.split('-')
  if (seg.length !== 3) return null
  const y = Number(seg[0])
  const m = Number(seg[1])
  const d = Number(seg[2])
  if (!y || !m || !d) return null
  return { m, d, weekday: new Date(y, m - 1, d).getDay() }
}

/** 日期 Tab 主行：zh「8月18日」/ en「Aug 18」。 */
export function formatTabDay(date: string, lang: Lang): string {
  const p = parseYmd(date)
  if (!p) return date
  return lang === 'en' ? `${MONTH_EN[p.m - 1]} ${p.d}` : `${p.m}月${p.d}日`
}

/** 日期 Tab 次行（星期）：zh「周四」/ en「Thu」。 */
export function formatTabWeekday(date: string, lang: Lang): string {
  const p = parseYmd(date)
  if (!p) return ''
  return lang === 'en' ? WEEK_EN[p.weekday] : WEEK_ZH[p.weekday]
}

/** 卡片时间列日期：MM/DD（如 08/18）。 */
export function formatMonthDay(date: string): string {
  const p = parseYmd(date)
  if (!p) return date
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${pad(p.m)}/${pad(p.d)}`
}

/** 当前自然日 YYYY-MM-DD（本地时区）。 */
export function todayYmd(): string {
  const n = new Date()
  const pad = (x: number) => String(x).padStart(2, '0')
  return `${n.getFullYear()}-${pad(n.getMonth() + 1)}-${pad(n.getDate())}`
}

/** 默认选中日期：含当前自然日则选当天，否则选首个可用。 */
export function pickDefaultDate(dates: string[], today: string = todayYmd()): string {
  if (!dates.length) return ''
  return dates.includes(today) ? today : dates[0]
}
