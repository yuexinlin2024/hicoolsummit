<script setup lang="ts">
import { computed } from 'vue'
import { NTag } from 'naive-ui'
import type { StatusOption } from '@/types/ui'

const props = withDefaults(
  defineProps<{
    /** 状态值，用于在 map 中查表 */
    status: string
    /** 状态值 → { label, type } 映射；未命中时回退展示原值 */
    map?: Record<string, StatusOption>
    /** 圆角风格 */
    round?: boolean
  }>(),
  {
    map: () => ({}),
    round: true,
  },
)

const resolved = computed<StatusOption>(() => {
  return props.map[props.status] ?? { label: props.status, type: 'default' }
})
</script>

<template>
  <NTag :type="resolved.type" :round="round" size="small" :bordered="false">
    {{ resolved.label }}
  </NTag>
</template>
