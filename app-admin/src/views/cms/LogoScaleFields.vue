<script setup lang="ts">
/**
 * 多端 Logo 缩放比例（荣誉赞助 / 合作伙伴共用，US-085）：移动端 / 小程序端 / PC 端三个倍率。
 * v-model 绑定 LogoScale，不可变更新（每次发新对象）。
 */
import { NCard, NInputNumber, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import type { LogoScale } from '@/types'

const props = withDefaults(
  defineProps<{
    modelValue: LogoScale
    disabled?: boolean
  }>(),
  { disabled: false },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: LogoScale): void
}>()

const { t } = useI18n()

function setScale(key: keyof LogoScale, value: number | null): void {
  emit('update:modelValue', { ...props.modelValue, [key]: value ?? 1 })
}
</script>

<template>
  <NCard :title="t('cms.scale.title')" size="small">
    <p class="logo-scale__hint">{{ t('cms.scale.hint') }}</p>
    <NSpace :size="16" wrap>
      <div class="logo-scale__field">
        <label class="logo-scale__label">{{ t('cms.scale.mobile') }}</label>
        <NInputNumber
          :value="modelValue.mobile"
          :min="0.1"
          :max="3"
          :step="0.1"
          :disabled="disabled"
          @update:value="(v: number | null) => setScale('mobile', v)"
        />
      </div>
      <div class="logo-scale__field">
        <label class="logo-scale__label">{{ t('cms.scale.mp') }}</label>
        <NInputNumber
          :value="modelValue.mp"
          :min="0.1"
          :max="3"
          :step="0.1"
          :disabled="disabled"
          @update:value="(v: number | null) => setScale('mp', v)"
        />
      </div>
      <div class="logo-scale__field">
        <label class="logo-scale__label">{{ t('cms.scale.pc') }}</label>
        <NInputNumber
          :value="modelValue.pc"
          :min="0.1"
          :max="3"
          :step="0.1"
          :disabled="disabled"
          @update:value="(v: number | null) => setScale('pc', v)"
        />
      </div>
    </NSpace>
  </NCard>
</template>

<style scoped>
.logo-scale__hint {
  margin: 0 0 var(--space-3);
  color: var(--text-secondary);
  font-size: 13px;
}

.logo-scale__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.logo-scale__label {
  font-size: 13px;
  color: var(--text-secondary);
}
</style>
