/**
 * useRegister —— 注册页（手机 / 邮箱）共享流程（US-019）。
 * register-phone.vue 与 register-email.vue 仅账号输入区与切换链接不同，其余（发码 + 滑动验证前置 +
 * 倒计时 + 协议 + 提交 + 跳转）完全一致，统一收敛到此 composable，按 channel 选用校验与文案。
 *
 * 业务规则（PRD §1.6 / AC）：
 *  - 人机滑动验证默认前置于「获取验证码」：未通过不可发码、不可提交；失败页面内提示引导重试。
 *  - 必填账号 + 验证码 + 密码，且勾选《注册协议》《隐私政策》方可提交。
 *  - 注册成功跳转完善资料页（US-020，未就绪时回退首页 tab）。
 *  - 错误一律页面内提示（InlineError / Toast），不用原生弹窗。
 */
import { onUnmounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { register, sendCode } from '@/services/user'
import { useUserStore } from '@/stores/user'
import { ApiError } from '@/utils/request'
import type { RegisterChannel } from '@/types'

/** 中国大陆手机号 11 位、1 开头 */
const PHONE_RE = /^1\d{10}$/
/** 基础邮箱格式 */
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
/** 验证码 4-6 位数字 */
const CODE_RE = /^\d{4,6}$/
const COUNTDOWN_SECONDS = 60

export function useRegister(channel: RegisterChannel) {
  const { t } = useI18n()
  const userStore = useUserStore()

  const account = ref('')
  const code = ref('')
  const password = ref('')
  // 原型默认勾选协议（布局/默认态以原型为准），业务上提交仍强校验已勾选
  const agreed = ref(true)

  const accountError = ref('')
  const codeError = ref('')
  const passwordError = ref('')
  const agreementError = ref('')

  const loading = ref(false)
  const counting = ref(false)
  const countdown = ref(COUNTDOWN_SECONDS)
  let timer: ReturnType<typeof setInterval> | null = null

  // 人机滑动验证 token（发码前置）；空串表示尚未通过验证
  const captchaToken = ref('')
  const captchaVisible = ref(false)

  const toast = reactive({ show: false, msg: '' })
  function showToast(msg: string): void {
    toast.msg = msg
    toast.show = true
  }

  function onAccountInput(): void {
    if (account.value.trim()) accountError.value = ''
  }
  function onCodeInput(): void {
    if (code.value.trim()) codeError.value = ''
  }
  function onPasswordInput(): void {
    if (password.value) passwordError.value = ''
  }

  function validateAccount(): boolean {
    const value = account.value.trim()
    if (channel === 'mobile') {
      if (!value) {
        accountError.value = t('auth.phoneRequired')
        return false
      }
      if (!PHONE_RE.test(value)) {
        accountError.value = t('auth.phoneInvalid')
        return false
      }
    } else {
      if (!value) {
        accountError.value = t('auth.emailRequired')
        return false
      }
      if (!EMAIL_RE.test(value)) {
        accountError.value = t('auth.emailInvalid')
        return false
      }
    }
    accountError.value = ''
    return true
  }

  function validateCode(): boolean {
    const value = code.value.trim()
    if (!value) {
      codeError.value = channel === 'mobile' ? t('auth.codeRequired') : t('auth.emailCodeRequired')
      return false
    }
    if (!CODE_RE.test(value)) {
      codeError.value = t('auth.codeInvalid')
      return false
    }
    codeError.value = ''
    return true
  }

  function validatePassword(): boolean {
    if (!password.value) {
      passwordError.value = t('auth.passwordSetRequired')
      return false
    }
    passwordError.value = ''
    return true
  }

  function stopCountdown(): void {
    if (timer) {
      clearInterval(timer)
      timer = null
    }
    counting.value = false
    countdown.value = COUNTDOWN_SECONDS
  }

  function startCountdown(): void {
    counting.value = true
    countdown.value = COUNTDOWN_SECONDS
    timer = setInterval(() => {
      countdown.value -= 1
      if (countdown.value <= 0) stopCountdown()
    }, 1000)
  }

  /** 实际发码（已通过滑动验证）。 */
  async function doSendCode(): Promise<void> {
    try {
      await sendCode({
        channel,
        account: account.value.trim(),
        scene: 'register',
        captchaToken: captchaToken.value,
      })
      startCountdown()
    } catch (err: unknown) {
      showToast(err instanceof ApiError ? err.message : t('common.networkError'))
    }
  }

  /** 点击「获取验证码」：先校验账号 → 未通过滑动验证则弹出验证（前置）→ 已通过则直接发码。 */
  function onGetCode(): void {
    if (counting.value) return
    if (!validateAccount()) return
    if (!captchaToken.value) {
      captchaVisible.value = true
      return
    }
    void doSendCode()
  }

  /** 滑动验证通过：记录 token，关闭验证层，继续完成用户原本的发码意图。 */
  function onCaptchaSuccess(token: string): void {
    captchaToken.value = token
    captchaVisible.value = false
    void doSendCode()
  }

  function toggleAgree(): void {
    agreed.value = !agreed.value
    if (agreed.value) agreementError.value = ''
  }

  async function handleRegister(): Promise<void> {
    if (loading.value) return
    const okAccount = validateAccount()
    const okCode = validateCode()
    const okPassword = validatePassword()
    if (!okAccount || !okCode || !okPassword) return
    if (!agreed.value) {
      agreementError.value = t('auth.agreementRequired')
      return
    }
    // 未通过滑动验证不可提交（正常链路下发码已要求验证，此处兜底）
    if (!captchaToken.value) {
      showToast(t('auth.captchaRequired'))
      return
    }
    loading.value = true
    try {
      const res = await register({
        channel,
        account: account.value.trim(),
        code: code.value.trim(),
        password: password.value,
        agreed: agreed.value,
        captchaToken: captchaToken.value,
      })
      userStore.setToken(res.token)
      // 完善资料页 US-020 未就绪时回退首页 tab（已登录态）
      uni.navigateTo({
        url: '/pages/auth/profile-setup',
        fail: () => uni.switchTab({ url: '/pages/index/index' }),
      })
    } catch (err: unknown) {
      showToast(err instanceof ApiError ? err.message : t('common.networkError'))
    } finally {
      loading.value = false
    }
  }

  function goLogin(): void {
    uni.navigateBack({ delta: 1, fail: () => uni.redirectTo({ url: '/pages/auth/login' }) })
  }

  /** 《注册协议》《隐私政策》详情页 US-021，未就绪时轻提示。 */
  function goTerms(): void {
    uni.navigateTo({ url: '/pages/auth/terms', fail: () => showToast(t('auth.comingSoon')) })
  }
  function goPrivacy(): void {
    uni.navigateTo({ url: '/pages/auth/privacy', fail: () => showToast(t('auth.comingSoon')) })
  }

  onUnmounted(() => {
    if (timer) clearInterval(timer)
  })

  return {
    account,
    code,
    password,
    agreed,
    accountError,
    codeError,
    passwordError,
    agreementError,
    loading,
    counting,
    countdown,
    captchaToken,
    captchaVisible,
    toast,
    showToast,
    onAccountInput,
    onCodeInput,
    onPasswordInput,
    onGetCode,
    onCaptchaSuccess,
    toggleAgree,
    handleRegister,
    goLogin,
    goTerms,
    goPrivacy,
  }
}
