<script setup lang="ts">
import { computed } from 'vue'
import { NButton, NResult } from 'naive-ui'
import { useI18n } from 'vue-i18n'

const props = withDefaults(
  defineProps<{
    message?: string
  }>(),
  {
    message: '',
  },
)

const emit = defineEmits<{
  (e: 'retry'): void
}>()

const { t } = useI18n()

const description = computed(() => props.message || t('common.errorRetry'))

function onRetry(): void {
  emit('retry')
}
</script>

<template>
  <div class="error-state">
    <NResult status="error" :title="t('common.errorRetry')" :description="description">
      <template #footer>
        <NButton type="primary" @click="onRetry">{{ t('common.search') }}</NButton>
      </template>
    </NResult>
  </div>
</template>

<style scoped>
.error-state {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-8) var(--space-4);
}
</style>
