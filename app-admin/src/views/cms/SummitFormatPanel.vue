<script setup lang="ts">
/**
 * 峰会活动 Tab 面板（US-085）：模块显隐 + 阶段显隐覆盖 + 多 Tab（list/tags）+ 底部场馆导览图。
 * 每个 Tab 含 名称 / 展示样式 / 引导说明 + 一个条目列表（ModuleListEditor）；Tab 可增删 / 上移下移。
 * 保存归一各 Tab 内条目 sortOrder 并刷新 version。
 */
import { computed, ref } from 'vue'
import { NButton, NCard, NFormItem, NInput, NSelect, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, ErrorState, ImageUpload } from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText } from '@/utils/lang'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { getSummitFormat, saveSummitFormat } from '@/api/cms'
import type {
  LangText,
  SummitFormatConfig,
  SummitFormatItem,
  SummitFormatTab,
} from '@/types'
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
const confirm = useConfirm()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)

const moduleVisible = ref(true)
const tabs = ref<SummitFormatTab[]>([])
const venueMap = ref<{ image: string; link: string }>({ image: '', link: '' })
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: SummitFormatConfig['overrides'] = {}

const displayOptions = computed(() => [
  { label: t('cms.summitFormat.displayList'), value: 'list' },
  { label: t('cms.summitFormat.displayTags'), value: 'tags' },
])
const itemFields = computed<ListFieldDef[]>(() => [
  { key: 'title', label: t('cms.summitFormat.itemTitle'), type: 'lang', required: true, inColumn: true },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getSummitFormat()
    moduleVisible.value = cfg.visible
    tabs.value = cfg.data.tabs
    venueMap.value = { ...cfg.data.venueMap }
    baseOverrides = cfg.overrides
    visDrafts.value = visibilityDraftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function addTab(): void {
  const tab: SummitFormatTab = {
    id: `sf-${Date.now()}`,
    name: emptyLangText(),
    display: 'list',
    note: emptyLangText(),
    items: [],
  }
  tabs.value = [...tabs.value, tab]
}

async function removeTab(index: number): Promise<void> {
  const ok = await confirm({ content: t('cms.summitFormat.deleteTabConfirm') })
  if (!ok) return
  tabs.value = tabs.value.filter((_, i) => i !== index)
}

function moveTab(index: number, delta: number): void {
  const target = index + delta
  if (target < 0 || target >= tabs.value.length) return
  const next = [...tabs.value]
  const [moved] = next.splice(index, 1)
  next.splice(target, 0, moved)
  tabs.value = next
}

function setTabName(index: number, name: LangText): void {
  tabs.value = tabs.value.map((tab, i) => (i === index ? { ...tab, name } : tab))
}
function setTabDisplay(index: number, display: string): void {
  tabs.value = tabs.value.map((tab, i) =>
    i === index ? { ...tab, display: display as SummitFormatTab['display'] } : tab,
  )
}
function setTabNote(index: number, note: LangText): void {
  tabs.value = tabs.value.map((tab, i) => (i === index ? { ...tab, note } : tab))
}
function setTabItems(index: number, items: ListItem[]): void {
  const typed = items as unknown as SummitFormatItem[]
  tabs.value = tabs.value.map((tab, i) => (i === index ? { ...tab, items: typed } : tab))
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalizedTabs = tabs.value.map((tab) => ({
      ...tab,
      items: tab.items.map((item, i) => ({ ...item, sortOrder: i + 1 })),
    }))
    const payload: SummitFormatConfig = {
      visible: moduleVisible.value,
      data: { tabs: normalizedTabs, venueMap: venueMap.value },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await saveSummitFormat(payload)
    tabs.value = normalizedTabs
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
  <ContentSkeleton :loading="loading" :rows="7">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="panel">
      <ModuleVisibility v-model:visible="moduleVisible" v-model:drafts="visDrafts" :disabled="!canEdit()" />

      <NCard :title="t('cms.summitFormat.tabsTitle')" size="small">
        <NSpace justify="end" class="panel__bar">
          <NButton size="small" :disabled="!canEdit()" @click="addTab">{{ t('cms.summitFormat.addTab') }}</NButton>
        </NSpace>

        <NCard
          v-for="(tab, index) in tabs"
          :key="tab.id"
          size="small"
          class="panel__tab"
          :title="t('cms.summitFormat.tabIndex', { index: index + 1 })"
        >
          <template #header-extra>
            <NSpace :size="4">
              <NButton size="tiny" :disabled="!canEdit() || index === 0" @click="moveTab(index, -1)">↑</NButton>
              <NButton size="tiny" :disabled="!canEdit() || index === tabs.length - 1" @click="moveTab(index, 1)">↓</NButton>
              <NButton size="tiny" type="error" quaternary :disabled="!canEdit()" @click="removeTab(index)">
                {{ t('common.delete') }}
              </NButton>
            </NSpace>
          </template>

          <NFormItem :label="t('cms.summitFormat.tabName')" label-placement="top">
            <BilingualInput
              :model-value="tab.name"
              :disabled="!canEdit()"
              @update:model-value="(v: LangText) => setTabName(index, v)"
            />
          </NFormItem>
          <NFormItem :label="t('cms.summitFormat.display')" label-placement="top">
            <NSelect
              :value="tab.display"
              :options="displayOptions"
              :disabled="!canEdit()"
              @update:value="(v: string) => setTabDisplay(index, v)"
            />
          </NFormItem>
          <NFormItem :label="t('cms.summitFormat.note')" label-placement="top">
            <BilingualInput
              :model-value="tab.note"
              type="textarea"
              :disabled="!canEdit()"
              @update:model-value="(v: LangText) => setTabNote(index, v)"
            />
          </NFormItem>
          <NFormItem :label="t('cms.summitFormat.items')" label-placement="top">
            <ModuleListEditor
              :model-value="tab.items as unknown as ListItem[]"
              :fields="itemFields"
              :can-edit="canEdit()"
              :id-prefix="`sfi-${index}`"
              :add-title="t('cms.summitFormat.addItem')"
              :edit-title="t('cms.summitFormat.editItem')"
              @update:model-value="(v: ListItem[]) => setTabItems(index, v)"
            />
          </NFormItem>
        </NCard>
      </NCard>

      <NCard :title="t('cms.summitFormat.venueMapTitle')" size="small">
        <NFormItem :label="t('cms.summitFormat.venueMapImage')" label-placement="top">
          <ImageUpload v-model="venueMap.image" :disabled="!canEdit()" />
        </NFormItem>
        <NFormItem :label="t('cms.summitFormat.venueMapLink')" label-placement="top">
          <NInput v-model:value="venueMap.link" :placeholder="t('cms.summitFormat.venueMapLinkPlaceholder')" :disabled="!canEdit()" />
        </NFormItem>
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
  max-width: 800px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.panel__bar {
  width: 100%;
  margin-bottom: var(--space-3);
}

.panel__tab {
  margin-bottom: var(--space-3);
}
</style>
