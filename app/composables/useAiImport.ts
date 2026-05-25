/**
 * useAiImport —— AI 智能导入（移动 US-080）门控、分类库与 识别/导入 草稿状态。
 *
 * 拉取【当前活动负责人视图】(getManagedActivity 用于门控 + 活动上下文)
 *   + 【议程分类库】(getAgendaCategories，议程初稿「类型」下拉的选项集合，库中单选)。
 *
 * 访问门控（同 US-076/078/079「绑定即权限」口径）：
 *   isManager = 已登录 + 后端返回管理活动（activity!==null，即被配置为该活动负责人）。
 *   非负责人 → 页面渲染「仅活动负责人可访问」门控态。dev 预览经 setPreviewManager(true)（?preview=1）。
 *
 * 识别/导入：
 *   analyze(fileName) → analyzeImportDoc，把识别结果写入 speakers/agendas【草稿】(逐字段可编辑)。
 *   removeSpeaker/removeAgenda → 不可变移除草稿行（校对态逐项删除，AC#3）。
 *   confirm() → confirmImport（落库：嘉宾按联系方式建账号、议程待补分类/关联嘉宾/排序）。
 *
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import {
  analyzeImportDoc,
  confirmImport,
  getAgendaCategories,
  getManagedActivity,
} from '@/services/activity'
import { useUserStore } from '@/stores/user'
import type {
  AgendaCategory,
  ImportAgendaDraft,
  ImportConfirmResult,
  ImportSpeakerDraft,
  ManagedActivity,
} from '@/types'

export function useAiImport() {
  const loading = ref(true)
  const loadError = ref(false)
  const activity = ref<ManagedActivity | null>(null)
  const categories = ref<AgendaCategory[]>([])
  /** 当前活动 id（来自页面 query；分析/导入归属定位用）。 */
  const activityId = ref('')

  /** 识别草稿（人工校对态，逐字段可编辑、逐项可删除）。 */
  const speakers = ref<ImportSpeakerDraft[]>([])
  const agendas = ref<ImportAgendaDraft[]>([])

  /** dev 预览：强制 isManager（不影响真实门控）。 */
  const previewManager = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 访问门控：已登录 + 被配置为活动负责人（后端返回管理活动）。 */
  const isManager = computed(
    () => previewManager.value || (isLoggedIn.value && activity.value !== null),
  )

  /** 加载门控视图 + 议程分类库（一次 Promise.all）。 */
  async function load(id?: string): Promise<void> {
    if (id) activityId.value = id
    loading.value = true
    loadError.value = false
    try {
      const [act, cats] = await Promise.all([getManagedActivity(id), getAgendaCategories()])
      activity.value = act
      categories.value = cats
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * AI 文档分析：把识别结果写入草稿（每次调用覆盖，支持「重新识别」）。返回是否成功。
   */
  async function analyze(fileName: string): Promise<boolean> {
    try {
      const res = await analyzeImportDoc(activityId.value, fileName)
      speakers.value = res.speakers
      agendas.value = res.agendas
      return true
    } catch {
      return false
    }
  }

  /** 删除一条嘉宾草稿（不可变移除）。 */
  function removeSpeaker(key: string): void {
    speakers.value = speakers.value.filter((s) => s.key !== key)
  }

  /** 删除一条议程草稿（不可变移除）。 */
  function removeAgenda(key: string): void {
    agendas.value = agendas.value.filter((a) => a.key !== key)
  }

  /**
   * 确认导入：当前校对后的草稿落库。返回结果或 null（失败）。
   */
  async function confirm(): Promise<ImportConfirmResult | null> {
    try {
      return await confirmImport(activityId.value, {
        speakers: speakers.value.map((s) => ({ ...s })),
        agendas: agendas.value.map((a) => ({ ...a })),
      })
    } catch {
      return null
    }
  }

  function setPreviewManager(on: boolean): void {
    previewManager.value = on
  }

  return {
    loading,
    loadError,
    activity,
    categories,
    activityId,
    speakers,
    agendas,
    isManager,
    load,
    analyze,
    removeSpeaker,
    removeAgenda,
    confirm,
    setPreviewManager,
  }
}
