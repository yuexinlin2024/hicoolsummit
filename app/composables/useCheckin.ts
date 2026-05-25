/**
 * useCheckin —— 活动签到码页（移动）加载与刷新（US-081）。
 *
 * 拉取【当前用户负责的活动】签到码信息（getCheckinInfo），含活动信息 + 签到二维码 + 签到统计。
 *
 * 访问门控（管理子页，自 activity-manage 运营工具进入；同 US-076「绑定即权限」）：
 *   isManager = 已登录 + 后端返回签到码信息（info!==null，即被配置为该活动负责人；
 *               userStore 现仅 token 无角色，见 US-012/US-104）。
 *   非负责人 → 页面渲染「仅活动负责人可访问」门控态。
 *   dev 预览可经 setPreviewManager(true)（?preview=1）强制显示管理分支，与 US-062/076 同口径。
 *
 * 刷新（手动「刷新数据」/ 30 秒自动）做【乐观更新】，不可变返回新对象（不 mutate）：
 *   轮换二维码内容 + 更新签到统计（原型「二维码每30秒自动刷新，保证签到安全」）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 activity.mock.ts）。
 */
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { getCheckinInfo, refreshCheckinCode } from '@/services/activity'
import { useUserStore } from '@/stores/user'
import type { CheckinInfo } from '@/types'

export function useCheckin() {
  const loading = ref(true)
  const loadError = ref(false)
  const info = ref<CheckinInfo | null>(null)
  /** 刷新中（手动刷新按钮态：禁点 + 文案「刷新中...」）。 */
  const refreshing = ref(false)

  /** dev 预览：强制 isManager（不影响真实门控）。 */
  const previewManager = ref(false)

  const userStore = useUserStore()
  const { isLoggedIn } = storeToRefs(userStore)

  /** 访问门控：已登录 + 被配置为活动负责人（后端返回签到码信息）。 */
  const isManager = computed(
    () => previewManager.value || (isLoggedIn.value && info.value !== null),
  )

  async function load(id?: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      info.value = await getCheckinInfo(id)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * 刷新签到码：轮换二维码 + 更新签到统计（不可变返回新对象）。
   * 返回是否成功（无活动 / 刷新中 / 失败返回 false）。
   */
  async function refresh(): Promise<boolean> {
    const cur = info.value
    if (!cur || refreshing.value) return false
    refreshing.value = true
    try {
      const res = await refreshCheckinCode(cur.activityId)
      info.value = info.value
        ? {
            ...info.value,
            qrContent: res.qrContent,
            checkedCount: res.checkedCount,
            uncheckedCount: res.uncheckedCount,
          }
        : null
      return true
    } catch {
      return false
    } finally {
      refreshing.value = false
    }
  }

  function setPreviewManager(on: boolean): void {
    previewManager.value = on
  }

  return {
    loading,
    loadError,
    info,
    refreshing,
    isManager,
    load,
    refresh,
    setPreviewManager,
  }
}
