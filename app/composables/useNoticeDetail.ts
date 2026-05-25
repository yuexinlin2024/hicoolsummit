/**
 * useNoticeDetail —— 通知详情加载状态（US-057）。
 *
 * 拉单条 getNoticeDetail(id)，loading/loadError 两态（详情为单对象，无「全量空」，记录不存在用 !record 空态）。
 * 进详情即视为已读（AC#2「点击进详情更新已读」）——已读由列表 markRead 乐观置（keep-alive 返回保留）；
 * 详情自身只读展示，不再额外写已读。翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 */
import { ref } from 'vue'
import { getNoticeDetail } from '@/services/notice'
import type { Notice } from '@/types'

export function useNoticeDetail() {
  const loading = ref(true)
  const loadError = ref(false)
  const notice = ref<Notice | null>(null)

  async function load(id: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      notice.value = await getNoticeDetail(id)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  return {
    loading,
    loadError,
    notice,
    load,
  }
}
