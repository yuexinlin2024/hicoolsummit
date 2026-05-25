<script setup lang="ts">
/**
 * Hero 配置面板（US-084 AC2/AC3）：基础配置（富文本主标题 / 副标题 / 日期 / 地点 / 背景 / 装饰图 / CTA）
 * + 三阶段覆盖（按字段勾选式浅覆盖，仅写运营实际勾选的字段，对位 C 侧 overrides[stage].data）。
 * 双语字段走 BilingualInput，图片走 ImageUpload；保存刷新 version。编辑按 cms.save 闸控。
 */
import { ref } from 'vue'
import {
  NButton,
  NCard,
  NCheckbox,
  NCollapse,
  NCollapseItem,
  NDivider,
  NForm,
  NFormItem,
  NInput,
  NSpace,
  NSwitch,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, ErrorState, ImageUpload } from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText } from '@/utils/lang'
import { useAuthStore } from '@/stores/auth'
import { getHeroConfig, saveHeroConfig } from '@/api/cms'
import type { HeroConfig, HeroCta, HeroData, HeroStageOverride, OperatingStage } from '@/types'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)

/** 勾选式阶段覆盖草稿：每个字段一个「是否覆盖」开关 + 覆盖值。 */
interface OverrideDraft {
  enabled: boolean
  overrideVisible: boolean
  visible: boolean
  overrideTitle: boolean
  title: ReturnType<typeof emptyLangText>
  overrideCta: boolean
  cta: HeroCta
}

const STAGES: OperatingStage[] = ['promotion', 'recruitment', 'sprint']

function defaultCta(): HeroCta {
  return { text: emptyLangText(), link: '', visible: true }
}

function emptyHeroData(): HeroData {
  return {
    title: emptyLangText(),
    subtitle: emptyLangText(),
    date: emptyLangText(),
    location: emptyLangText(),
    background: '',
    decorImage: '',
    cta: defaultCta(),
  }
}

const heroVisible = ref(true)
const data = ref<HeroData>(emptyHeroData())
const drafts = ref<Record<OperatingStage, OverrideDraft>>(buildEmptyDrafts())

function buildEmptyDrafts(): Record<OperatingStage, OverrideDraft> {
  const make = (): OverrideDraft => ({
    enabled: false,
    overrideVisible: false,
    visible: true,
    overrideTitle: false,
    title: emptyLangText(),
    overrideCta: false,
    cta: defaultCta(),
  })
  return { promotion: make(), recruitment: make(), sprint: make() }
}

/** 把 HeroConfig.overrides 还原为可编辑草稿。 */
function draftsFromConfig(cfg: HeroConfig): Record<OperatingStage, OverrideDraft> {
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
    if (ov.data?.cta) {
      draft.overrideCta = true
      draft.cta = { text: { ...ov.data.cta.text }, link: ov.data.cta.link, visible: ov.data.cta.visible }
    }
  })
  return result
}

