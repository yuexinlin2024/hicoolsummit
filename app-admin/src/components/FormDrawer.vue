<script setup lang="ts">
/**
 * 表单抽屉：列表页新增/编辑统一容器。v-model:show 控制开合，底部统一取消/确定（确定带 loading）。
 * 默认插槽放 NForm；提交校验由父组件在 @submit 内完成。
 */
import { NButton, NDrawer, NDrawerContent, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'

withDefaults(
  defineProps<{
    show: boolean
    title?: string
    width?: number
    submitting?: boolean
  }>(),
  {
    title: '',
    width: 520,
    submitting: false,
  },
)

const emit = defineEmits<{
  (e: 'update:show', value: boolean): void
  (e: 'submit'): void
  (e: 'cancel'): void
}>()

const { t } = useI18n()

function close(): void {
  emit('update:show', false)
  emit('cancel')
}
</script>

<template>
  <NDrawer
    :show="show"
    :width="width"
    :mask-closable="false"
    @update:show="(value: boolean) => emit('update:show', value)"
  >
    <NDrawerContent :title="title" closable>
      <slot />
      <template #footer>
        <NSpace>
          <NButton :disabled="submitting" @click="close">{{ t('common.cancel') }}</NButton>
          <NButton type="primary" :loading="submitting" @click="emit('submit')">
            {{ t('common.save') }}
          </NButton>
        </NSpace>
      </template>
    </NDrawerContent>
  </NDrawer>
</template>
