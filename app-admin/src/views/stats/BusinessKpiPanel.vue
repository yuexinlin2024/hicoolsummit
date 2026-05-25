<script setup lang="ts">
/**
 * 商务连接 KPI 面板（US-099 AC#2）。
 * 名片曝光 / 收藏 / 发邮件点击 / 交流意向提交 / 被转达 / 有效对接 六项核心指标卡。
 * 镜像 BusinessConnectionKpiService::summary（§十 M5 / 原始 US-ADM-009）。
 */
import { computed, ref } from 'vue'
import { NGi, NGrid, NStatistic } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { getBusinessKpi } from '@/api/stats'
import type { BusinessConnectionKpi } from '@/types'

const { t } = useI18n()

const loading = ref(true)
const error = ref(false)
const data = ref<BusinessConnectionKpi | null>(null)

type KpiKey = keyof BusinessConnectionKpi

const cards: { key: KpiKey; labelKey: string }[] = [
  { key: 'cardExposure', labelKey: 'stats.kpi.cardExposure' },
  { key: 'favorite', labelKey: 'stats.kpi.favorite' },
  { key: 'emailClick', labelKey: 'stats.kpi.emailClick' },
  { key: 'intentionSubmitted', labelKey: 'stats.kpi.intentionSubmitted' },
  { key: 'delivered', labelKey: 'stats.kpi.delivered' },
  { key: 'effectiveConnection', labelKey: 'stats.kpi.effectiveConnection' },
]

const display = computed<{ label: string; value: string }[]>(() =>
  cards.map((c) => ({
    label: t(c.labelKey),
    value: (data.value ? data.value[c.key] : 0).toLocaleString(),
  })),
)

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    data.value = await getBusinessKpi()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

// NTabs 等惰性容器下 onMounted 不稳→setup 内直接拉取。
void load()
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="3">
    <ErrorState v-if="error" @retry="load" />
    <NGrid v-else cols="2 s:3 m:6" :x-gap="16" :y-gap="16" responsive="screen">
      <NGi v-for="card in display" :key="card.label">
        <div class="business-kpi__stat">
          <NStatistic :label="card.label" :value="card.value" />
        </div>
      </NGi>
    </NGrid>
  </ContentSkeleton>
</template>

<style scoped>
.business-kpi__stat {
  background: var(--surface);
  border-radius: var(--radius-md);
  padding: var(--space-4);
  box-shadow: var(--shadow-elev-1);
}
</style>
