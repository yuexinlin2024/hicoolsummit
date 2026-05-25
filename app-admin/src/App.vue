<script setup lang="ts">
import { computed } from 'vue'
import { RouterView } from 'vue-router'
import {
  NConfigProvider,
  NLoadingBarProvider,
  NDialogProvider,
  NNotificationProvider,
  NMessageProvider,
  NGlobalStyle,
  zhCN,
  enUS,
  dateZhCN,
  dateEnUS,
} from 'naive-ui'
import themeOverrides from '@/theme/naive-theme-overrides'
import NaiveRegister from '@/components/NaiveRegister.vue'
import { useAppStore } from '@/stores/app'

const appStore = useAppStore()
const naiveLocale = computed(() => (appStore.locale === 'en' ? enUS : zhCN))
const naiveDateLocale = computed(() => (appStore.locale === 'en' ? dateEnUS : dateZhCN))
</script>

<template>
  <NConfigProvider
    :theme-overrides="themeOverrides"
    :locale="naiveLocale"
    :date-locale="naiveDateLocale"
  >
    <NLoadingBarProvider>
      <NDialogProvider>
        <NNotificationProvider>
          <NMessageProvider>
            <NaiveRegister>
              <RouterView />
            </NaiveRegister>
          </NMessageProvider>
        </NNotificationProvider>
      </NDialogProvider>
    </NLoadingBarProvider>
    <NGlobalStyle />
  </NConfigProvider>
</template>
