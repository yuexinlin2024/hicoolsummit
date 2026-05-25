/**
 * useContactCard —— 联系人名片详情加载与登录态门控（US-052）。
 *
 * 拉取单张名片(getCard)，管理 loading/loadError 两态（详情为单对象，无「全量空」）。
 * 登录态门控（§3.8.7 / AC#3「未登录提示先登录」「对方关闭名片不可查看」）：
 *   - 未登录：不拉取数据，页面渲染「请先登录」态（needLogin）。
 *   - 'private'/'disabled'：对方已关闭名片，不可查看（blocked）。
 *   - 'signed_only'：仅登录可见；未登录已被 needLogin 拦截，登录后可查看。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 social.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { getCard } from '@/services/social'
import { getIdentityTags } from '@/services/user'
import { useUserStore } from '@/stores/user'
import type { AudienceCard, IdentityTag } from '@/types'

export function useContactCard() {
  const loading = ref(true)
  const loadError = ref(false)
  const card = ref<AudienceCard | null>(null)
  /** 后台身份字典（§5.1.2）——header 身份标签取双语 label。 */
  const tags = ref<IdentityTag[]>([])

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 未登录态：AC#3「未登录提示先登录」。 */
  const needLogin = computed(() => !isLoggedIn.value)

  /** 对方关闭名片不可查看（已加载且为 private/disabled）。 */
  const blocked = computed(() => {
    const c = card.value
    return !!c && (c.visibilityScope === 'private' || c.visibilityScope === 'disabled')
  })

  /** 进页：未登录则不拉数据（仅提示登录），已登录则加载名片。 */
  async function start(userId: string): Promise<void> {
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

  return {
    loading,
    loadError,
    card,
    tags,
    isLoggedIn,
    needLogin,
    blocked,
    start,
    load,
    setFavorited,
  }
}
