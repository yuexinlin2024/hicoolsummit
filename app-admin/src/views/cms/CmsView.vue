<script setup lang="ts">
/**
 * 首页 CMS 配置：阶段 / Hero / 快捷入口（US-084）+ 亮点 / 影响力 / 活动 Tab / 嘉宾 / 媒体 /
 * 荣誉赞助 / 合作伙伴 / AI 浮球 / 领票通知横幅 / 底部导航（US-085）共一组 NTabs。
 * 页头展示当前版本号与阶段；任一面板保存成功后刷新版本展示（保存刷新 version）。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getCmsMeta } from '@/api/cms'
import type { OperatingStage } from '@/types'
import StagePanel from './StagePanel.vue'
import HeroPanel from './HeroPanel.vue'
import QuickNavPanel from './QuickNavPanel.vue'
import HighlightsPanel from './HighlightsPanel.vue'
import ImpactPanel from './ImpactPanel.vue'
import SummitFormatPanel from './SummitFormatPanel.vue'
import GuestsPanel from './GuestsPanel.vue'
import MediaPanel from './MediaPanel.vue'
import SponsorsPanel from './SponsorsPanel.vue'
import PartnersPanel from './PartnersPanel.vue'
import AssistantFabPanel from './AssistantFabPanel.vue'
import TicketNotifyPanel from './TicketNotifyPanel.vue'
import BottomNavPanel from './BottomNavPanel.vue'

type CmsTab =
  | 'stage'
  | 'hero'
  | 'quickNav'
  | 'highlights'
  | 'impact'
  | 'summitFormat'
  | 'guests'
  | 'media'
  | 'sponsors'
  | 'partners'
  | 'assistantFab'
  | 'ticketNotify'
  | 'bottomNav'

const { t } = useI18n()

const version = ref('')
const stage = ref<OperatingStage>('recruitment')
const activeTab = ref<CmsTab>('stage')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getCmsMeta()
    version.value = meta.version
    stage.value = meta.stage
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

function onSaved(newVersion: string): void {
  version.value = newVersion
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="cms__title">{{ t('cms.pageTitle') }}</h2>
        <NTag type="primary" :bordered="false" round size="small">
          {{ t(`cms.stage.${stage}`) }}
        </NTag>
        <NTag :bordered="false" round size="small">
          {{ t('cms.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="cms__desc">{{ t('cms.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="stage" :tab="t('cms.tab.stage')">
          <StagePanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="hero" :tab="t('cms.tab.hero')">
          <HeroPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="quickNav" :tab="t('cms.tab.quickNav')">
          <QuickNavPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="highlights" :tab="t('cms.tab.highlights')">
          <HighlightsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="impact" :tab="t('cms.tab.impact')">
          <ImpactPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="summitFormat" :tab="t('cms.tab.summitFormat')">
          <SummitFormatPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="guests" :tab="t('cms.tab.guests')">
          <GuestsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="media" :tab="t('cms.tab.media')">
          <MediaPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="sponsors" :tab="t('cms.tab.sponsors')">
          <SponsorsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="partners" :tab="t('cms.tab.partners')">
          <PartnersPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="assistantFab" :tab="t('cms.tab.assistantFab')">
          <AssistantFabPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="ticketNotify" :tab="t('cms.tab.ticketNotify')">
          <TicketNotifyPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="bottomNav" :tab="t('cms.tab.bottomNav')">
          <BottomNavPanel @saved="onSaved" />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.cms__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.cms__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
