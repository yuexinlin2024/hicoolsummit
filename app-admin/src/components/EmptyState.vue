<script setup lang="ts">
import { NEmpty } from 'naive-ui'
import { useI18n } from 'vue-i18n'

withDefaults(
  defineProps<{
    description?: string
  }>(),
  {
    description: '',
  },
)

const { t } = useI18n()
</script>

<template>
  <div class="empty-state">
    <NEmpty :description="description || t('common.empty')">
      <template v-if="$slots.extra" #extra>
        <slot name="extra" />
      </template>
    </NEmpty>
  </div>
</template>

<style scoped>
.empty-state {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-8) var(--space-4);
}
</style>
