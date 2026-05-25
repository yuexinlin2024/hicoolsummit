<script setup lang="ts">
/**
 * 双语录入（zh/en）。v-model 绑定 LangText={zh,en}，不可变更新（每次发出新对象）。
 * 业务后台所有可翻译字段统一用本组件，与后端 {zh,en} 契约对位。
 */
import { NInput } from 'naive-ui'
import type { LangText } from '@/types'
import { emptyLangText } from '@/utils/lang'

const props = withDefaults(
  defineProps<{
    modelValue?: LangText
    type?: 'text' | 'textarea'
    zhPlaceholder?: string
    enPlaceholder?: string
    disabled?: boolean
  }>(),
  {
    modelValue: () => emptyLangText(),
    type: 'text',
    zhPlaceholder: '中文',
    enPlaceholder: 'English',
    disabled: false,
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: LangText): void
}>()

function updateZh(value: string): void {
  emit('update:modelValue', { ...props.modelValue, zh: value })
}

function updateEn(value: string): void {
  emit('update:modelValue', { ...props.modelValue, en: value })
}
</script>

<template>
  <div class="bilingual-input">
    <div class="bilingual-input__row">
      <span class="bilingual-input__lang">中</span>
      <NInput
        :type="type"
        :value="modelValue.zh"
        :placeholder="zhPlaceholder"
        :disabled="disabled"
        clearable
        @update:value="updateZh"
      />
    </div>
    <div class="bilingual-input__row">
      <span class="bilingual-input__lang">EN</span>
      <NInput
        :type="type"
        :value="modelValue.en"
        :placeholder="enPlaceholder"
        :disabled="disabled"
        clearable
        @update:value="updateEn"
      />
    </div>
  </div>
</template>

<style scoped>
.bilingual-input {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  width: 100%;
}

.bilingual-input__row {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
}

.bilingual-input__lang {
  flex: 0 0 28px;
  height: 34px;
  line-height: 34px;
  text-align: center;
  font-size: 12px;
  color: var(--text-tertiary);
  background: var(--bg-subtle);
  border-radius: var(--radius-sm);
}
</style>
