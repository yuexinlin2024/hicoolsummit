<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { NForm, NFormItem, NInput, NButton, type FormInst, type FormRules } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { naive } from '@/utils/naive'
import type { LoginParams } from '@/types'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()

const formRef = ref<FormInst | null>(null)
const submitting = ref(false)
const model = ref<LoginParams>({ account: '', password: '' })

const rules: FormRules = {
  account: {
    required: true,
    trigger: ['blur', 'input'],
    message: () => t('login.required', { field: t('login.account') }),
  },
  password: {
    required: true,
    trigger: ['blur', 'input'],
    message: () => t('login.required', { field: t('login.password') }),
  },
}

async function onSubmit(): Promise<void> {
  try {
    await formRef.value?.validate()
  } catch {
    return
  }
  submitting.value = true
  try {
    await authStore.login(model.value)
    naive.message?.success(t('login.success'))
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/dashboard'
    void router.replace(redirect)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="login">
    <div class="login__card">
      <div class="login__brand">HICOOL 2026</div>
      <h1 class="login__title">{{ t('login.title') }}</h1>
      <p class="login__subtitle">{{ t('login.subtitle') }}</p>
      <NForm ref="formRef" :model="model" :rules="rules" @keyup.enter="onSubmit">
        <NFormItem path="account" :label="t('login.account')">
          <NInput
            v-model:value="model.account"
            :placeholder="t('login.accountPlaceholder')"
            clearable
          />
        </NFormItem>
        <NFormItem path="password" :label="t('login.password')">
          <NInput
            v-model:value="model.password"
            type="password"
            show-password-on="click"
            :placeholder="t('login.passwordPlaceholder')"
          />
        </NFormItem>
        <NButton
          type="primary"
          block
          size="large"
          :loading="submitting"
          class="login__submit"
          @click="onSubmit"
        >
          {{ t('login.submit') }}
        </NButton>
      </NForm>
    </div>
  </div>
</template>

<style scoped>
.login {
  height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--gradient-brand);
}

.login__card {
  width: 380px;
  max-width: calc(100vw - var(--space-8));
  padding: var(--space-8);
  background: var(--surface);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-elev-2);
}

.login__brand {
  font-weight: 700;
  color: var(--brand-primary);
  font-size: 18px;
  margin-bottom: var(--space-6);
}

.login__title {
  margin: 0;
  font-size: 22px;
  color: var(--text-title);
}

.login__subtitle {
  margin: var(--space-2) 0 var(--space-6);
  color: var(--text-secondary);
  font-size: 14px;
}

.login__submit {
  margin-top: var(--space-2);
}
</style>
