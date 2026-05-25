/**
 * useMyTickets —— 我的门票加载与多票切换（US-041）。
 * 拉取 GET /ticket/my（getMyTickets）：多票【按实例逐张展示，不以票种去重】；
 * currentIndex 切换查看；翻 VITE_USE_MOCK=false 即接真后端，service / 页面签名不变（mock 见 ticket.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getMyTickets } from '@/services/ticket'
import type { TicketInstance } from '@/types'

export function useMyTickets() {
  const loading = ref(true)
  const loadError = ref(false)
  /** 全部门票实例（逐张，不去重）。 */
  const tickets = ref<TicketInstance[]>([])
  /** 当前切换查看的实例下标。 */
  const currentIndex = ref(0)

  const current = computed<TicketInstance | null>(
    () => tickets.value[currentIndex.value] ?? null,
  )

  /** 已加载但无任何门票（区别于加载 / 错误态）。 */
  const isEmpty = computed(
    () => !loading.value && !loadError.value && tickets.value.length === 0,
  )

  function select(index: number): void {
    if (index >= 0 && index < tickets.value.length) currentIndex.value = index
  }

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const list = await getMyTickets()
      tickets.value = list
      // 重新加载后既有下标越界则归位首张。
      if (currentIndex.value >= list.length) currentIndex.value = 0
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  return { loading, loadError, tickets, currentIndex, current, isEmpty, select, load }
}
