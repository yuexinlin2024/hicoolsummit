/**
 * useMessageList —— 联系记录列表加载与筛选状态（US-056）。
 *
 * 一次性拉取【联系记录全量】(getMessageList) 与【后台身份字典】(getIdentityTags)，管理 loading/error 三态。
 * 客户端做：分类单选过滤（全部/嘉宾/观众/名片申请，对应 MessageCategory）+ 关键词搜索（姓名/公司/摘要，跨 zh+en）
 *   —— 与 useAudienceList 同构（加载全量、客户端过滤），匹配原型 message-list.html 的本地筛选行为。
 * 已读：进详情前本地乐观置 read=true（真实已读写回走 US-055 后端）；列表 keep-alive 故返回时保留。
 * 名片申请处理结果：detail 同意/拒绝后经 uni.$emit 通知，applyExchangeResult 本地更新对应记录。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 social.mock.ts / user.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getMessageList } from '@/services/social'
import { getIdentityTags } from '@/services/user'
import type { CardExchangeStatus, IdentityTag, MessageCategory, MessageRecord } from '@/types'

/** 「全部」分类哨兵值（区别于具体 MessageCategory）。 */
export const ALL_CATEGORY = 'all'
export type MessageTab = typeof ALL_CATEGORY | MessageCategory

export function useMessageList() {
  const loading = ref(true)
  const loadError = ref(false)
  const records = ref<MessageRecord[]>([])
  const tags = ref<IdentityTag[]>([])
  /** 关键词搜索（姓名/公司/摘要）。 */
  const keyword = ref('')
  /** 分类单选；ALL_CATEGORY 表示全部（用 string 以匹配 Tabs 组件 v-model 类型）。 */
  const activeTab = ref<string>(ALL_CATEGORY)

  /** 分类 + 关键词过滤后的展示列表。 */
  const filteredRecords = computed<MessageRecord[]>(() => {
    let list = records.value
    if (activeTab.value !== ALL_CATEGORY) {
      list = list.filter((r) => r.category === activeTab.value)
    }
    const kw = keyword.value.trim().toLowerCase()
    if (kw) {
      list = list.filter((r) =>
        [r.fromName, r.fromCompany.zh, r.fromCompany.en, r.summary.zh, r.summary.en].some((s) =>
          s?.toLowerCase().includes(kw),
        ),
      )
    }
    return list
  })

  /** 全量无联系记录（区别于「分类/关键词」过滤后为空）。 */
  const isEmptyAll = computed(
    () => !loading.value && !loadError.value && records.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [list, dict] = await Promise.all([getMessageList(), getIdentityTags()])
      records.value = list
      tags.value = dict
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 进详情时本地乐观置已读（不可变更新；真实已读写回走 US-055 后端）。 */
  function markRead(id: string): void {
    records.value = records.value.map((r) => (r.id === id ? { ...r, read: true } : r))
  }

  /** 名片申请处理后更新本地状态（detail 经 uni.$emit 通知；不可变更新）。 */
  function applyExchangeResult(id: string, exchangeStatus: CardExchangeStatus): void {
    records.value = records.value.map((r) =>
      r.id === id
        ? {
            ...r,
            exchangeStatus,
            status: exchangeStatus === 'agreed' ? 'done' : 'closed',
            read: true,
          }
        : r,
    )
  }

  return {
    loading,
    loadError,
    records,
    tags,
    keyword,
    activeTab,
    filteredRecords,
    isEmptyAll,
    load,
    markRead,
    applyExchangeResult,
  }
}
