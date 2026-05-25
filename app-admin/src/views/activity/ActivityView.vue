<script setup lang="ts">
/**
 * 活动管理 - 分舞台与议程分类字典（US-086）。两组字典共一组 NTabs：
 *  - 分舞台：驱动【日程页分舞台筛选 + 活动编辑表单分舞台下拉】（AC3）；
 *  - 议程分类：驱动【议程编辑表单分类下拉 + AI 导入议程分类选择】（AC3）。
 * 页头展示当前字典版本号；任一面板保存成功后刷新版本展示（保存刷新 version 控前台缓存失效）。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getActivityDictMeta } from '@/api/activity'
import StagesPanel from './StagesPanel.vue'
import CategoriesPanel from './CategoriesPanel.vue'

type ActivityTab = 'stages' | 'categories'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<ActivityTab>('stages')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getActivityDictMeta()
    version.value = meta.version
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
        <h2 class="activity__title">{{ t('activity.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('activity.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="activity__desc">{{ t('activity.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="stages" :tab="t('activity.tab.stages')">
          <StagesPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="categories" :tab="t('activity.tab.categories')">
          <CategoriesPanel @saved="onSaved" />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.activity__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.activity__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
