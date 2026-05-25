<script setup lang="ts">
/**
 * 受控确认弹窗（删除/启停等高风险操作前）。v-model:show 控制开合，@confirm 执行，确定可带 loading。
 * 也可改用 @/composables/useConfirm 的命令式确认（基于 naive dialog），二者按场景择一。
 */
import { NButton, NModal, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'

withDefaults(
  defineProps<{
    show: boolean
    title?: string
    content?: string
    loading?: boolean
  }>(),
  {
    title: '',
    content: '',
    loading: false,
  },
)

const emit = defineEmits<{
  (e: 'update:show', value: boolean): void
  (e: 'confirm'): void
  (e: 'cancel'): void
}>()

const { t } = useI18n()

function cancel(): void {
  emit('update:show', false)
  emit('cancel')
}
</script>

<template>
  <NModal
    :show="show"
    preset="dialog"
    type="warning"
    :title="title || t('common.confirm')"
    :content="content"
    @update:show="(value: boolean) => emit('update:show', value)"
  >
    <template #action>
      <NSpace>
        <NButton :disabled="loading" @click="cancel">{{ t('common.cancel') }}</NButton>
        <NButton type="primary" :loading="loading" @click="emit('confirm')">
          {{ t('common.confirm') }}
        </NButton>
      </NSpace>
    </template>
  </NModal>
</template>
