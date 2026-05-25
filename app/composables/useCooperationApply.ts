/**
 * 合作申请提交 composable（US-067）。
 *
 * 路演 / 新产品 / 赞助 三类申请（含 US-066 成为展商同源）共用的提交链路：
 * - 经统一合作接口 submitCooperation（applicationType + contentPayload，US-064）提交；
 * - 成功后轻提示（瞬时反馈，非表单错误）并在 900ms 后返回上一页（不强跳，业务规则）；
 *   agent-browser 直开页无栈时 navigateBack 失败回退 switchTab 首页。
 * - 提交结果（成功/网络错误）才走 Toast，字段校验错误由各页 InlineError 承载。
 *
 * 复用 useI18n 返回的同一 t / locale，页面无需再各自取一遍；翻 VITE_USE_MOCK=false 即接真后端。
 */
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { submitCooperation } from '@/services/cooperation'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { ApplicationType, Lang } from '@/types'

export function useCooperationApply() {
  const { t, locale } = useI18n()
  const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

  const submitting = ref(false)

  // 轻提示（瞬时反馈，非表单错误）。
  const toast = reactive({ show: false, msg: '' })
  function showToast(msg: string): void {
    toast.msg = msg
    toast.show = true
  }

  /** 提交申请：submitCooperation → 成功提示并返回；网络异常走 Toast。 */
  async function apply(
    applicationType: ApplicationType,
    contentPayload: Record<string, unknown>,
  ): Promise<void> {
    if (submitting.value) return
    submitting.value = true
    try {
      const res = await submitCooperation({ applicationType, contentPayload })
      showToast(pickText(res.message, lang.value))
      if (res.success) {
        setTimeout(() => {
          uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/index/index' }) })
        }, 900)
      }
    } catch (err: unknown) {
      showToast(err instanceof ApiError ? err.message : t('common.networkError'))
    } finally {
      submitting.value = false
    }
  }

  function cancel(): void {
    uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/index/index' }) })
  }

  return { t, lang, submitting, toast, showToast, apply, cancel }
}
