<script setup lang="ts">
/**
 * 数据统计看板（US-099）。运营查看核心运营统计，三块只读聚合：
 *  - 活动统计：浏览量 / 报名数 / 嘉宾数 / 议程数（汇总 + 逐活动明细，可按活动 / 分舞台 / 日期筛选与导出）；
 *  - 邀请转化：各状态计数 + 转化率；
 *  - 商务连接 KPI：名片曝光 / 收藏 / 发邮件点击 / 交流意向提交 / 被转达 / 有效对接。
 *
 * 后端无 Admin 统计端点 → 各面板经 api/stats.ts 自建 mock 契约读取（镜像 OperationStatsService /
 * BusinessConnectionKpiService 出参），翻 VITE_USE_MOCK=false 待后端补 /admin/stats/* 端点后零改签名。
 * 各面板自带 loading / 空态 / 错误态（§8.2 三态一致）。
 */
import { NCard, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import ActivityStatsPanel from './ActivityStatsPanel.vue'
import InviteConversionPanel from './InviteConversionPanel.vue'
import BusinessKpiPanel from './BusinessKpiPanel.vue'

const { t } = useI18n()
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <h2 class="stats__title">{{ t('stats.pageTitle') }}</h2>
      <p class="stats__desc">{{ t('stats.pageDesc') }}</p>
    </NCard>

    <NCard :title="t('stats.activity.sectionTitle')">
      <ActivityStatsPanel />
    </NCard>

    <NCard :title="t('stats.invite.sectionTitle')">
      <InviteConversionPanel />
    </NCard>

    <NCard :title="t('stats.kpi.sectionTitle')">
      <BusinessKpiPanel />
    </NCard>
  </NSpace>
</template>

<style scoped>
.stats__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.stats__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
