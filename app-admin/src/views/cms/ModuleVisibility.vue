<script setup lang="ts">
/**
 * 模块显隐 + 阶段显隐覆盖（US-085 共用）：模块显示开关 + 三阶段「是否覆盖显隐 + 覆盖值」。
 * 与 C 侧 overrides[stage].visible 对位（勾选式浅覆盖）。v-model:visible + v-model:drafts。
 */
import { NCard, NCheckbox, NSpace, NSwitch } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { OPERATING_STAGES, type StageVisibilityDrafts } from './overrideUtils'

const props = withDefaults(
  defineProps<{
    visible: boolean
    drafts: StageVisibilityDrafts
    disabled?: boolean
  }>(),
  { disabled: false },
)

const emit = defineEmits<{
  (e: 'update:visible', value: boolean): void
  (e: 'update:drafts', value: StageVisibilityDrafts): void
}>()

const { t } = useI18n()

const STAGES = OPERATING_STAGES

function setOverride(stage: (typeof STAGES)[number], override: boolean): void {
  emit('update:drafts', { ...props.drafts, [stage]: { ...props.drafts[stage], override } })
}

function setVisible(stage: (typeof STAGES)[number], visible: boolean): void {
  emit('update:drafts', { ...props.drafts, [stage]: { ...props.drafts[stage], visible } })
}
</script>

<template>
  <NCard :title="t('cms.module.baseTitle')" size="small" class="module-visibility">
    <NSpace align="center" :size="12">
      <span class="module-visibility__label">{{ t('cms.module.visible') }}</span>
      <NSwitch
        :value="visible"
        :disabled="disabled"
        @update:value="(v: boolean) => emit('update:visible', v)"
      />
    </NSpace>

    <p class="module-visibility__hint">{{ t('cms.module.overrideHint') }}</p>
    <div class="module-visibility__stages">
      <div v-for="stage in STAGES" :key="stage" class="module-visibility__row">
        <NCheckbox
          :checked="drafts[stage].override"
          :disabled="disabled"
          @update:checked="(v: boolean) => setOverride(stage, v)"
        >
          {{ t('cms.module.overrideStage', { stage: t(`cms.stage.${stage}`) }) }}
        </NCheckbox>
        <NSwitch
          v-if="drafts[stage].override"
          :value="drafts[stage].visible"
          :disabled="disabled"
          size="small"
          @update:value="(v: boolean) => setVisible(stage, v)"
        >
          <template #checked>{{ t('cms.module.on') }}</template>
          <template #unchecked>{{ t('cms.module.off') }}</template>
        </NSwitch>
      </div>
    </div>
  </NCard>
</template>

<style scoped>
.module-visibility {
  margin-bottom: var(--space-4);
}

.module-visibility__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.module-visibility__hint {
  margin: var(--space-3) 0 var(--space-2);
  color: var(--text-secondary);
  font-size: 13px;
}

.module-visibility__stages {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.module-visibility__row {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}
</style>
