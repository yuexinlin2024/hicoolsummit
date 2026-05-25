/**
 * useExhibitorManage —— 展商活动管理页（移动）加载与启停/删除状态（US-062）。
 *
 * 拉取【当前展商主体名下全部现场活动】(getMyExhibitorActivities，含 待审核/已开启/已关闭/审核驳回 全状态) +
 *   【当前用户绑定的展商主体】(getMyExhibitor) 用于访问门控。
 *
 * 访问门控（AC#2「入口仅对已绑定展商主体 + 展商权限用户显示」）：
 *   bound = 已登录 + 已绑定展商主体（getMyExhibitor!==null，即具展商权限；userStore 现仅 token 无角色，见 US-012/US-104）。
 *   未绑定 → 页面渲染「仅展商账号可访问」态，不展示活动列表。
 *   dev 预览可经 setPreviewBound(true)（?preview=1）强制 bound 以验证管理分支，与 US-060 的 ?manage=1 同口径。
 *
 * 启停/删除均做【乐观更新 + 失败回滚】，不可变返回新数组（不 mutate）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 exhibitor.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import {
  deleteMyExhibitorActivity,
  getMyExhibitor,
  getMyExhibitorActivities,
  toggleMyExhibitorActivity,
} from '@/services/exhibitor'
import { useUserStore } from '@/stores/user'
import type { ExhibitorActivity, ExhibitorDetail } from '@/types'

export function useExhibitorManage() {
  const loading = ref(true)
  const loadError = ref(false)
  const myExhibitor = ref<ExhibitorDetail | null>(null)
  const activities = ref<ExhibitorActivity[]>([])

  /** dev 预览：强制 bound（不影响真实门控）。 */
  const previewBound = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 访问门控：已登录 + 已绑定展商主体（§5.2 展商权限）。 */
  const bound = computed(
    () => previewBound.value || (isLoggedIn.value && myExhibitor.value !== null),
  )

  /** 已绑定但名下无活动（区别于未绑定的门控态）。 */
  const isEmpty = computed(
    () => !loading.value && !loadError.value && activities.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [mine, acts] = await Promise.all([
        getMyExhibitor(),
        getMyExhibitorActivities(),
      ])
      myExhibitor.value = mine
      activities.value = acts
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * 启停（open ↔ closed）：仅对已通过审核的活动有效。
   * 乐观更新后调服务、按回传校正；失败回滚。返回更新后状态（无效/失败返回 null）。
   */
  async function toggleActivity(id: string): Promise<'open' | 'closed' | null> {
    const cur = activities.value.find((a) => a.id === id)
    if (!cur || (cur.status !== 'open' && cur.status !== 'closed')) return null
    const prev = cur.status
    const next: 'open' | 'closed' = prev === 'open' ? 'closed' : 'open'
    activities.value = activities.value.map((a) => (a.id === id ? { ...a, status: next } : a))
    try {
      const res = await toggleMyExhibitorActivity(id, next === 'open')
      activities.value = activities.value.map((a) =>
        a.id === id ? { ...a, status: res.status } : a,
      )
      return res.status
    } catch {
      activities.value = activities.value.map((a) => (a.id === id ? { ...a, status: prev } : a))
      return null
    }
  }

  /**
   * 删除（仅 pending/rejected 调用）：乐观移除，失败按原位置回滚。
   */
  async function deleteActivity(id: string): Promise<boolean> {
    const idx = activities.value.findIndex((a) => a.id === id)
    if (idx < 0) return false
    const removed = activities.value[idx]
    activities.value = activities.value.filter((a) => a.id !== id)
    try {
      await deleteMyExhibitorActivity(id)
      return true
    } catch {
      const restored = activities.value.slice()
      restored.splice(idx, 0, removed)
      activities.value = restored
      return false
    }
  }

  function setPreviewBound(on: boolean): void {
    previewBound.value = on
  }

  return {
    loading,
    loadError,
    myExhibitor,
    activities,
    bound,
    isEmpty,
    load,
    toggleActivity,
    deleteActivity,
    setPreviewBound,
  }
}
