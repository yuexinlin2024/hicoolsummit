/**
 * useSpeakerList —— 活动嘉宾列表管理（移动 US-078）加载、门控、删除与拖动排序状态。
 *
 * 拉取【当前活动负责人视图】(getManagedActivity 用于门控 + 活动上下文) + 【当前活动嘉宾列表】(getMyActivitySpeakers)。
 *
 * 访问门控（同 US-076/062「绑定即权限」口径）：
 *   isManager = 已登录 + 后端返回管理活动（activity!==null，即被配置为该活动负责人；userStore 现仅 token 无角色，见 US-012/US-104）。
 *   非负责人 → 页面渲染「仅活动负责人可访问」门控态，不展示嘉宾列表。
 *   dev 预览经 setPreviewManager(true)（?preview=1）强制管理分支。
 *
 * 删除 / 拖动排序均做【乐观更新 + 失败回滚】，不可变返回新数组（不 mutate）。
 * 列表恒按 sortWeight 升序展示；翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 activity.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import {
  deleteSpeaker as deleteSpeakerApi,
  getManagedActivity,
  getMyActivitySpeakers,
  reorderSpeakers,
} from '@/services/activity'
import { useUserStore } from '@/stores/user'
import type { ManagedActivity, ManagedSpeaker } from '@/types'

export function useSpeakerList() {
  const loading = ref(true)
  const loadError = ref(false)
  const activity = ref<ManagedActivity | null>(null)
  const speakers = ref<ManagedSpeaker[]>([])
  /** 当前活动 id（来自页面 query；新增/排序接口归属定位用）。 */
  const activityId = ref('')

  /** dev 预览：强制 isManager（不影响真实门控）。 */
  const previewManager = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 访问门控：已登录 + 被配置为活动负责人（后端返回管理活动）。 */
  const isManager = computed(
    () => previewManager.value || (isLoggedIn.value && activity.value !== null),
  )

  /** 已是负责人但名下无嘉宾（区别于未授权门控态）。 */
  const isEmpty = computed(
    () => !loading.value && !loadError.value && speakers.value.length === 0,
  )

  /** 按 sortWeight 升序排列（不可变返回新数组）。 */
  function sortBuilt(list: ManagedSpeaker[]): ManagedSpeaker[] {
    return [...list].sort((a, b) => a.sortWeight - b.sortWeight)
  }

  async function load(id?: string): Promise<void> {
    if (id) activityId.value = id
    loading.value = true
    loadError.value = false
    try {
      const [act, list] = await Promise.all([
        getManagedActivity(id),
        getMyActivitySpeakers(id),
      ])
      activity.value = act
      speakers.value = sortBuilt(list)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * 删除嘉宾（页面侧已二次确认）：乐观移除，失败按原位置回滚。返回是否成功。
   */
  async function removeSpeaker(id: string): Promise<boolean> {
    const idx = speakers.value.findIndex((s) => s.id === id)
    if (idx < 0) return false
    const removed = speakers.value[idx]
    speakers.value = speakers.value.filter((s) => s.id !== id)
    try {
      await deleteSpeakerApi(id)
      return true
    } catch {
      const restored = speakers.value.slice()
      restored.splice(idx, 0, removed)
      speakers.value = restored
      return false
    }
  }

  /**
   * 拖动过程中的即时换位（不可变）：把 from 处元素移动到 to 处。仅更新视图顺序，不持久化。
   */
  function moveSpeaker(from: number, to: number): void {
    const n = speakers.value.length
    if (from < 0 || to < 0 || from >= n || to >= n || from === to) return
    const next = speakers.value.slice()
    const [moved] = next.splice(from, 1)
    next.splice(to, 0, moved)
    speakers.value = next
  }

  /**
   * 拖动结束后持久化新顺序：按当前顺序重排 sortWeight（index+1）并落库；失败回滚到拖动前快照。
   * @param prevSnapshot 拖动开始前的列表快照（用于失败回滚）
   * @returns 是否成功
   */
  async function commitOrder(prevSnapshot: ManagedSpeaker[]): Promise<boolean> {
    const orderedIds = speakers.value.map((s) => s.id)
    // 乐观重排权重（数字越小越靠前）。
    speakers.value = speakers.value.map((s, i) => ({ ...s, sortWeight: i + 1 }))
    try {
      await reorderSpeakers(activityId.value, orderedIds)
      return true
    } catch {
      speakers.value = prevSnapshot.slice()
      return false
    }
  }

  function setPreviewManager(on: boolean): void {
    previewManager.value = on
  }

  return {
    loading,
    loadError,
    activity,
    speakers,
    activityId,
    isManager,
    isEmpty,
    load,
    removeSpeaker,
    moveSpeaker,
    commitOrder,
    setPreviewManager,
  }
}
