/**
 * 场馆导览页（US-069 venue-nav.html）状态 composable。
 *
 * 一次拉 getVenueConfig（馆区地图 + 馆内外餐饮 + 周边酒店 + 展馆服务），loading/loadError/isEmpty 三态。
 * 维护：主 Tab、搜索关键词与命中标记集合、每张地图各自的图例筛选（单选/再点取消）、餐饮馆内外切换。
 *
 * 标记显隐规则（1:1 venue-nav.html）：
 *  - 默认无筛选无搜索 → 地图只显底图，不显任何标记（markers opacity:0）。
 *  - 点图例 → 该图只显该类标记（parking 同时含 parking-ug），并退出搜索态。
 *  - 搜索命中 → 跨所有地图高亮命中标记、清各图图例激活态、滚动到首个命中所在地图。
 *  - 搜索无命中 → 不显任何标记 + Toast「未搜索到内容」（Toast 在页面侧触发）。
 */
import { reactive, ref, computed } from 'vue'
import { getVenueConfig } from '@/services/venue'
import { VENUE_SEARCH_ALIAS } from '@/data/venue'
import type { VenueConfig, VenueMap, VenueMarker, VenueDining } from '@/types'

export type VenueTab = 'nav' | 'dining' | 'hotel' | 'svc'
export type DiningGroup = 'inside' | 'outside'

export function useVenueNav() {
  const loading = ref(true)
  const loadError = ref(false)
  const config = ref<VenueConfig | null>(null)

  const activeTab = ref<VenueTab>('nav')
  const keyword = ref('')
  const diningGroup = ref<DiningGroup>('inside')
  /** 每张地图各自的激活筛选（单选；null=未筛选）。 */
  const activeFilters = reactive<Record<string, string | null>>({})
  /** 搜索命中的标记 type 集合（跨所有地图）。 */
  const matchedTypes = ref<string[]>([])

  const maps = computed<VenueMap[]>(() => config.value?.maps ?? [])
  const hotels = computed(() => config.value?.hotels ?? [])
  const services = computed(() => config.value?.services ?? [])
  const isEmpty = computed(() => maps.value.length === 0)

  /** 搜索是否生效：关键词非空且有命中。 */
  const searchActive = computed(
    () => keyword.value.trim().length > 0 && matchedTypes.value.length > 0,
  )

  /** 取指定馆内/馆外的餐饮列表。 */
  function diningOf(group: DiningGroup): VenueDining[] {
    return (config.value?.dining ?? []).filter((d) => d.group === group)
  }

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      config.value = await getVenueConfig()
    } catch {
      loadError.value = true
      config.value = null
    } finally {
      loading.value = false
    }
  }

  /**
   * 重新计算搜索命中：别名词典（双向 substring）∪ 标记标签/type 文本匹配。
   * 命中后清空各图图例激活态（搜索接管显隐）。无关键词则清空命中集。
   */
  function searchMarkers(): void {
    const kw = keyword.value.trim().toLowerCase()
    if (!kw) {
      matchedTypes.value = []
      return
    }
    const set = new Set<string>()
    for (const alias in VENUE_SEARCH_ALIAS) {
      const a = alias.toLowerCase()
      if (a.indexOf(kw) !== -1 || kw.indexOf(a) !== -1) {
        VENUE_SEARCH_ALIAS[alias].forEach((t) => set.add(t))
      }
    }
    maps.value.forEach((m) => {
      m.markers.forEach((mk) => {
        const labelText = mk.label ? `${mk.label.zh}${mk.label.en ?? ''}`.toLowerCase() : ''
        if (labelText.indexOf(kw) !== -1 || mk.type.toLowerCase().indexOf(kw) !== -1) {
          set.add(mk.type)
        }
      })
    })
    matchedTypes.value = [...set]
    if (matchedTypes.value.length > 0) {
      for (const k in activeFilters) activeFilters[k] = null
    }
  }

  function clearSearch(): void {
    keyword.value = ''
    matchedTypes.value = []
  }

  /** 切换某张地图的图例筛选（单选，再点取消）；切筛选先退出搜索态。 */
  function toggleFilter(mapId: string, filter: string): void {
    if (keyword.value) clearSearch()
    activeFilters[mapId] = activeFilters[mapId] === filter ? null : filter
  }

  function isLegendActive(mapId: string, filter: string): boolean {
    return !searchActive.value && activeFilters[mapId] === filter
  }

  /** 标记是否显示（原型里 visible 与 highlight 恒同时，故单一布尔）。 */
  function markerShown(mapId: string, marker: VenueMarker): boolean {
    if (searchActive.value) return matchedTypes.value.indexOf(marker.type) !== -1
    const f = activeFilters[mapId]
    if (!f) return false
    const types = f === 'parking' ? ['parking', 'parking-ug'] : [f]
    return types.indexOf(marker.type) !== -1
  }

  /** 首个命中标记所在地图 id（搜索后滚动定位用）。 */
  const firstMatchedMapId = computed<string | null>(() => {
    if (!searchActive.value) return null
    for (const m of maps.value) {
      if (m.markers.some((mk) => matchedTypes.value.indexOf(mk.type) !== -1)) return m.id
    }
    return null
  })

  return {
    loading,
    loadError,
    config,
    isEmpty,
    activeTab,
    keyword,
    diningGroup,
    maps,
    hotels,
    services,
    searchActive,
    firstMatchedMapId,
    diningOf,
    load,
    searchMarkers,
    clearSearch,
    toggleFilter,
    isLegendActive,
    markerShown,
  }
}
