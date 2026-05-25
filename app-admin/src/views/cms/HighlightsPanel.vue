<script setup lang="ts">
/**
 * 峰会亮点面板（US-085）：模块显隐 + 阶段显隐覆盖 + 图文卡列表（标题 / 简介 / 图片，增删排序显隐）。
 * 列表用 ModuleListEditor（schema 驱动）；保存整表覆盖并归一 sortOrder，刷新 version。编辑按 cms.save 闸控。
 */
import { computed, ref } from 'vue'
import { NButton, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getHighlights, saveHighlights } from '@/api/cms'
import type { HighlightItem, HighlightsConfig } from '@/types'
import ModuleVisibility from './ModuleVisibility.vue'
import ModuleListEditor from './ModuleListEditor.vue'
import type { ListFieldDef, ListItem } from './listEditor'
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
const items = ref<HighlightItem[]>([])
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: HighlightsConfig['overrides'] = {}

const fields = computed<ListFieldDef[]>(() => [
  { key: 'title', label: t('cms.highlights.cardTitle'), type: 'lang', required: true, inColumn: true },
  { key: 'desc', label: t('cms.highlights.desc'), type: 'lang', textarea: true },
  { key: 'image', label: t('cms.highlights.image'), type: 'image', inColumn: true },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getHighlights()
    moduleVisible.value = cfg.visible
    items.value = cfg.data.items
    baseOverrides = cfg.overrides
    visDrafts.value = visibilityDraftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onItemsUpdate(value: ListItem[]): void {
  items.value = value as unknown as HighlightItem[]
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalized = items.value.map((item, i) => ({ ...item, sortOrder: i + 1 }))
    const payload: HighlightsConfig = {
      visible: moduleVisible.value,
      data: { items: normalized },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await saveHighlights(payload)
    items.value = normalized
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
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="panel">
      <ModuleVisibility v-model:visible="moduleVisible" v-model:drafts="visDrafts" :disabled="!canEdit()" />
      <ModuleListEditor
        :model-value="items as unknown as ListItem[]"
        :fields="fields"
        :can-edit="canEdit()"
        id-prefix="hl"
        :add-title="t('cms.highlights.addTitle')"
        :edit-title="t('cms.highlights.editTitle')"
        @update:model-value="onItemsUpdate"
      />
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
  max-width: 760px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
