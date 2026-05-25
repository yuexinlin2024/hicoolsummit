/**
 * useActivityDetail —— 活动详情加载与「报名观众」搜索状态（US-035）。
 *
 * 拉取 getActivityDetail(id)（进入即由后端累计 PV，前台不展示），管理 loading / error 三态；
 * 报名观众搜索（姓名/公司）在【客户端】对 audiences 过滤；报名成功乐观更新 userSignupStatus。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 activity.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getActivityDetail } from '@/services/activity'
import { pickText } from '@/utils/lang'
import type { ActivityDetail, AudienceLite, Lang } from '@/types'

export function useActivityDetail() {
  const loading = ref(true)
  const loadError = ref(false)
  const detail = ref<ActivityDetail | null>(null)
  /** 报名观众搜索关键词（姓名/公司）。 */
  const audienceKeyword = ref('')

  /** 报名观众按关键词过滤（姓名/公司，大小写不敏感）；空关键词＝全部。 */
  function filteredAudiences(lang: Lang): AudienceLite[] {
    const list = detail.value?.audiences ?? []
    const kw = audienceKeyword.value.trim().toLowerCase()
    if (!kw) return list
    return list.filter((a) => {
      const name = a.name.toLowerCase()
      const company = pickText(a.company, lang).toLowerCase()
      return name.includes(kw) || company.includes(kw)
    })
  }

  /** 报名观众总数（用于 Tab 角标，不随搜索变化）。 */
  const audienceTotal = computed(() => detail.value?.audiences.length ?? 0)

  async function load(id: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      detail.value = await getActivityDetail(id)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 报名成功后乐观更新：把当前用户报名状态标记为已报名（加入我的日程）。不可变返回新对象。 */
  function markSigned(): void {
    if (!detail.value) return
    detail.value = { ...detail.value, userSignupStatus: 'signed' }
  }

  return {
    loading,
    loadError,
    detail,
    audienceKeyword,
    audienceTotal,
    filteredAudiences,
    load,
    markSigned,
  }
}
