<script setup lang="ts">
/**
 * 媒体报道面板（US-085）：模块显隐 + 阶段显隐覆盖 + 传播数据组 + 图卡列表（视频卡 / 图文卡）。
 * 数据组 / 图卡各用一个 ModuleListEditor；图卡 video=true 为视频卡。保存归一 sortOrder 刷新 version。
 */
import { computed, ref } from 'vue'
import { NButton, NCard, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getMedia, saveMedia } from '@/api/cms'
import type { ImpactStat, MediaCard, MediaConfig } from '@/types'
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
const stats = ref<ImpactStat[]>([])
const cards = ref<MediaCard[]>([])
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: MediaConfig['overrides'] = {}

const statFields = computed<ListFieldDef[]>(() => [
  { key: 'value', label: t('cms.media.statValue'), type: 'text', required: true, inColumn: true },
  { key: 'label', label: t('cms.media.statLabel'), type: 'lang', required: true, inColumn: true },
])
const cardFields = computed<ListFieldDef[]>(() => [
  { key: 'title', label: t('cms.media.cardTitle'), type: 'lang', required: true, inColumn: true },
  { key: 'video', label: t('cms.media.video'), type: 'switch', inColumn: true },
  { key: 'image', label: t('cms.media.image'), type: 'image', inColumn: true },
  { key: 'desc', label: t('cms.media.desc'), type: 'lang', textarea: true },
  { key: 'link', label: t('cms.media.link'), type: 'text', placeholder: t('cms.media.linkPlaceholder') },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getMedia()
    moduleVisible.value = cfg.visible
    stats.value = cfg.data.stats
    cards.value = cfg.data.cards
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
function onCardsUpdate(value: ListItem[]): void {
  cards.value = value as unknown as MediaCard[]
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalizedStats = stats.value.map((s, i) => ({ ...s, sortOrder: i + 1 }))
    const normalizedCards = cards.value.map((c, i) => ({ ...c, sortOrder: i + 1 }))
    const payload: MediaConfig = {
      visible: moduleVisible.value,
      data: { stats: normalizedStats, cards: normalizedCards },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await saveMedia(payload)
    stats.value = normalizedStats
    cards.value = normalizedCards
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

      <NCard :title="t('cms.media.statsTitle')" size="small">
        <ModuleListEditor
          :model-value="stats as unknown as ListItem[]"
          :fields="statFields"
          :can-edit="canEdit()"
          id-prefix="mst"
          :add-title="t('cms.media.addStat')"
          :edit-title="t('cms.media.editStat')"
          @update:model-value="onStatsUpdate"
        />
      </NCard>

      <NCard :title="t('cms.media.cardsTitle')" size="small">
        <ModuleListEditor
          :model-value="cards as unknown as ListItem[]"
          :fields="cardFields"
          :can-edit="canEdit()"
          id-prefix="mc"
          :add-title="t('cms.media.addCard')"
          :edit-title="t('cms.media.editCard')"
          @update:model-value="onCardsUpdate"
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
