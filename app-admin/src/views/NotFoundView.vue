<script setup lang="ts">
import { useRouter } from 'vue-router'
import { NResult, NButton } from 'naive-ui'
import { useI18n } from 'vue-i18n'

const router = useRouter()
const { t } = useI18n()

function goHome(): void {
  void router.push({ name: 'dashboard' })
}
</script>

<template>
  <div class="not-found">
    <NResult status="404" :title="t('notFound.title')" :description="t('notFound.desc')">
      <template #footer>
        <NButton type="primary" @click="goHome">{{ t('common.backHome') }}</NButton>
      </template>
    </NResult>
  </div>
</template>

<style scoped>
.not-found {
  height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg-page);
}
</style>
