<script setup lang="ts">
/**
 * 展商管理（US-088 起）。一组 NTabs 容纳展商域各管理面板：
 *  - 主体管理（US-088）：展商主体字段维护、列表筛选与编辑、审核 + 前台发布双字段。
 *  - 申请审核（US-089）：成为展商申请审核与「用户账号 ↔ 展商主体」唯一绑定。
 *  - 同步日志（US-090）：老展商一键同步（适配层映射 source_exhibitor_id）与同步日志。
 *  - 活动审核（US-091）：审核展商提交的现场活动（通过 / 驳回 + 驳回原因）与启停。
 * 页头展示当前配置版本号；面板保存成功后刷新版本展示（控前台缓存失效）。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getExhibitorMeta } from '@/api/exhibitor'
import ExhibitorEntitiesPanel from './ExhibitorEntitiesPanel.vue'
import ExhibitorApplicationsPanel from './ExhibitorApplicationsPanel.vue'
import ExhibitorSyncPanel from './ExhibitorSyncPanel.vue'
import ExhibitorActivitiesPanel from './ExhibitorActivitiesPanel.vue'

type ExhibitorTab = 'entities' | 'applications' | 'activities' | 'sync'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<ExhibitorTab>('entities')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getExhibitorMeta()
    version.value = meta.version
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

function onSaved(newVersion: string): void {
  // 面板回传新版本号则即时更新（无版本号——如一键同步——保留当前展示，交由 loadMeta 异步刷新）。
  if (newVersion) version.value = newVersion
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="exhibitor__title">{{ t('exhibitor.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('exhibitor.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="exhibitor__desc">{{ t('exhibitor.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="entities" :tab="t('exhibitor.tab.entities')">
          <ExhibitorEntitiesPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="applications" :tab="t('exhibitor.tab.applications')">
          <ExhibitorApplicationsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="activities" :tab="t('exhibitor.tab.activities')">
          <ExhibitorActivitiesPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="sync" :tab="t('exhibitor.tab.sync')">
          <ExhibitorSyncPanel @saved="onSaved" />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.exhibitor__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.exhibitor__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
