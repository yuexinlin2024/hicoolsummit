/**
 * useMySchedule —— 我的日程加载与按日切换状态（US-034）。
 *
 * 拉取 GET /activity/my-schedule（getMySchedule），返回已报名日程 + 后台显示开关：
 *  - visible：后台『我的日程显示开关』(§3.3.2，默认开启)，false 时页面不可达；
 *  - days：已报名日程（按日聚合），日期 Tab 取自其可见日期；
 *  - 默认选中日期规则同日程列表（含当前自然日选当天，否则首个可用）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 activity.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getMySchedule } from '@/services/activity'
import { pickDefaultDate } from '@/utils/scheduleDate'
import type { Activity, ScheduleDay } from '@/types'

export function useMySchedule() {
  const loading = ref(true)
  const loadError = ref(false)
  /** 后台显示开关（§3.3.2）；缺省/未加载时按开启处理。 */
  const visible = ref(true)
  const days = ref<ScheduleDay[]>([])
  /** 当前选中日期 YYYY-MM-DD。 */
  const activeDate = ref('')

  /** 日期 Tab：已报名日期（稳定来源于全量已报名日程）。 */
  const dates = computed<string[]>(() => days.value.map((d) => d.date))

  /** 当前选中日期的已报名活动（按开始时间升序）。 */
  const currentActivities = computed<Activity[]>(() => {
    const day = days.value.find((d) => d.date === activeDate.value)
    if (!day) return []
    return day.activities.slice().sort((a, b) => a.startTime.localeCompare(b.startTime))
  })

  /** 开关开启但无任何已报名活动（区别于关闭态/错误态）。 */
  const isEmptyAll = computed(
    () => !loading.value && !loadError.value && visible.value && days.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const res = await getMySchedule()
      visible.value = res.visible
      days.value = res.days
      // 默认选中日期：含当前自然日选当天，否则首个可用；既有选中失效时重置。
      if (!activeDate.value || !res.days.some((x) => x.date === activeDate.value)) {
        activeDate.value = pickDefaultDate(dates.value)
      }
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  return {
    loading,
    loadError,
    visible,
    days,
    dates,
    activeDate,
    currentActivities,
    isEmptyAll,
    load,
  }
}
