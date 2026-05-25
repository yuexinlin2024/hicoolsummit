<script setup lang="ts">
/**
 * 合作申请管理（US-092）。一组 NTabs 容纳合作域各管理面板：
 *  - 申请处理池（AC#1/#2）：按 类型 / 状态 / 姓名 / 手机 / 公司 / 跟进人 / 时间筛选；详情含原始表单 +
 *    跟进记录 / 操作日志时间线 + 审核状态写 / 分配跟进人 / 记录联系（刷新首次 / 最近联系时间）。
 *  - 入口配置（AC#4）：4 入口（成为展商 / 项目路演 / 新产品 / 赞助商）的 显隐 / 排序 / 跳转 / 图标 + zh-en 文案。
 * 页头展示当前配置版本号；面板写操作完成后 emit saved → 刷新版本展示（控前台缓存失效）。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getCooperationMeta } from '@/api/cooperation'
import CooperationApplicationsPanel from './CooperationApplicationsPanel.vue'
import CooperationEntriesPanel from './CooperationEntriesPanel.vue'

type CooperationTab = 'applications' | 'entries'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<CooperationTab>('applications')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getCooperationMeta()
    version.value = meta.version
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

/** 面板写操作（审核 / 分配 / 跟进 / 入口保存）完成后刷新版本（写均不直接回传版本号）。 */
function onSaved(): void {
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="cooperation__title">{{ t('cooperation.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('cooperation.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="cooperation__desc">{{ t('cooperation.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="applications" :tab="t('cooperation.tab.applications')">
          <CooperationApplicationsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="entries" :tab="t('cooperation.tab.entries')">
          <CooperationEntriesPanel @saved="onSaved" />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.cooperation__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.cooperation__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
