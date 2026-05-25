<!--
  HICOOL 2026 · 登录页（账号密码）—— US-018
  1:1 还原 E:\AI\summit_html_codex\login.html。
  账密登录校验手机/邮箱 + 密码必填；错误用页面内提示（不用原生弹窗）；登录成功跳首页。
  数据走 services/user.login（VITE_USE_MOCK 下命中 mock，翻 false 即接真后端）。
-->
<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { login } from '@/services/user'
import { useUserStore } from '@/stores/user'
import { ApiError } from '@/utils/request'

const { t } = useI18n()
const userStore = useUserStore()

const account = ref('')
const password = ref('')
const accountError = ref('')
const passwordError = ref('')
const loading = ref(false)

const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

function onAccountInput(): void {
  if (account.value.trim()) accountError.value = ''
}
function onPasswordInput(): void {
  if (password.value.trim()) passwordError.value = ''
}

function validate(): boolean {
  let ok = true
  if (!account.value.trim()) {
    accountError.value = t('auth.accountRequired')
    ok = false
  }
  if (!password.value) {
    passwordError.value = t('auth.passwordRequired')
    ok = false
  }
  return ok
}

async function handleLogin(): Promise<void> {
  if (loading.value) return
  if (!validate()) return
  loading.value = true
  try {
    const res = await login({ type: 'password', account: account.value.trim(), password: password.value })
    userStore.setToken(res.token)
    uni.switchTab({ url: '/pages/index/index' })
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    loading.value = false
  }
}

function goSms(): void {
  uni.navigateTo({ url: '/pages/auth/login-sms' })
}
function goRegister(): void {
  uni.navigateTo({ url: '/pages/auth/register-phone', fail: () => showToast(t('auth.comingSoon')) })
}
function onSocial(): void {
  showToast(t('auth.comingSoon'))
}
</script>

<template>
  <view class="auth">
    <AppNavBar :title="t('auth.loginTitle')" />

    <view class="auth__body">
      <!-- Logo -->
      <view class="auth__logo">
        <image class="auth__logo-img" src="/static/images/hicool-logo.png" mode="aspectFit" />
      </view>

      <!-- 手机/邮箱 -->
      <view class="auth__field">
        <input
          v-model="account"
          class="auth__input"
          :class="{ 'is-error': accountError }"
          type="text"
          :placeholder="t('auth.accountPlaceholder')"
          @input="onAccountInput"
        />
        <InlineError :message="accountError" />
      </view>

      <!-- 密码 -->
      <view class="auth__field">
        <input
          v-model="password"
          class="auth__input"
          :class="{ 'is-error': passwordError }"
          type="password"
          :placeholder="t('auth.passwordPlaceholder')"
          @input="onPasswordInput"
        />
        <InlineError :message="passwordError" />
      </view>

      <!-- 切换短信验证码登录 -->
      <view class="auth__switch">
        <text
          class="auth__link"
          hover-class="auth__link--active"
          :hover-stay-time="80"
          @tap="goSms"
        >{{ t('auth.smsLogin') }}</text>
      </view>

      <!-- 登录按钮 -->
      <view class="auth__submit">
        <AppButton type="primary" size="lg" block gradient :loading="loading" @click="handleLogin">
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

  &__input {
    width: 100%;
    height: rpx(48);
    padding: 0 $space-4;
    border: $border-width solid $color-divider;
    border-radius: $radius-sm;
    background: $color-surface;
    @include text($fs-h3, 1, $fw-regular, $color-text-title);

    &:focus {
      border-color: $color-brand-primary;
    }
    &.is-error {
      border-color: $color-error;
    }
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
</style>
