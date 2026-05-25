/**
 * useCooperationEntries —— 峰会合作入口页数据（US-065）。
 * 一次拉取合作入口配置（getCooperationEntries：后台已按 显隐/排序 过滤 + 升序，G1），
 * 管理 loading / loadError / isEmpty 三态。
 * 翻 VITE_USE_MOCK=false 即接真后端，service / 页面签名不变（mock 见 cooperation.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getCooperationEntries } from '@/services/cooperation'
import type { CooperationEntry } from '@/types'

export function useCooperationEntries() {
  const loading = ref(true)
  const loadError = ref(false)
  const entries = ref<CooperationEntry[]>([])

  /** 加载完成但无可见入口（演示 EmptyState）。 */
  const isEmpty = computed(
    () => !loading.value && !loadError.value && entries.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      entries.value = await getCooperationEntries()
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  return { loading, loadError, entries, isEmpty, load }
}
