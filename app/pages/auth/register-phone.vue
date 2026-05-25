<!--
  HICOOL 2026 · 注册页（手机）—— US-019
  1:1 还原 E:\AI\summit_html_codex\register-phone.html。
  发码前置「滑动验证」（SlideCaptcha）：未通过不可发码不可提交；错误页面内提示（不用原生弹窗）。
  必填手机 + 验证码 + 密码 + 勾选协议方可提交；注册成功跳完善资料页（US-020，未就绪回退首页）。
  共享流程见 @/composables/useRegister；数据走 services/user.register/sendCode（VITE_USE_MOCK 下命中 mock）。
-->
<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRegister } from '@/composables/useRegister'
import { pickText } from '@/utils/lang'
import { COUNTRY_SELECT_EVENT, DEFAULT_REGION, type CountryRegion } from '@/data/countries'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

// 区号选择（默认中国大陆 +86）；选择页 country-select 经事件回传后更新。
const region = ref<CountryRegion>(DEFAULT_REGION)
const regionLabel = computed(
  () => `${pickText(region.value.name, lang.value)} (${region.value.code.replace('+', '')})`,
)

const {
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
} = useRegister('mobile')

function goSwitch(): void {
  uni.redirectTo({ url: '/pages/auth/register-email' })
}
function onCountry(): void {
  uni.$off(COUNTRY_SELECT_EVENT)
  uni.$once(COUNTRY_SELECT_EVENT, (c: CountryRegion) => {
    region.value = c
  })
  uni.navigateTo({ url: '/pages/auth/country-select', fail: () => showToast(t('auth.comingSoon')) })
}

onUnmounted(() => {
  uni.$off(COUNTRY_SELECT_EVENT)
})
</script>

<template>
  <view class="auth">
    <AppNavBar :title="t('auth.registerTitle')" />

    <view class="auth__body">
      <!-- Logo -->
      <view class="auth__logo">
        <image class="auth__logo-img" src="/static/images/hicool-logo.png" mode="aspectFit" />
      </view>

      <!-- 手机号行（区号选择 + 输入） -->
      <view class="auth__field">
        <view class="reg-row" :class="{ 'is-error': accountError }">
          <view
            class="reg-country"
            hover-class="reg-country--active"
            :hover-stay-time="80"
            @tap="onCountry"
          >
            <text class="reg-country__label">{{ regionLabel }}</text>
            <Icon name="arrowDown" :size="10" color="#9ca3af" />
          </view>
          <input
            v-model="account"
            class="reg-input"
            type="number"
            :placeholder="t('auth.phonePlaceholder')"
            @input="onAccountInput"
          />
        </view>
        <InlineError :message="accountError" />
      </view>

      <!-- 验证码行 -->
      <view class="auth__field">
        <view class="reg-row" :class="{ 'is-error': codeError }">
          <input
            v-model="code"
            class="reg-input"
            type="number"
            maxlength="6"
            :placeholder="t('auth.codePlaceholder')"
            @input="onCodeInput"
          />
          <view
            class="reg-code-btn"
            :class="{ 'is-disabled': counting }"
            :hover-class="counting ? '' : 'reg-code-btn--active'"
            :hover-stay-time="80"
            @tap="onGetCode"
          >
            <text class="reg-code-btn__text">{{ counting ? countdown + 's' : t('auth.getCode') }}</text>
          </view>
        </view>
        <InlineError :message="codeError" />
      </view>

      <!-- 密码行 -->
      <view class="auth__field">
        <input
          v-model="password"
          class="auth__input"
          :class="{ 'is-error': passwordError }"
          type="password"
          :placeholder="t('auth.passwordSetPlaceholder')"
          @input="onPasswordInput"
        />
        <InlineError :message="passwordError" />
      </view>

      <!-- 切换到邮箱注册 -->
      <view class="auth__switch">
        <text
          class="auth__link auth__link--with-icon"
          hover-class="auth__link--active"
          :hover-stay-time="80"
          @tap="goSwitch"
        >
          <Icon name="back" :size="12" />
          {{ t('auth.switchToEmail') }}
        </text>
      </view>

      <!-- 注册按钮 -->
      <view class="auth__submit">
        <AppButton type="primary" size="lg" block gradient :loading="loading" @click="handleRegister">
          {{ t('auth.registerBtn') }}
        </AppButton>
      </view>

      <!-- 协议行 -->
      <view class="reg-agree">
        <view
          class="reg-agree__box"
          :class="{ 'is-checked': agreed }"
          hover-class="reg-agree__box--active"
          :hover-stay-time="80"
          @tap="toggleAgree"
        >
          <view v-if="agreed" class="reg-agree__dot" />
        </view>
        <text class="reg-agree__text">
          {{ t('auth.agreementPrefix') }}
          <text class="reg-agree__link" @tap.stop="goTerms">{{ t('auth.termsTitle') }}</text>
          {{ t('auth.agreementAnd') }}
          <text class="reg-agree__link" @tap.stop="goPrivacy">{{ t('auth.privacyTitle') }}</text>
        </text>
      </view>
      <InlineError :message="agreementError" />

      <!-- 去登录 -->
      <view class="auth__register">
        <text
          class="auth__link"
          hover-class="auth__link--active"
          :hover-stay-time="80"
          @tap="goLogin"
        >{{ t('auth.toLogin') }}</text>
      </view>
    </view>

    <SlideCaptcha v-model:visible="captchaVisible" @success="onCaptchaSuccess" />
    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
@import './auth-form.scss';
</style>
