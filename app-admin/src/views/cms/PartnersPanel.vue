<script setup lang="ts">
/**
 * 合作伙伴面板（US-085，§4.2.9）：模块显隐 + 阶段显隐覆盖 + 分组（row/grid-4）+ 多端 Logo 缩放。
 * 每个分组含 分组名 / 显示样式 / 显隐 + 一个伙伴列表（ModuleListEditor，Logo 空值文字占位）。
 * 分组可增删 / 上移下移 / 显隐；保存归一分组与组内伙伴 sortOrder 并刷新 version。
 */
import { computed, ref } from 'vue'
import { NButton, NCard, NFormItem, NSelect, NSpace, NSwitch } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText } from '@/utils/lang'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { getPartners, savePartners } from '@/api/cms'
import type { LangText, LogoScale, PartnerGroup, PartnersConfig, SponsorLogo } from '@/types'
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
const confirm = useConfirm()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)

const moduleVisible = ref(true)
const groups = ref<PartnerGroup[]>([])
const scale = ref<LogoScale>({ mobile: 1, mp: 1, pc: 1 })
const visDrafts = ref<StageVisibilityDrafts>(emptyStageVisibilityDrafts())
let baseOverrides: PartnersConfig['overrides'] = {}

const displayOptions = computed(() => [
  { label: t('cms.partners.displayRow'), value: 'row' },
  { label: t('cms.partners.displayGrid'), value: 'grid-4' },
])
const partnerFields = computed<ListFieldDef[]>(() => [
  { key: 'name', label: t('cms.partners.partnerName'), type: 'lang', required: true, inColumn: true },
  { key: 'logo', label: t('cms.partners.logo'), type: 'image', inColumn: true },
  { key: 'link', label: t('cms.partners.link'), type: 'text' },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getPartners()
    moduleVisible.value = cfg.visible
    groups.value = cfg.data.groups
    scale.value = { ...cfg.data.scale }
    baseOverrides = cfg.overrides
    visDrafts.value = visibilityDraftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function addGroup(): void {
  const group: PartnerGroup = {
    id: `pg-${Date.now()}`,
    groupName: emptyLangText(),
    display: 'row',
    partners: [],
    sortOrder: groups.value.length + 1,
    visible: true,
  }
  groups.value = [...groups.value, group]
}

async function removeGroup(index: number): Promise<void> {
  const ok = await confirm({ content: t('cms.partners.deleteGroupConfirm') })
  if (!ok) return
  groups.value = groups.value.filter((_, i) => i !== index)
}

function moveGroup(index: number, delta: number): void {
  const target = index + delta
  if (target < 0 || target >= groups.value.length) return
  const next = [...groups.value]
  const [moved] = next.splice(index, 1)
  next.splice(target, 0, moved)
  groups.value = next
}

function setGroupName(index: number, groupName: LangText): void {
  groups.value = groups.value.map((g, i) => (i === index ? { ...g, groupName } : g))
}
function setGroupDisplay(index: number, display: string): void {
  groups.value = groups.value.map((g, i) =>
    i === index ? { ...g, display: display as PartnerGroup['display'] } : g,
  )
}
function setGroupVisible(index: number, visible: boolean): void {
  groups.value = groups.value.map((g, i) => (i === index ? { ...g, visible } : g))
}
function setGroupPartners(index: number, partners: ListItem[]): void {
  const typed = partners as unknown as SponsorLogo[]
  groups.value = groups.value.map((g, i) => (i === index ? { ...g, partners: typed } : g))
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalizedGroups = groups.value.map((g, gi) => ({
      ...g,
      sortOrder: gi + 1,
      partners: g.partners.map((p, pi) => ({ ...p, sortOrder: pi + 1 })),
    }))
    const payload: PartnersConfig = {
      visible: moduleVisible.value,
      data: { groups: normalizedGroups, scale: scale.value },
      overrides: applyVisibilityDrafts(baseOverrides, visDrafts.value),
    }
    const result = await savePartners(payload)
    groups.value = normalizedGroups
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

      <NCard :title="t('cms.partners.groupsTitle')" size="small">
        <NSpace justify="end" class="panel__bar">
          <NButton size="small" :disabled="!canEdit()" @click="addGroup">{{ t('cms.partners.addGroup') }}</NButton>
        </NSpace>

        <NCard
          v-for="(group, index) in groups"
          :key="group.id"
          size="small"
          class="panel__group"
          :title="t('cms.partners.groupIndex', { index: index + 1 })"
        >
          <template #header-extra>
            <NSpace :size="4">
              <NButton size="tiny" :disabled="!canEdit() || index === 0" @click="moveGroup(index, -1)">↑</NButton>
              <NButton size="tiny" :disabled="!canEdit() || index === groups.length - 1" @click="moveGroup(index, 1)">↓</NButton>
              <NButton size="tiny" type="error" quaternary :disabled="!canEdit()" @click="removeGroup(index)">
                {{ t('common.delete') }}
              </NButton>
            </NSpace>
          </template>

          <NFormItem :label="t('cms.partners.groupName')" label-placement="top">
            <BilingualInput
              :model-value="group.groupName"
              :disabled="!canEdit()"
              @update:model-value="(v: LangText) => setGroupName(index, v)"
            />
          </NFormItem>
          <NFormItem :label="t('cms.partners.display')" label-placement="top">
            <NSelect
              :value="group.display"
              :options="displayOptions"
              :disabled="!canEdit()"
              @update:value="(v: string) => setGroupDisplay(index, v)"
            />
          </NFormItem>
          <NFormItem :label="t('cms.partners.groupVisible')" label-placement="top">
            <NSwitch
              :value="group.visible"
              :disabled="!canEdit()"
              @update:value="(v: boolean) => setGroupVisible(index, v)"
            />
          </NFormItem>
          <NFormItem :label="t('cms.partners.partners')" label-placement="top">
            <ModuleListEditor
              :model-value="group.partners as unknown as ListItem[]"
              :fields="partnerFields"
              :can-edit="canEdit()"
              :id-prefix="`pt-${index}`"
              :add-title="t('cms.partners.addPartner')"
              :edit-title="t('cms.partners.editPartner')"
              @update:model-value="(v: ListItem[]) => setGroupPartners(index, v)"
            />
          </NFormItem>
        </NCard>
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
  max-width: 800px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.panel__bar {
  width: 100%;
  margin-bottom: var(--space-3);
}

.panel__group {
  margin-bottom: var(--space-3);
}
</style>
