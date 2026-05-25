<script setup lang="ts">
/**
 * 峰会影响力面板（US-085）：模块显隐 + 阶段显隐覆盖 + 简介文案 + 6 数据卡 + 赛道列表。
 * 数据卡 / 赛道各用一个 ModuleListEditor（增删排序显隐）；保存归一 sortOrder 并刷新 version。
 */
import { computed, ref } from 'vue'
import { NButton, NCard, NFormItem, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText } from '@/utils/lang'
import { useAuthStore } from '@/stores/auth'
import { getImpact, saveImpact } from '@/api/cms'
import type { ImpactConfig, ImpactStat, ImpactTrack } from '@/types'
import type { LangText } from '@/types'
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
const note = ref<LangText>(emptyLangText())
const stats = ref<ImpactStat[]>([])
const tracks = ref<ImpactTrack[]>([])
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: ImpactConfig['overrides'] = {}

const statFields = computed<ListFieldDef[]>(() => [
  { key: 'value', label: t('cms.impact.statValue'), type: 'text', required: true, inColumn: true, placeholder: t('cms.impact.statValuePlaceholder') },
  { key: 'label', label: t('cms.impact.statLabel'), type: 'lang', required: true, inColumn: true },
])
const trackFields = computed<ListFieldDef[]>(() => [
  { key: 'text', label: t('cms.impact.trackText'), type: 'lang', required: true, inColumn: true },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getImpact()
    moduleVisible.value = cfg.visible
    note.value = cfg.data.note
    stats.value = cfg.data.stats
    tracks.value = cfg.data.tracks
    baseOverrides = cfg.overrides
    visDrafts.value = visibilityDraftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onStatsUpdate(value: ListItem[]): void {
  stats.value = value as unknown as ImpactStat[]
}
function onTracksUpdate(value: ListItem[]): void {
  tracks.value = value as unknown as ImpactTrack[]
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalizedStats = stats.value.map((s, i) => ({ ...s, sortOrder: i + 1 }))
    const normalizedTracks = tracks.value.map((tk, i) => ({ ...tk, sortOrder: i + 1 }))
    const payload: ImpactConfig = {
      visible: moduleVisible.value,
      data: { note: note.value, stats: normalizedStats, tracks: normalizedTracks },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await saveImpact(payload)
    stats.value = normalizedStats
    tracks.value = normalizedTracks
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

      <NCard :title="t('cms.impact.noteTitle')" size="small">
        <NFormItem :label="t('cms.impact.note')" label-placement="top">
          <BilingualInput v-model="note" type="textarea" :disabled="!canEdit()" />
        </NFormItem>
      </NCard>

      <NCard :title="t('cms.impact.statsTitle')" size="small">
        <ModuleListEditor
          :model-value="stats as unknown as ListItem[]"
          :fields="statFields"
          :can-edit="canEdit()"
          id-prefix="st"
          :add-title="t('cms.impact.addStat')"
          :edit-title="t('cms.impact.editStat')"
          @update:model-value="onStatsUpdate"
        />
      </NCard>

      <NCard :title="t('cms.impact.tracksTitle')" size="small">
        <ModuleListEditor
          :model-value="tracks as unknown as ListItem[]"
          :fields="trackFields"
          :can-edit="canEdit()"
          id-prefix="tk"
          :add-title="t('cms.impact.addTrack')"
          :edit-title="t('cms.impact.editTrack')"
          @update:model-value="onTracksUpdate"
        />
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
  max-width: 760px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
