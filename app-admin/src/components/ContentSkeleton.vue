<script setup lang="ts">
import { NSkeleton } from 'naive-ui'

withDefaults(
  defineProps<{
    /** 骨架行数 */
    rows?: number
    /** 是否展示骨架；false 时渲染默认插槽（真实内容） */
    loading?: boolean
  }>(),
  {
    rows: 4,
    loading: true,
  },
)
</script>

<template>
  <div v-if="loading" class="content-skeleton">
    <NSkeleton text style="width: 40%" />
    <NSkeleton text :repeat="rows" />
    <NSkeleton text style="width: 60%" />
  </div>
  <slot v-else />
</template>

<style scoped>
.content-skeleton {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-4);
}
</style>
