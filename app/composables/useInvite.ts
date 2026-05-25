/**
 * useInvite —— 观众邀请页数据与生成（US-046）。
 * 一次拉取【内部员工关联状态 + 我的邀请记录】（getStaffRelation / getInviteRecords），
 * 管理 loading / loadError 两态；linked 控制页面渲染（入口显隐归「我的」页 US-071）。
 * generate(params) 调 generateInvite 生成链接 + 二维码（二维码内容 = 邀请链接）。
 * 翻 VITE_USE_MOCK=false 即接真后端，service / 页面签名不变（mock 见 invite.mock.ts）。
 */
import { computed, ref } from 'vue'
import { generateInvite, getInviteRecords, getStaffRelation } from '@/services/invite'
import type { InviteParams, InviteRecord, InviteResult, StaffRelation } from '@/types'

export function useInvite() {
  const loading = ref(true)
  const loadError = ref(false)
  const staff = ref<StaffRelation | null>(null)
  const records = ref<InviteRecord[]>([])

  /** 已完成账号关联的内部员工（控制页面是否可用；入口显隐归 US-071）。 */
  const linked = computed(() => !!staff.value?.linked)

  /** 加载完成但无任何邀请记录。 */
  const recordsEmpty = computed(
    () => !loading.value && !loadError.value && records.value.length === 0,
  )

  /**
   * @param forceUnlinked dev 预览未关联态（?unlinked=1）；不影响真实后端返回。
   */
  async function load(forceUnlinked = false): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [s, r] = await Promise.all([getStaffRelation(), getInviteRecords()])
      staff.value = forceUnlinked ? { ...s, linked: false } : s
      records.value = r
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 生成邀请链接 + 二维码（二维码内容 = 链接）。 */
  function generate(params: InviteParams): Promise<InviteResult> {
    return generateInvite(params)
  }

  return { loading, loadError, staff, records, linked, recordsEmpty, load, generate }
}
