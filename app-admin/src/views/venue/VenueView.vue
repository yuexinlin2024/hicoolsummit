<script setup lang="ts">
/**
 * 场馆配置管理（US-098）。五类配置共一组 NTabs：
 *  - 场馆地图：馆区底图 + 标题徽标 + 图例筛选 + 排序 + 启用；
 *  - 地图标记：设施点位（热点）+ 区域高亮（zone），归属某张地图；
 *  - 展馆服务：医疗 / 失物 / 会务等服务项；
 *  - 餐饮：馆内 / 馆外餐饮点（单独维护、营业状态灰态）；
 *  - 周边酒店：单独维护酒店列表。
 * 五类驱动 app 端 venue-nav（US-069）/ venue-service（US-070）；后端 venue 表无缓存 / 版本层，
 * 写入即时被前台读取反映（AC#2 实时生效）。页头展示便利版本号；任一面板写成功后刷新展示。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getVenueMeta } from '@/api/venue'
import MapsPanel from './MapsPanel.vue'
import MarkersPanel from './MarkersPanel.vue'
import ServicesPanel from './ServicesPanel.vue'
import DiningPanel from './DiningPanel.vue'
import HotelsPanel from './HotelsPanel.vue'

type VenueTab = 'maps' | 'markers' | 'services' | 'dining' | 'hotels'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<VenueTab>('maps')

async function loadMeta(): Promise<void> {
  try {
    version.value = (await getVenueMeta()).version
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

function onSaved(newVersion: string): void {
  if (newVersion) version.value = newVersion
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="venue__title">{{ t('venue.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('venue.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="venue__desc">{{ t('venue.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="maps" :tab="t('venue.tab.maps')">
          <MapsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="markers" :tab="t('venue.tab.markers')">
          <MarkersPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="services" :tab="t('venue.tab.services')">
          <ServicesPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="dining" :tab="t('venue.tab.dining')">
          <DiningPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="hotels" :tab="t('venue.tab.hotels')">
          <HotelsPanel @saved="onSaved" />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.venue__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.venue__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
