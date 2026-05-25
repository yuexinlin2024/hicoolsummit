/**
 * useExhibitorDetail —— 展商详情加载与可访问性门控（US-061）。
 *
 * 拉取单个展商详情(getExhibitorDetail)，管理 loading/loadError 两态（详情为单对象，无「全量空」）。
 * 可访问性门控（AC#3「仅审核通过 + 发布开启可访问」）：
 *   blocked = 已加载且（审核未通过 OR 未发布）→ 页面渲染「不可访问」态，不展示展商内容。
 *   真后端对不可访问展商应直接拦截，本前台门控为防御性二次校验（对真后端幂等无害）。
 * hasActivities：无现场活动则前台隐藏「现场活动」Tab（AC#2）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 exhibitor.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getExhibitorDetail } from '@/services/exhibitor'
import type { ExhibitorDetail } from '@/types'

export function useExhibitorDetail() {
  const loading = ref(true)
  const loadError = ref(false)
  const detail = ref<ExhibitorDetail | null>(null)

  /** 不可访问：已加载且（审核未通过 OR 未发布）。 */
  const blocked = computed(() => {
    const d = detail.value
    return !!d && (d.auditStatus !== 'approved' || !d.publishStatus)
  })

  /** 是否有现场活动（决定「现场活动」Tab 是否渲染）。 */
  const hasActivities = computed(() => (detail.value?.activities?.length ?? 0) > 0)

  async function load(id: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      detail.value = await getExhibitorDetail(id)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 收藏态乐观更新（不可变返回新对象）。 */
  function setFollowed(isFollowed: boolean): void {
    if (detail.value) detail.value = { ...detail.value, isFollowed }
  }

  return {
    loading,
    loadError,
    detail,
    blocked,
    hasActivities,
    load,
    setFollowed,
  }
}
