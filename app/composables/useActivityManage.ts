/**
 * useActivityManage —— 活动管理首页（移动）加载与「活动是否开启」开关状态（US-076）。
 *
 * 拉取【当前用户负责的活动】(getManagedActivity)，含管理可见数据概览（浏览量/报名数/嘉宾数/议程数）。
 *
 * 访问门控（AC#2「入口仅对被配置为活动负责人的用户显示」）：
 *   isManager = 已登录 + 后端返回管理活动（activity!==null，即被配置为该活动负责人；
 *               userStore 现仅 token 无角色，见 US-012/US-104）。
 *   非负责人 → 页面渲染「仅活动负责人可访问」门控态，不展示管理内容。
 *   dev 预览可经 setPreviewManager(true)（?preview=1）强制显示管理分支，与 US-062 的 ?preview=1 同口径。
 *
 * 「活动是否开启」开关做【乐观更新 + 失败回滚】，不可变返回新对象（不 mutate）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 activity.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { getManagedActivity, toggleManagedActivityOpen } from '@/services/activity'
import { useUserStore } from '@/stores/user'
import type { ManagedActivity } from '@/types'

export function useActivityManage() {
  const loading = ref(true)
  const loadError = ref(false)
  const activity = ref<ManagedActivity | null>(null)

  /** dev 预览：强制 isManager（不影响真实门控）。 */
  const previewManager = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 访问门控：已登录 + 被配置为活动负责人（后端返回管理活动）。 */
  const isManager = computed(
    () => previewManager.value || (isLoggedIn.value && activity.value !== null),
  )

  async function load(id?: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      activity.value = await getManagedActivity(id)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * 切换「活动是否开启」（报名开关）：乐观更新后调服务、按回传校正；失败回滚。
   * 返回最终开启状态（无活动/失败返回 null）。
   */
  async function toggleOpen(): Promise<boolean | null> {
    const cur = activity.value
    if (!cur) return null
    const prev = cur.signupEnabled
    const next = !prev
    activity.value = { ...cur, signupEnabled: next }
    try {
      const res = await toggleManagedActivityOpen(cur.id, next)
      activity.value = activity.value ? { ...activity.value, signupEnabled: res.open } : null
      return res.open
    } catch {
      activity.value = activity.value ? { ...activity.value, signupEnabled: prev } : null
      return null
    }
  }

  function setPreviewManager(on: boolean): void {
    previewManager.value = on
  }

  return {
    loading,
    loadError,
    activity,
    isManager,
    load,
    toggleOpen,
    setPreviewManager,
  }
}
