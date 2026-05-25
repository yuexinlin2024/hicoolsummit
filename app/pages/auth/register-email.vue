<!--
  HICOOL 2026 · 注册页（邮箱）—— US-019
  1:1 还原 E:\AI\summit_html_codex\register-email.html（原型 alert 改为页面内提示）。
  发码前置「滑动验证」（SlideCaptcha）：未通过不可发码不可提交。
  必填邮箱 + 验证码 + 密码 + 勾选协议方可提交；注册成功跳完善资料页（US-020，未就绪回退首页）。
  共享流程见 @/composables/useRegister；数据走 services/user.register/sendCode（VITE_USE_MOCK 下命中 mock）。
-->
<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useRegister } from '@/composables/useRegister'

const { t } = useI18n()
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
} = useRegister('email')

function goSwitch(): void {
  uni.redirectTo({ url: '/pages/auth/register-phone' })
}
</script>

<template>
  <view class="auth">
    <AppNavBar :title="t('auth.registerTitle')" />

    <view class="auth__body">
      <!-- Logo -->
      <view class="auth__logo">
        <image class="auth__logo-img" src="/static/images/hicool-logo.png" mode="aspectFit" />
      </view>

      <!-- 邮箱输入 -->
      <view class="auth__field">
        <input
          v-model="account"
          class="auth__input"
          :class="{ 'is-error': accountError }"
          type="text"
          :placeholder="t('auth.emailPlaceholder')"
          @input="onAccountInput"
        />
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
            :placeholder="t('auth.emailCodePlaceholder')"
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

      <!-- 切换到手机注册 -->
      <view class="auth__switch">
        <text
          class="auth__link auth__link--with-icon"
          hover-class="auth__link--active"
          :hover-stay-time="80"
          @tap="goSwitch"
        >
          <Icon name="back" :size="12" />
          {{ t('auth.switchToPhone') }}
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
