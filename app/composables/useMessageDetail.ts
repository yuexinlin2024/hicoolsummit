/**
 * useMessageDetail —— 联系记录详情加载与名片申请处理（US-056）。
 *
 * 拉单条 getMessageDetail(id) + 身份字典 getIdentityTags，loading/loadError 两态（详情无「全量空」）。
 * 名片申请（category='card_request'）承载交换名片申请处理（AC#2）：
 *   - isCardRequest：是否为交换名片申请记录（驱动「处理进度」时间轴与「同意/拒绝」操作）。
 *   - exchangeStatus：none/pending/agreed/rejected（驱动 record 状态徽标与时间轴态）。
 *   - canProcess：仅 card_request 且待处理（pending）时可同意/拒绝。
 * 同意/拒绝后乐观更新（setExchangeStatus，不可变），并由页面 uni.$emit 通知列表同步。
 * 留言记录（guest/audience）仅展示信息（AC#3 本期不支持会话式回复），无处理操作。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 social.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getMessageDetail } from '@/services/social'
import { getIdentityTags } from '@/services/user'
import type { CardExchangeStatus, IdentityTag, MessageRecord } from '@/types'

function nowStr(): string {
  const d = new Date()
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

export function useMessageDetail() {
  const loading = ref(true)
  const loadError = ref(false)
  const record = ref<MessageRecord | null>(null)
  const tags = ref<IdentityTag[]>([])

  const isCardRequest = computed(() => record.value?.category === 'card_request')

  const exchangeStatus = computed<CardExchangeStatus>(
    () => record.value?.exchangeStatus ?? 'none',
  )

  /** 仅 card_request 且待处理可同意/拒绝。 */
  const canProcess = computed(() => isCardRequest.value && exchangeStatus.value === 'pending')

  async function load(id: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [detail, dict] = await Promise.all([getMessageDetail(id), getIdentityTags()])
      record.value = detail
      tags.value = dict
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 同意/拒绝后乐观更新（不可变；补处理时间，回归已处理态）。 */
  function setExchangeStatus(status: CardExchangeStatus): void {
    const r = record.value
    if (!r) return
    record.value = {
      ...r,
      exchangeStatus: status,
      status: status === 'agreed' ? 'done' : 'closed',
      resolvedAt: r.resolvedAt ?? nowStr(),
    }
  }

  return {
    loading,
    loadError,
    record,
    tags,
    isCardRequest,
    exchangeStatus,
    canProcess,
    load,
    setExchangeStatus,
  }
}
