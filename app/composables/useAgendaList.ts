/**
 * useAgendaList —— 活动议程列表管理（移动 US-079）加载、门控与删除状态。
 *
 * 拉取【当前活动负责人视图】(getManagedActivity 用于门控 + 活动上下文)
 *   + 【当前活动议程列表】(getMyActivityAgendas)
 *   + 【议程分类库】(getAgendaCategories，列表/编辑按 categoryId 解析分类名)
 *   + 【当前活动嘉宾】(getMyActivitySpeakers，列表副行解析关联嘉宾名 + 编辑页多选源)。
 *
 * 访问门控（同 US-076/078「绑定即权限」口径）：
 *   isManager = 已登录 + 后端返回管理活动（activity!==null，即被配置为该活动负责人）。
 *   非负责人 → 页面渲染「仅活动负责人可访问」门控态。dev 预览经 setPreviewManager(true)（?preview=1）。
 *
 * 议程恒按 startTime 升序（时间轴），无拖动排序（区别 US-078 嘉宾）。
 * 删除做【乐观更新 + 失败回滚】，不可变返回新数组（不 mutate）；翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import {
  deleteAgenda as deleteAgendaApi,
  getAgendaCategories,
  getManagedActivity,
  getMyActivityAgendas,
  getMyActivitySpeakers,
} from '@/services/activity'
import { useUserStore } from '@/stores/user'
import type { AgendaCategory, ManagedActivity, ManagedAgenda, ManagedSpeaker } from '@/types'

export function useAgendaList() {
  const loading = ref(true)
  const loadError = ref(false)
  const activity = ref<ManagedActivity | null>(null)
  const agendas = ref<ManagedAgenda[]>([])
  const categories = ref<AgendaCategory[]>([])
  const speakers = ref<ManagedSpeaker[]>([])
  /** 当前活动 id（来自页面 query；新增议程接口归属定位用）。 */
  const activityId = ref('')

  /** dev 预览：强制 isManager（不影响真实门控）。 */
  const previewManager = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 访问门控：已登录 + 被配置为活动负责人（后端返回管理活动）。 */
  const isManager = computed(
    () => previewManager.value || (isLoggedIn.value && activity.value !== null),
  )

  /** 已是负责人但名下无议程（区别于未授权门控态）。 */
  const isEmpty = computed(
    () => !loading.value && !loadError.value && agendas.value.length === 0,
  )

  /** 按 startTime 升序排列（不可变返回新数组）。 */
  function sortBuilt(list: ManagedAgenda[]): ManagedAgenda[] {
    return [...list].sort((a, b) => a.startTime.localeCompare(b.startTime))
  }

  async function load(id?: string): Promise<void> {
    if (id) activityId.value = id
    loading.value = true
    loadError.value = false
    try {
      const [act, list, cats, spks] = await Promise.all([
        getManagedActivity(id),
        getMyActivityAgendas(id),
        getAgendaCategories(),
        getMyActivitySpeakers(id),
      ])
      activity.value = act
      agendas.value = sortBuilt(list)
      categories.value = cats
      speakers.value = spks
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * 删除议程（页面侧已二次确认）：乐观移除，失败按原位置回滚。返回是否成功。
   */
  async function removeAgenda(id: string): Promise<boolean> {
    const idx = agendas.value.findIndex((a) => a.id === id)
    if (idx < 0) return false
    const removed = agendas.value[idx]
    agendas.value = agendas.value.filter((a) => a.id !== id)
    try {
      await deleteAgendaApi(id)
      return true
    } catch {
      const restored = agendas.value.slice()
      restored.splice(idx, 0, removed)
      agendas.value = restored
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
    agendas,
    categories,
    speakers,
    activityId,
    isManager,
    isEmpty,
    load,
    removeAgenda,
    setPreviewManager,
  }
}
