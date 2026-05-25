/**
 * useNoticeList —— 通知列表加载状态（US-057）。
 *
 * 拉取 getNoticeList()，按 createdAt【倒序】排列（AC#2「按时间倒序」），管理 loading/loadError/isEmptyAll 三态。
 * 已读：进详情前本地乐观置 read=true（真实已读写回走 US-101/US-055 后端）；列表 keep-alive 故返回时保留。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 notice.mock.ts）。
 * 通知列表无搜索/分类（原型即一条扁平「最近通知」列表），故不做客户端过滤。
 */
import { computed, ref } from 'vue'
import { getNoticeList } from '@/services/notice'
import type { Notice } from '@/types'

export function useNoticeList() {
  const loading = ref(true)
  const loadError = ref(false)
  const notices = ref<Notice[]>([])

  /** 按 createdAt 倒序（字符串字典序 = 时序）。 */
  const sortedNotices = computed<Notice[]>(() =>
    notices.value.slice().sort((a, b) => (a.createdAt < b.createdAt ? 1 : a.createdAt > b.createdAt ? -1 : 0)),
  )

  /** 全量无通知（区别于过滤后空）。 */
  const isEmptyAll = computed(
    () => !loading.value && !loadError.value && notices.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      notices.value = await getNoticeList()
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 进详情时本地乐观置已读（不可变更新；真实已读写回走后端）。 */
  function markRead(id: string): void {
    notices.value = notices.value.map((n) => (n.id === id ? { ...n, read: true } : n))
  }

  return {
    loading,
    loadError,
    notices,
    sortedNotices,
    isEmptyAll,
    load,
    markRead,
  }
}
