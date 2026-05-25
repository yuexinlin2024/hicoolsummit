<script setup lang="ts">
/**
 * 荣誉赞助面板（US-085）：模块显隐 + 阶段显隐覆盖 + 扁平赞助商 Logo 列表 + 多端 Logo 缩放比例。
 * Logo 空值时前台用名称文字占位。保存归一 sortOrder 刷新 version。
 */
import { computed, ref } from 'vue'
import { NButton, NCard, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getSponsors, saveSponsors } from '@/api/cms'
import type { LogoScale, SponsorLogo, SponsorsConfig } from '@/types'
import ModuleVisibility from './ModuleVisibility.vue'
import ModuleListEditor from './ModuleListEditor.vue'
import LogoScaleFields from './LogoScaleFields.vue'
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
const logos = ref<SponsorLogo[]>([])
const scale = ref<LogoScale>({ mobile: 1, mp: 1, pc: 1 })
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: SponsorsConfig['overrides'] = {}

const fields = computed<ListFieldDef[]>(() => [
  { key: 'name', label: t('cms.sponsors.name'), type: 'lang', required: true, inColumn: true },
  { key: 'logo', label: t('cms.sponsors.logo'), type: 'image', inColumn: true },
  { key: 'link', label: t('cms.sponsors.link'), type: 'text', placeholder: t('cms.sponsors.linkPlaceholder') },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getSponsors()
    moduleVisible.value = cfg.visible
    logos.value = cfg.data.logos
    scale.value = { ...cfg.data.scale }
    baseOverrides = cfg.overrides
    visDrafts.value = visibilityDraftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onLogosUpdate(value: ListItem[]): void {
  logos.value = value as unknown as SponsorLogo[]
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalized = logos.value.map((item, i) => ({ ...item, sortOrder: i + 1 }))
    const payload: SponsorsConfig = {
      visible: moduleVisible.value,
      data: { logos: normalized, scale: scale.value },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await saveSponsors(payload)
    logos.value = normalized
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

      <NCard :title="t('cms.sponsors.logosTitle')" size="small">
        <ModuleListEditor
          :model-value="logos as unknown as ListItem[]"
          :fields="fields"
          :can-edit="canEdit()"
          id-prefix="sp"
          :add-title="t('cms.sponsors.addTitle')"
          :edit-title="t('cms.sponsors.editTitle')"
          @update:model-value="onLogosUpdate"
        />
      </NCard>

      <LogoScaleFields v-model="scale" :disabled="!canEdit()" />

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
