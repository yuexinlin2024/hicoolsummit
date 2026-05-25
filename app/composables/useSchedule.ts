/**
 * useSchedule —— 日程列表加载与筛选状态（US-033）。
 *
 * 一次性拉取【全量日程 + 已启用分舞台】（getScheduleList / getStages），管理 loading / error 三态；
 * 日期 Tab 取自全量日程的可见日期（1-3 天，稳定不随分舞台增减跳动），
 * 分舞台单选在【客户端】对当前日期的活动列表过滤（activeStageId='' 表示全部）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 activity.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getScheduleList, getStages } from '@/services/activity'
import { pickDefaultDate } from '@/utils/scheduleDate'
import type { Activity, ScheduleDay, Stage } from '@/types'

export function useSchedule() {
  const loading = ref(true)
  const loadError = ref(false)
  const days = ref<ScheduleDay[]>([])
  const stages = ref<Stage[]>([])
  /** 单选分舞台 id；'' 表示全部分舞台。 */
  const activeStageId = ref('')
  /** 当前选中日期 YYYY-MM-DD。 */
  const activeDate = ref('')

  /** 当前选中日期的当日活动（再按分舞台单选过滤）。 */
  const currentActivities = computed<Activity[]>(() => {
    const day = days.value.find((d) => d.date === activeDate.value)
    if (!day) return []
    return activeStageId.value
      ? day.activities.filter((a) => a.stageId === activeStageId.value)
      : day.activities
  })

  /** 全量无日程（区别于「当前日期+分舞台」过滤后为空）。 */
  const isEmptyAll = computed(
    () => !loading.value && !loadError.value && days.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [d, s] = await Promise.all([getScheduleList(), getStages()])
      days.value = d
      stages.value = s
      // 默认选中日期：含当前自然日选当天，否则首个可用；既有选中失效时重置。
      if (!activeDate.value || !d.some((x) => x.date === activeDate.value)) {
        activeDate.value = pickDefaultDate(d.map((x) => x.date))
      }
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 报名成功后乐观更新：把活动标记为已报名（加入我的日程）。不可变返回新数组。 */
  function markSigned(activityId: string): void {
    days.value = days.value.map((d) => ({
      ...d,
      activities: d.activities.map((a) =>
        a.id === activityId ? { ...a, userSignupStatus: 'signed' as const } : a,
      ),
    }))
  }

  return {
    loading,
    loadError,
    days,
    stages,
    activeStageId,
    activeDate,
    currentActivities,
    isEmptyAll,
    load,
    markSigned,
  }
}
