<!--
  HICOOL 2026 · 登录页（短信验证码）—— US-018
  1:1 还原 E:\AI\summit_html_codex\login-sms.html。
  校验手机号与验证码格式；获取验证码 60s 倒计时按钮禁用；错误用页面内提示（不用原生弹窗）；登录成功跳首页。
  区号选择器默认「中国大陆 (86)」展示，点击进区号选择页（US-020，未就绪时轻提示）。
  数据走 services/user.sendCode / login（VITE_USE_MOCK 下命中 mock，翻 false 即接真后端）。
-->
<script setup lang="ts">
import { computed, onUnmounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { login, sendCode } from '@/services/user'
import { useUserStore } from '@/stores/user'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { COUNTRY_SELECT_EVENT, DEFAULT_REGION, type CountryRegion } from '@/data/countries'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const userStore = useUserStore()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

// 区号选择（默认中国大陆 +86）；选择页 country-select 经事件回传后更新。
const region = ref<CountryRegion>(DEFAULT_REGION)
const regionLabel = computed(
  () => `${pickText(region.value.name, lang.value)} (${region.value.code.replace('+', '')})`,
)

// 中国大陆手机号 11 位、1 开头；验证码 4-6 位数字。
const PHONE_RE = /^1\d{10}$/
const CODE_RE = /^\d{4,6}$/
const COUNTDOWN_SECONDS = 60

const phone = ref('')
const code = ref('')
const phoneError = ref('')
const codeError = ref('')
const loading = ref(false)
const counting = ref(false)
const countdown = ref(COUNTDOWN_SECONDS)
let timer: ReturnType<typeof setInterval> | null = null

const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

function onPhoneInput(): void {
  if (phone.value.trim()) phoneError.value = ''
}
function onCodeInput(): void {
  if (code.value.trim()) codeError.value = ''
}

function validatePhone(): boolean {
  const value = phone.value.trim()
  if (!value) {
    phoneError.value = t('auth.phoneRequired')
    return false
  }
  if (!PHONE_RE.test(value)) {
    phoneError.value = t('auth.phoneInvalid')
    return false
  }
  phoneError.value = ''
  return true
}

function validateCode(): boolean {
  const value = code.value.trim()
  if (!value) {
    codeError.value = t('auth.codeRequired')
    return false
  }
  if (!CODE_RE.test(value)) {
    codeError.value = t('auth.codeInvalid')
    return false
  }
  codeError.value = ''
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

async function onGetCode(): Promise<void> {
  if (counting.value) return
  if (!validatePhone()) return
  try {
    await sendCode({ channel: 'mobile', account: phone.value.trim(), scene: 'login' })
    startCountdown()
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  }
}

async function handleSmsLogin(): Promise<void> {
  if (loading.value) return
  const okPhone = validatePhone()
  const okCode = validateCode()
  if (!okPhone || !okCode) return
  loading.value = true
  try {
    const res = await login({ type: 'sms', mobile: phone.value.trim(), code: code.value.trim() })
    userStore.setToken(res.token)
    uni.switchTab({ url: '/pages/index/index' })
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    loading.value = false
  }
}

function goPassword(): void {
  uni.navigateBack({ delta: 1, fail: () => uni.redirectTo({ url: '/pages/auth/login' }) })
}
function goRegister(): void {
  uni.navigateTo({ url: '/pages/auth/register-phone', fail: () => showToast(t('auth.comingSoon')) })
}
function onCountry(): void {
  uni.$off(COUNTRY_SELECT_EVENT)
  uni.$once(COUNTRY_SELECT_EVENT, (c: CountryRegion) => {
    region.value = c
  })
  uni.navigateTo({ url: '/pages/auth/country-select', fail: () => showToast(t('auth.comingSoon')) })
}
function onSocial(): void {
  showToast(t('auth.comingSoon'))
}

onUnmounted(() => {
  if (timer) clearInterval(timer)
  uni.$off(COUNTRY_SELECT_EVENT)
})
</script>

<template>
  <view class="auth">
    <AppNavBar :title="t('auth.loginTitle')" />

    <view class="auth__body">
      <!-- Logo -->
      <view class="auth__logo">
        <image class="auth__logo-img" src="/static/images/hicool-logo.png" mode="aspectFit" />
      </view>

      <!-- 手机号行（区号选择 + 输入） -->
      <view class="auth__field">
        <view class="sms-row" :class="{ 'is-error': phoneError }">
          <view
            class="sms-country"
            hover-class="sms-country--active"
            :hover-stay-time="80"
            @tap="onCountry"
          >
            <text class="sms-country__label">{{ regionLabel }}</text>
            <Icon name="arrowDown" :size="10" color="#9ca3af" />
          </view>
          <input
            v-model="phone"
            class="sms-input"
            type="number"
            :placeholder="t('auth.phonePlaceholder')"
            @input="onPhoneInput"
          />
        </view>
        <InlineError :message="phoneError" />
      </view>

      <!-- 验证码行 -->
      <view class="auth__field">
        <view class="sms-row" :class="{ 'is-error': codeError }">
          <input
            v-model="code"
            class="sms-input"
            type="number"
            :placeholder="t('auth.codePlaceholder')"
            @input="onCodeInput"
          />
          <view class="sms-divider" />
          <view
            class="sms-code-btn"
            :class="{ 'is-disabled': counting }"
            :hover-class="counting ? '' : 'sms-code-btn--active'"
            :hover-stay-time="80"
            @tap="onGetCode"
          >
            <text class="sms-code-btn__text">{{ counting ? countdown + 's' : t('auth.getCode') }}</text>
          </view>
        </view>
        <InlineError :message="codeError" />
      </view>

      <!-- 切换账号密码登录 -->
      <view class="auth__switch">
        <text
          class="auth__link auth__link--with-icon"
          hover-class="auth__link--active"
          :hover-stay-time="80"
          @tap="goPassword"
        >
          <Icon name="back" :size="12" />
          {{ t('auth.passwordLogin') }}
        </text>
      </view>

      <!-- 登录按钮 -->
      <view class="auth__submit">
        <AppButton type="primary" size="lg" block gradient :loading="loading" @click="handleSmsLogin">
          {{ t('auth.loginBtn') }}
        </AppButton>
      </view>

      <!-- 去注册 -->
      <view class="auth__register">
        <text
          class="auth__link"
          hover-class="auth__link--active"
          :hover-stay-time="80"
          @tap="goRegister"
        >{{ t('auth.toRegister') }}</text>
      </view>

      <!-- 更多登录方式 -->
      <view class="auth__more-label">{{ t('auth.moreLogin') }}</view>
      <view class="auth__socials">
        <view
          class="auth__social"
          hover-class="auth__social--active"
          :hover-stay-time="80"
          @tap="onSocial"
        >
          <Icon name="google" :size="22" color="#4285f4" />
        </view>
        <view
          class="auth__social"
          hover-class="auth__social--active"
          :hover-stay-time="80"
          @tap="onSocial"
        >
          <Icon name="wechat" :size="24" color="#07c160" />
        </view>
      </view>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.auth {
  min-height: 100vh;
  background: $color-surface;

  &__body {
    width: 100%;
    max-width: $page-max-width;
    margin: 0 auto;
    padding: 0 $space-6;
    padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});
    box-sizing: border-box;
  }

  &__logo {
    margin: $space-10 0 $space-8;
    text-align: center;
  }

  &__logo-img {
    display: inline-block;
    width: rpx(200);
    height: rpx(200);
  }

  &__field {
    margin-bottom: $space-3;
  }

  &__switch {
    margin-bottom: $space-5;
  }

  &__submit {
    margin-bottom: $space-4;
  }

  &__register {
    margin-bottom: $space-8;
    text-align: center;
  }

  &__link {
    @include text($fs-body, $lh-body, $fw-regular, $color-brand-primary);
    transition: opacity $motion-fast $ease-standard;

    &--with-icon {
      display: inline-flex;
      align-items: center;
      gap: rpx(2);
    }
    &--active {
      opacity: 0.6;
    }
  }

  &__more-label {
    margin-bottom: $space-3;
    text-align: center;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__socials {
    display: flex;
    justify-content: center;
    gap: $space-4;
  }

  &__social {
    display: flex;
    align-items: center;
    justify-content: center;
    width: $tap-min;
    height: $tap-min;
    flex-shrink: 0;
    border: $border-width solid $color-divider;
    border-radius: $radius-pill;
    background: $color-surface;
    transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

    &--active {
      transform: scale(0.98);
      opacity: 0.9;
    }
  }
}

/* 手机号 / 验证码组合行（单边框容器） */
.sms-row {
  display: flex;
  align-items: stretch;
  height: rpx(48);
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  overflow: hidden;
  background: $color-surface;

  &.is-error {
    border-color: $color-error;
  }
}

.sms-country {
  display: flex;
  align-items: center;
  gap: rpx(4);
  padding: 0 $space-3;
  flex-shrink: 0;
  border-right: $border-width solid $color-divider;
  background: $color-surface;
  transition: opacity $motion-fast $ease-standard;

  &--active {
    opacity: 0.7;
  }

  &__label {
    @include text($fs-body, 1, $fw-regular, $color-text-secondary);
    white-space: nowrap;
  }
}

.sms-input {
  flex: 1;
  height: 100%;
  padding: 0 $space-3;
  background: $color-surface;
  @include text($fs-h3, 1, $fw-regular, $color-text-title);
}

.sms-divider {
  width: $border-width;
  background: $color-divider;
}

.sms-code-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: rpx(100);
  flex-shrink: 0;
  background: $color-surface;
  transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

  &--active {
    transform: scale(0.98);
    opacity: 0.9;
  }

  &.is-disabled {
    background: $color-bg-page;

    .sms-code-btn__text {
      color: $color-text-tertiary;
    }
  }

  &__text {
    @include text($fs-body, 1, $fw-semibold, $color-brand-primary);
  }
}
</style>
