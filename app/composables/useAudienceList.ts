/**
 * useAudienceList —— 峰会观众列表加载与筛选状态（US-051）。
 *
 * 一次性拉取【全量可联系名片】(getAudienceList) 与【后台身份字典】(getIdentityTags)，管理 loading/error 三态。
 * 客户端做：身份单选过滤 + 关键词搜索(姓名/公司/职务，跨 zh+en) + 名片可见范围登录态门控
 *   —— 与 useSchedule 同构(加载全量、客户端过滤)，且匹配原型 audience-list.html 的本地筛选行为。
 * §3.8.7：visibilityScope='signed_only'（仅报名可见）仅对【已登录峰会注册用户】进入列表；
 *   'private'/'disabled' 由服务端排除（mock 的 audienceListMock 已不返回，此处再做兜底）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 social.mock.ts / user.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { getAudienceList } from '@/services/social'
import { getIdentityTags } from '@/services/user'
import { useUserStore } from '@/stores/user'
import type { AudienceCard, IdentityTag, IdentityTagCode } from '@/types'

/** 「全部」筛选哨兵值（区别于具体身份编码）。 */
export const ALL_TAG = 'all'

export function useAudienceList() {
  const loading = ref(true)
  const loadError = ref(false)
  const cards = ref<AudienceCard[]>([])
  const tags = ref<IdentityTag[]>([])
  /** 关键词搜索（姓名/公司/职务）。 */
  const keyword = ref('')
  /** 身份单选；ALL_TAG 表示全部。 */
  const activeTag = ref<string>(ALL_TAG)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 登录门控后的基础列表：未登录隐藏「仅报名可见」对象（§3.8.7）。 */
  const visibleCards = computed<AudienceCard[]>(() =>
    isLoggedIn.value
      ? cards.value
      : cards.value.filter((c) => c.visibilityScope !== 'signed_only'),
  )

  /** 身份 + 关键词过滤后的展示列表。 */
  const filteredCards = computed<AudienceCard[]>(() => {
    let list = visibleCards.value
    if (activeTag.value !== ALL_TAG) {
      list = list.filter((c) => c.identityTags.includes(activeTag.value as IdentityTagCode))
    }
    const kw = keyword.value.trim().toLowerCase()
    if (kw) {
      list = list.filter((c) =>
        [c.name, c.company.zh, c.company.en, c.title.zh, c.title.en].some((s) =>
          s?.toLowerCase().includes(kw),
        ),
      )
    }
    return list
  })

  /** 全量无可联系对象（区别于「身份/关键词」过滤后为空）。 */
  const isEmptyAll = computed(
    () => !loading.value && !loadError.value && visibleCards.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [list, dict] = await Promise.all([getAudienceList(), getIdentityTags()])
      cards.value = list
      tags.value = dict
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 收藏乐观更新（不可变返回新数组）。 */
  function setFavorited(userId: string, favorited: boolean): void {
    cards.value = cards.value.map((c) => (c.userId === userId ? { ...c, favorited } : c))
  }

  return {
    loading,
    loadError,
    cards,
    tags,
    keyword,
    activeTag,
    visibleCards,
    filteredCards,
    isEmptyAll,
    load,
    setFavorited,
  }
}