/** 把草稿编译回 HeroConfig.overrides（仅写已勾选字段）。 */
function overridesFromDrafts(): HeroConfig['overrides'] {
  const overrides: HeroConfig['overrides'] = {}
  STAGES.forEach((stage) => {
    const draft = drafts.value[stage]
    if (!draft.enabled) return
    const ov: HeroStageOverride = {}
    if (draft.overrideVisible) ov.visible = draft.visible
    const partial: Partial<HeroData> = {}
    if (draft.overrideTitle) partial.title = draft.title
    if (draft.overrideCta) partial.cta = draft.cta
    if (Object.keys(partial).length > 0) ov.data = partial
    overrides[stage] = ov
  })
  return overrides
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const cfg = await getHeroConfig()
    heroVisible.value = cfg.visible
    data.value = { ...emptyHeroData(), ...cfg.data, cta: { ...defaultCta(), ...cfg.data.cta } }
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
    const payload: HeroConfig = {
      visible: heroVisible.value,
      data: data.value,
      overrides: overridesFromDrafts(),
    }
    const result = await saveHeroConfig(payload)
    naive.message?.success(t('cms.saved'))
    emit('saved', result.version)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（实例创建即触发）：NTabs animated 下惰性激活的面板，
// onMounted 在 tab 切换过渡中不稳定，故不依赖 mount 钩子。
void load()
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="hero-panel">
      <NForm label-placement="top">
        <NFormItem :label="t('cms.hero.visible')">
          <NSwitch v-model:value="heroVisible" :disabled="!canEdit()" />
        </NFormItem>

        <NCard :title="t('cms.hero.baseTitle')" size="small" class="hero-panel__card">
          <NFormItem :label="t('cms.hero.title')">
            <BilingualInput v-model="data.title" type="textarea" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.hero.subtitle')">
            <BilingualInput v-model="data.subtitle" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.hero.date')">
            <BilingualInput v-model="data.date" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.hero.location')">
            <BilingualInput v-model="data.location" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.hero.background')">
            <NInput
              v-model:value="data.background"
              :placeholder="t('cms.hero.backgroundPlaceholder')"
              :disabled="!canEdit()"
            />
          </NFormItem>
          <NFormItem :label="t('cms.hero.decorImage')">
            <ImageUpload v-model="data.decorImage" :disabled="!canEdit()" />
          </NFormItem>

          <NDivider class="hero-panel__divider">{{ t('cms.hero.cta') }}</NDivider>
          <NFormItem :label="t('cms.hero.ctaVisible')">
            <NSwitch v-model:value="data.cta.visible" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.hero.ctaText')">
            <BilingualInput v-model="data.cta.text" :disabled="!canEdit()" />
          </NFormItem>
          <NFormItem :label="t('cms.hero.ctaLink')">
            <NInput v-model:value="data.cta.link" :disabled="!canEdit()" />
          </NFormItem>
        </NCard>

        <NCard :title="t('cms.hero.overrideTitle')" size="small" class="hero-panel__card">
          <p class="hero-panel__hint">{{ t('cms.hero.overrideHint') }}</p>
          <NCollapse>
            <NCollapseItem
              v-for="stage in STAGES"
              :key="stage"
              :title="t(`cms.stage.${stage}`)"
              :name="stage"
            >
              <NSpace vertical :size="12">
                <NCheckbox v-model:checked="drafts[stage].enabled" :disabled="!canEdit()">
                  {{ t('cms.hero.overrideEnable') }}
                </NCheckbox>

                <template v-if="drafts[stage].enabled">
                  <div class="hero-panel__ovrow">
                    <NCheckbox v-model:checked="drafts[stage].overrideVisible" :disabled="!canEdit()">
                      {{ t('cms.hero.overrideVisible') }}
                    </NCheckbox>
                    <NSwitch
                      v-if="drafts[stage].overrideVisible"
                      v-model:value="drafts[stage].visible"
                      :disabled="!canEdit()"
                    />
                  </div>

                  <div class="hero-panel__ovfield">
                    <NCheckbox v-model:checked="drafts[stage].overrideTitle" :disabled="!canEdit()">
                      {{ t('cms.hero.overrideTitleField') }}
                    </NCheckbox>
                    <BilingualInput
                      v-if="drafts[stage].overrideTitle"
                      v-model="drafts[stage].title"
                      type="textarea"
                      :disabled="!canEdit()"
                    />
                  </div>

                  <div class="hero-panel__ovfield">
                    <NCheckbox v-model:checked="drafts[stage].overrideCta" :disabled="!canEdit()">
                      {{ t('cms.hero.overrideCta') }}
                    </NCheckbox>
                    <NSpace v-if="drafts[stage].overrideCta" vertical :size="8">
                      <NSwitch v-model:value="drafts[stage].cta.visible" :disabled="!canEdit()">
                        <template #checked>{{ t('cms.hero.ctaVisible') }}</template>
                        <template #unchecked>{{ t('cms.hero.ctaVisible') }}</template>
                      </NSwitch>
                      <BilingualInput v-model="drafts[stage].cta.text" :disabled="!canEdit()" />
                      <NInput
                        v-model:value="drafts[stage].cta.link"
                        :placeholder="t('cms.hero.ctaLink')"
                        :disabled="!canEdit()"
                      />
                    </NSpace>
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
.hero-panel {
  max-width: 720px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.hero-panel__card {
  margin-bottom: var(--space-4);
}

.hero-panel__divider {
  margin: var(--space-2) 0;
}

.hero-panel__hint {
  margin: 0 0 var(--space-3);
  color: var(--text-secondary);
  font-size: 13px;
}

.hero-panel__ovrow {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.hero-panel__ovfield {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}
</style>
