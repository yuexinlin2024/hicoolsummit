<script setup lang="ts">
/**
 * 领票通知横幅面板（US-085 / US-116）：基础配置（标题 / 内容 / 跳转 / 图标 / 背景）
 * + 字段级阶段覆盖（显隐 / 标题 / 内容，勾选式浅覆盖，对位 C 侧 overrides[stage].data）。
 * §3.2.3：招募/冲刺期默认展示、宣传期默认隐藏（由 overrides 配置）。保存刷新 version。
 */
import { ref } from 'vue'
import {
  NButton,
  NCard,
  NCheckbox,
  NCollapse,
  NCollapseItem,
  NForm,
  NFormItem,
  NInput,
  NSpace,
  NSwitch,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText } from '@/utils/lang'
import { useAuthStore } from '@/stores/auth'
import { getTicketNotify, saveTicketNotify } from '@/api/cms'
import type { LangText, OperatingStage, TicketNotifyConfig, TicketNotifyData } from '@/types'
import { OPERATING_STAGES } from './overrideUtils'

const emit = defineEmits<{ (e: 'saved', version: string): void }>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)

const STAGES = OPERATING_STAGES

/** 字段级阶段覆盖草稿。 */
interface OverrideDraft {
  enabled: boolean
  overrideVisible: boolean
  visible: boolean
  overrideTitle: boolean
  title: LangText
  overrideText: boolean
  text: LangText
}

const moduleVisible = ref(true)
const data = ref<TicketNotifyData>(emptyData())
const drafts = ref<Record<OperatingStage, OverrideDraft>>(buildEmptyDrafts())

function emptyData(): TicketNotifyData {
  return { title: emptyLangText(), text: emptyLangText(), link: '', icon: '', background: '' }
}

function buildEmptyDrafts(): Record<OperatingStage, OverrideDraft> {
  const make = (): OverrideDraft => ({
    enabled: false,
    overrideVisible: false,
    visible: true,
    overrideTitle: false,
    title: emptyLangText(),
    overrideText: false,
    text: emptyLangText(),
  })
  return { promotion: make(), recruitment: make(), sprint: make() }
}

function draftsFromConfig(cfg: TicketNotifyConfig): Record<OperatingStage, OverrideDraft> {
  const result = buildEmptyDrafts()
  STAGES.forEach((stage) => {
    const ov = cfg.overrides[stage]
    if (!ov) return
    const draft = result[stage]
    draft.enabled = true
    if (ov.visible !== undefined) {
      draft.overrideVisible = true
      draft.visible = ov.visible
    }
    if (ov.data?.title) {
      draft.overrideTitle = true
      draft.title = { ...ov.data.title }
    }
    if (ov.data?.text) {
      draft.overrideText = true
      draft.text = { ...ov.data.text }
    }
  })
  return result
}

function overridesFromDrafts(): TicketNotifyConfig['overrides'] {
  const overrides: TicketNotifyConfig['overrides'] = {}
  STAGES.forEach((stage) => {
    const draft = drafts.value[stage]
    if (!draft.enabled) return
    const ov: { visible?: boolean; data?: Partial<TicketNotifyData> } = {}
    if (draft.overrideVisible) ov.visible = draft.visible
    const partial: Partial<TicketNotifyData> = {}
    if (draft.overrideTitle) partial.title = draft.title
    if (draft.overrideText) partial.text = draft.text
    if (Object.keys(partial).length > 0) ov.data = partial
    overrides[stage] = ov
  })
  return overrides
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getTicketNotify()
    moduleVisible.value = cfg.visible
    data.value = { ...emptyData(), ...cfg.data }
    drafts.value = draftsFromConfig(cfg)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const payload: TicketNotifyConfig = {
      visible: moduleVisible.value,
      data: data.value,
      overrides: overridesFromDrafts(),
    }
    const result = await saveTicketNotify(payload)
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
      <NForm label-placement="top">
        <NFormItem :label="t('cms.ticketNotify.visible')">
          <NSwitch v-model:value="moduleVisible" :disabled="!canEdit()" />
        </NFormItem>

        <NCard :title="t('cms.ticketNotify.baseTitle')" size="small" class="panel__card">
          <NFormItem :label="t('cms.ticketNotify.title')">
            <BilingualInput v-model="data.title" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.ticketNotify.text')">
            <BilingualInput v-model="data.text" type="textarea" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.ticketNotify.link')">
            <NInput v-model:value="data.link" :placeholder="t('cms.ticketNotify.linkPlaceholder')" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.ticketNotify.icon')">
            <NInput v-model:value="data.icon" :placeholder="t('cms.ticketNotify.iconPlaceholder')" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.ticketNotify.background')">
            <NInput v-model:value="data.background" :placeholder="t('cms.ticketNotify.backgroundPlaceholder')" :disabled="!canEdit()" />
          </NFormItem>
        </NCard>

        <NCard :title="t('cms.module.overrideCardTitle')" size="small" class="panel__card">
          <p class="panel__hint">{{ t('cms.ticketNotify.overrideHint') }}</p>
          <NCollapse>
            <NCollapseItem
              v-for="stage in STAGES"
              :key="stage"
              :title="t(`cms.stage.${stage}`)"
              :name="stage"
            >
              <NSpace vertical :size="12">
                <NCheckbox v-model:checked="drafts[stage].enabled" :disabled="!canEdit()">
                  {{ t('cms.module.overrideEnable') }}
                </NCheckbox>

                <template v-if="drafts[stage].enabled">
                  <div class="panel__ovrow">
                    <NCheckbox v-model:checked="drafts[stage].overrideVisible" :disabled="!canEdit()">
                      {{ t('cms.module.overrideVisibleField') }}
                    </NCheckbox>
                    <NSwitch
                      v-if="drafts[stage].overrideVisible"
                      v-model:value="drafts[stage].visible"
                      :disabled="!canEdit()"
                    />
                  </div>

                  <div class="panel__ovfield">
                    <NCheckbox v-model:checked="drafts[stage].overrideTitle" :disabled="!canEdit()">
                      {{ t('cms.ticketNotify.overrideTitleField') }}
                    </NCheckbox>
                    <BilingualInput
                      v-if="drafts[stage].overrideTitle"
                      v-model="drafts[stage].title"
                      :disabled="!canEdit()"
                    />
                  </div>

                  <div class="panel__ovfield">
                    <NCheckbox v-model:checked="drafts[stage].overrideText" :disabled="!canEdit()">
                      {{ t('cms.ticketNotify.overrideTextField') }}
                    </NCheckbox>
                    <BilingualInput
                      v-if="drafts[stage].overrideText"
                      v-model="drafts[stage].text"
                      type="textarea"
                      :disabled="!canEdit()"
                    />
                  </div>
                </template>
              </NSpace>
            </NCollapseItem>
          </NCollapse>
        </NCard>

        <NSpace>
          <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
            {{ t('common.save') }}
          </NButton>
        </NSpace>
      </NForm>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.panel {
  max-width: 720px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.panel__card {
  margin-bottom: var(--space-4);
}

.panel__hint {
  margin: 0 0 var(--space-3);
  color: var(--text-secondary);
  font-size: 13px;
}

.panel__ovrow {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.panel__ovfield {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}
</style>
