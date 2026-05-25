/**
 * useExhibitorChannel —— 展商频道页（展商列表 + 展商活动双 Tab）加载与筛选状态（US-060）。
 *
 * 一次性拉取【全量前台展商】(getExhibitorList，仅 审核通过 AND 发布开启) +
 *   【全量已开启展商活动】(getExhibitorActivities，仅 审核通过 AND status=open) +
 *   【当前用户绑定的展商主体】(getMyExhibitor) 用于「管理/发布活动」入口门控。
 * 客户端做：分类单选过滤 + 关键词搜索（跨 zh+en）—— 与 useAudienceList/useSchedule 同构（加载全量、客户端过滤），
 *   匹配原型 exhibitor-list.html 的本地筛选行为。
 *
 * 门控（AC#4）：发布/管理活动入口仅对【已登录 + 已绑定展商主体（即具备展商权限）】用户显示。
 *   userStore 现仅 token 无角色（角色域见 US-012/US-104），故「展商权限」以【已绑定展商主体】(getMyExhibitor!==null) 表达。
 *   dev 预览可经 setPreviewManage(true) 强制展示（仅预览，真实门控不变）。
 *
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 exhibitor.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import {
  getExhibitorActivities,
  getExhibitorList,
  getMyExhibitor,
} from '@/services/exhibitor'
import { useUserStore } from '@/stores/user'
import { EXHIBITOR_ALL } from '@/data/exhibitor'
import type {
  Exhibitor,
  ExhibitorActivity,
  ExhibitorCategory,
  ExhibitorDetail,
} from '@/types'

export type ExhibitorMainTab = 'list' | 'activity'

export function useExhibitorChannel() {
  const loading = ref(true)
  const loadError = ref(false)
  const exhibitors = ref<Exhibitor[]>([])
  const activities = ref<ExhibitorActivity[]>([])
  const myExhibitor = ref<ExhibitorDetail | null>(null)

  /** 顶部双 Tab：展商列表 / 展商活动。 */
  const activeTab = ref<ExhibitorMainTab>('list')
  /** 搜索关键词（两 Tab 共用一个输入框，各自过滤）。 */
  const keyword = ref('')
  /** 分类单选；EXHIBITOR_ALL 表示全部（仅作用于展商列表 Tab）。 */
  const activeCategory = ref<string>(EXHIBITOR_ALL)

  /** dev 预览：强制展示「管理活动」入口（不影响真实门控）。 */
  const previewManage = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 发布/管理活动入口门控：已登录 + 已绑定展商主体（§5.2 展商权限）。 */
  const canManageActivities = computed(
    () => previewManage.value || (isLoggedIn.value && myExhibitor.value !== null),
  )

  /** 展商列表过滤：分类（单选）+ 关键词（名称/简介，跨 zh+en）。 */
  const filteredExhibitors = computed<Exhibitor[]>(() => {
    let list = exhibitors.value
    if (activeCategory.value !== EXHIBITOR_ALL) {
      list = list.filter((e) => e.category === (activeCategory.value as ExhibitorCategory))
    }
    const kw = keyword.value.trim().toLowerCase()
    if (kw) {
      list = list.filter((e) =>
        [e.name.zh, e.name.en, e.intro?.zh, e.intro?.en].some((s) => s?.toLowerCase().includes(kw)),
      )
    }
    return list
  })

  /** 展商活动过滤：关键词（活动标题/展商名，跨 zh+en）；分类筛选不作用于活动 Tab。 */
  const filteredActivities = computed<ExhibitorActivity[]>(() => {
    const kw = keyword.value.trim().toLowerCase()
    if (!kw) return activities.value
    return activities.value.filter((a) =>
      [a.title.zh, a.title.en, a.exhibitorName.zh, a.exhibitorName.en].some((s) =>
        s?.toLowerCase().includes(kw),
      ),
    )
  })

  /** 全量无展商（区别于「分类/关键词」过滤后为空）。 */
  const isEmptyAll = computed(
    () => !loading.value && !loadError.value && exhibitors.value.length === 0,
  )
  /** 全量无展商活动。 */
  const isActivityEmptyAll = computed(
    () => !loading.value && !loadError.value && activities.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [list, acts, mine] = await Promise.all([
        getExhibitorList(),
        getExhibitorActivities(),
        getMyExhibitor(),
      ])
      exhibitors.value = list
      activities.value = acts
      myExhibitor.value = mine
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  function setPreviewManage(on: boolean): void {
    previewManage.value = on
  }

  return {
    loading,
    loadError,
    exhibitors,
    activities,
    myExhibitor,
    activeTab,
    keyword,
    activeCategory,
    canManageActivities,
    filteredExhibitors,
    filteredActivities,
    isEmptyAll,
    isActivityEmptyAll,
    load,
    setPreviewManage,
  }
}
