<script setup lang="ts">
/**
 * 筛选条：默认插槽放各筛选控件（NFormItem/NInput/NSelect…），右侧统一查询/重置按钮。
 * 与 DataTable 配合，交互一致（§8.2）。
 */
import { NButton, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'

const emit = defineEmits<{
  (e: 'search'): void
  (e: 'reset'): void
}>()

const { t } = useI18n()
</script>

<template>
  <div class="filter-bar">
    <div class="filter-bar__fields">
      <slot />
    </div>
    <div class="filter-bar__actions">
      <NSpace>
        <slot name="actions" />
        <NButton @click="emit('reset')">{{ t('common.reset') }}</NButton>
        <NButton type="primary" @click="emit('search')">{{ t('common.search') }}</NButton>
      </NSpace>
    </div>
  </div>
</template>

<style scoped>
.filter-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  padding: var(--space-4);
  background: var(--surface);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-elev-1);
  margin-bottom: var(--space-4);
}

.filter-bar__fields {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-3);
}

.filter-bar__actions {
  display: flex;
  align-items: center;
}
</style>
