<script setup lang="ts">
/**
 * AI 助手浮球面板（US-085）：模块显隐 + 阶段显隐覆盖 + 图标语义名 + 跳转链接。
 * 显隐/图标/跳转由 CMS 配置（对位 C 侧 AssistantFabData）。保存刷新 version。
 */
import { ref } from 'vue'
import { NButton, NCard, NForm, NFormItem, NInput, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getAssistantFab, saveAssistantFab } from '@/api/cms'
import type { AssistantFabConfig } from '@/types'
import ModuleVisibility from './ModuleVisibility.vue'
import {
  applyVisibilityDrafts,
  emptyStageVisibilityDrafts,
  visibilityDraftsFromConfig,
  type StageVisibilityDrafts,
} from './overrideUtils'

const emit = defineEmits<{ (e: 'saved', version: string): void }>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)

const moduleVisible = ref(true)
const icon = ref('')
const link = ref('')
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: AssistantFabConfig['overrides'] = {}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getAssistantFab()
    moduleVisible.value = cfg.visible
    icon.value = cfg.data.icon
    link.value = cfg.data.link
    baseOverrides = cfg.overrides
    visDrafts.value = visibilityDraftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const payload: AssistantFabConfig = {
      visible: moduleVisible.value,
      data: { icon: icon.value, link: link.value },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await saveAssistantFab(payload)
    naive.message?.success(t('cms.saved'))
    emit('saved', result.version)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}

void load()
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="4">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="panel">
      <ModuleVisibility v-model:visible="moduleVisible" v-model:drafts="visDrafts" :disabled="!canEdit()" />

      <NCard :title="t('cms.assistant.baseTitle')" size="small">
        <NForm label-placement="top">
          <NFormItem :label="t('cms.assistant.icon')">
            <NInput v-model:value="icon" :placeholder="t('cms.assistant.iconPlaceholder')" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.assistant.link')">
            <NInput v-model:value="link" :placeholder="t('cms.assistant.linkPlaceholder')" :disabled="!canEdit()" />
          </NFormItem>
        </NForm>
      </NCard>

      <NSpace>
        <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
          {{ t('common.save') }}
        </NButton>
      </NSpace>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.panel {
  max-width: 640px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
