/**
 * useAudienceCard —— 嘉宾名片详情加载、登录态门控与名片交换状态（US-053）。
 *
 * 复用 useContactCard 体例（拉单条 getCard + 身份字典，loading/loadError 两态），
 * 额外承载【名片交换】语义（AC#3）：
 *   - canExchange：仅嘉宾且已开启「公开我的名片」(visibilityScope='public') 才展示交换名片入口（§US-072）。
 *   - exchangeStatus：未申请/待处理/已同意/已拒绝（驱动按钮态与状态面板）。
 *   - contactVisible：完整联系方式仅在「已同意」后展示（AC#2）。
 * 登录态门控（§3.8.7 / AC#3）：未登录不拉数据（needLogin）；private/disabled 不可查看（blocked）。
 * dev 预览：start 第二参 `?state=` 覆盖名片交换状态（仅预览，真实由后端返回）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 social.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { getCard } from '@/services/social'
import { getIdentityTags } from '@/services/user'
import { useUserStore } from '@/stores/user'
import type { AudienceCard, CardExchangeStatus, IdentityTag } from '@/types'

const EXCHANGE_STATES: CardExchangeStatus[] = ['none', 'pending', 'agreed', 'rejected', 'withdrawn']

export function useAudienceCard() {
  const loading = ref(true)
  const loadError = ref(false)
  const card = ref<AudienceCard | null>(null)
  /** 后台身份字典（§5.1.2）——header 身份标签取双语 label。 */
  const tags = ref<IdentityTag[]>([])
  /** dev 预览：?state= 覆盖名片交换状态（仅预览用，真实由后端返回）。 */
  const previewState = ref<CardExchangeStatus | null>(null)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 未登录态：AC#3「未登录提示先登录」。 */
  const needLogin = computed(() => !isLoggedIn.value)

  /** 对方关闭名片不可查看（已加载且为 private/disabled）。 */
  const blocked = computed(() => {
    const c = card.value
    return !!c && (c.visibilityScope === 'private' || c.visibilityScope === 'disabled')
  })

  /** 当前名片交换状态（预览覆盖 > 卡片字段 > 'none'）。 */
  const exchangeStatus = computed<CardExchangeStatus>(
    () => previewState.value ?? card.value?.exchangeStatus ?? 'none',
  )

  /** 仅嘉宾且已开启「公开我的名片」(visibilityScope='public') 才展示交换名片入口。 */
  const canExchange = computed(() => {
    const c = card.value
    return !!c && c.isGuest && c.visibilityScope === 'public'
  })

  /** 完整联系方式仅在交换同意后展示（AC#2）。 */
  const contactVisible = computed(() => canExchange.value && exchangeStatus.value === 'agreed')

  function toExchangeState(v?: string): CardExchangeStatus | null {
    return v && (EXCHANGE_STATES as string[]).includes(v) ? (v as CardExchangeStatus) : null
  }

  /** 进页：未登录则不拉数据（仅提示登录），已登录则加载名片；preview 覆盖交换状态。 */
  async function start(userId: string, preview?: string): Promise<void> {
    previewState.value = toExchangeState(preview)
    if (needLogin.value) {
      loading.value = false
      return
    }
    await load(userId)
  }

  async function load(userId: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [detail, dict] = await Promise.all([getCard(userId), getIdentityTags()])
      card.value = detail
      tags.value = dict
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 收藏乐观更新（不可变返回新对象）。 */
  function setFavorited(favorited: boolean): void {
    if (card.value) card.value = { ...card.value, favorited }
  }

  /** 名片交换状态乐观更新（清掉预览覆盖，回归真实卡片状态）。 */
  function setExchangeStatus(status: CardExchangeStatus): void {
    previewState.value = null
    if (card.value) card.value = { ...card.value, exchangeStatus: status }
  }

  return {
    loading,
    loadError,
    card,
    tags,
    isLoggedIn,
    needLogin,
    blocked,
    exchangeStatus,
    canExchange,
    contactVisible,
    start,
    load,
    setFavorited,
    setExchangeStatus,
  }
}
