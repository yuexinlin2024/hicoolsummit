<script setup lang="ts">
/**
 * 活动统计面板（US-099 AC#1）。
 * 汇总卡（活动数 / 浏览量 / 报名数 / 嘉宾数 / 议程数，跨【符合筛选】全集）+ 按 活动 / 分舞台 / 日期区间
 * 筛选的逐活动明细表（服务端筛选 + 分页，镜像 OperationStatsService::activityStats）。
 * 读取受 stats.view 权限闸（页路由守卫），按当前筛选导出 CSV 受 stats.export 权限闸。
 */
import { computed, ref } from 'vue'
import {
  NButton,
  NDatePicker,
  NGi,
  NGrid,
  NSelect,
  NStatistic,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState, FilterBar } from '@/components'
import { naive } from '@/utils/naive'
import { pickText } from '@/utils/lang'
import { toCsv, downloadTextFile } from '@/utils/csv'
import { useAuthStore } from '@/stores/auth'
import { exportActivityStats, getActivityStats, getStatsFilterOptions } from '@/api/stats'
import type {
  ActivityStatsItem,
  ActivityStatsResult,
  StatsExportColumn,
  StatsFilterOptions,
} from '@/types'
import type { LangText } from '@/types/common'
import type { Locale } from '@/i18n'

const { t, locale } = useI18n()
const authStore = useAuthStore()
/** 导出受 stats.export 权限闸；查看为读级，页守卫 stats.view 已控。 */
const canExport = (): boolean => authStore.canAction('stats.export')

const loading = ref(true)
const error = ref(false)
const exporting = ref(false)
const result = ref<ActivityStatsResult | null>(null)
const options = ref<StatsFilterOptions>({ activities: [], stages: [] })

// —— 筛选草稿（NSelect 用 0=不限；日期区间空=不限）——
const activityId = ref<number>(0)
const stageId = ref<number>(0)
const dateRange = ref<[string, string] | null>(null)

// —— 分页（服务端）——
const page = ref(1)
const pageSize = ref(10)

function buildQuery(): {
  activityId: number
  stageId: number
  dateFrom: string
  dateTo: string
  page: number
  pageSize: number
} {
  return {
    activityId: activityId.value,
    stageId: stageId.value,
    dateFrom: dateRange.value?.[0] ?? '',
    dateTo: dateRange.value?.[1] ?? '',
    page: page.value,
    pageSize: pageSize.value,
  }
}

const lang = computed<Locale>(() => locale.value as Locale)

/** 分舞台 id → 名称 {zh,en} 映射（导出 / 列渲染解析展示名）。 */
const stageNameMap = computed<Record<number, LangText>>(() => {
  const map: Record<number, LangText> = {}
  for (const s of options.value.stages) map[s.id] = s.name
  return map
})

function stageLabel(id: number): string {
  if (id <= 0) return '—'
  const name = stageNameMap.value[id]
  return name ? pickText(name, lang.value) : `#${id}`
}

const activityOptions = computed<SelectOption[]>(() => [
  { label: t('stats.activity.filterActivityAll'), value: 0 },
  ...options.value.activities.map((a) => ({ label: pickText(a.title, lang.value), value: a.id })),
])
const stageOptions = computed<SelectOption[]>(() => [
  { label: t('stats.activity.filterStageAll'), value: 0 },
  ...options.value.stages.map((s) => ({ label: pickText(s.name, lang.value), value: s.id })),
])

const summary = computed(() => result.value?.summary ?? null)
const tableData = computed(
  () => (result.value?.items ?? []) as unknown as Record<string, unknown>[],
)
const itemCount = computed(() => result.value?.total ?? 0)

async function loadOptions(): Promise<void> {
  try {
    options.value = await getStatsFilterOptions()
  } catch {
    // 选项加载失败不阻塞主统计（下拉退化为仅「全部」项）。
  }
}

async function loadStats(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    result.value = await getActivityStats(buildQuery())
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

async function init(): Promise<void> {
  await loadOptions()
  await loadStats()
}

function onSearch(): void {
  page.value = 1
  void loadStats()
}
function onReset(): void {
  activityId.value = 0
  stageId.value = 0
  dateRange.value = null
  page.value = 1
  void loadStats()
}
function onPageChange(value: number): void {
  page.value = value
  void loadStats()
}
function onPageSizeChange(value: number): void {
  pageSize.value = value
  page.value = 1
  void loadStats()
}

// NTabs 等惰性容器下 onMounted 不稳→setup 内直接拉取。
void init()

/** 导出单元格取值：枚举 / 多语言降维为本地化文本，数字原样。 */
function exportCellValue(row: ActivityStatsItem, key: string): string {
  switch (key) {
    case 'title':
      return pickText(row.title, lang.value)
    case 'stageId':
      return stageLabel(row.stageId)
    case 'activityDate':
      return row.activityDate ?? ''
    default: {
      const value = (row as unknown as Record<string, unknown>)[key]
      return value == null ? '' : String(value)
    }
  }
}

async function onExport(): Promise<void> {
  if (!canExport()) {
    naive.message?.error(t('stats.noExportPerm'))
    return
  }
  exporting.value = true
  try {
    const data = await exportActivityStats(buildQuery())
    if (data.total === 0) {
      naive.message?.warning(t('stats.activity.exportEmpty'))
      return
    }
    const headers = data.columns.map((c: StatsExportColumn) => pickText(c.label, lang.value))
    const rows = data.rows.map((r) => data.columns.map((c) => exportCellValue(r, c.key)))
    const stamp = new Date().toISOString().slice(0, 10)
    downloadTextFile(`activity-stats-${stamp}.csv`, toCsv(headers, rows))
    naive.message?.success(t('stats.activity.exported', { total: data.total }))
  } catch {
    // 错误已由请求层提示
  } finally {
    exporting.value = false
  }
}

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('stats.activity.colTitle'),
    key: 'title',
    minWidth: 220,
    render: (row) => pickText((row as unknown as ActivityStatsItem).title, lang.value) || '—',
  },
  {
    title: t('stats.activity.colStage'),
    key: 'stageId',
    width: 130,
    render: (row) => stageLabel((row as unknown as ActivityStatsItem).stageId),
  },
  {
    title: t('stats.activity.colDate'),
    key: 'activityDate',
    width: 130,
    render: (row) => (row as unknown as ActivityStatsItem).activityDate || '—',
  },
  {
    title: t('stats.activity.colViews'),
    key: 'viewCount',
    width: 110,
    render: (row) => (row as unknown as ActivityStatsItem).viewCount.toLocaleString(),
  },
  {
    title: t('stats.activity.colSignups'),
    key: 'signupCount',
    width: 100,
    render: (row) => (row as unknown as ActivityStatsItem).signupCount.toLocaleString(),
  },
  {
    title: t('stats.activity.colSpeakers'),
    key: 'speakerCount',
    width: 96,
    render: (row) => String((row as unknown as ActivityStatsItem).speakerCount),
  },
  {
    title: t('stats.activity.colAgendas'),
    key: 'agendaCount',
    width: 96,
    render: (row) => String((row as unknown as ActivityStatsItem).agendaCount),
  },
])

type SummaryKey =
  | 'activityCount'
  | 'viewCount'
  | 'signupCount'
  | 'speakerCount'
  | 'agendaCount'

// 汇总卡定义（label i18n key + summary 字段名）。
const summaryCards: { key: SummaryKey; labelKey: string }[] = [
  { key: 'activityCount', labelKey: 'stats.activity.summaryActivities' },
  { key: 'viewCount', labelKey: 'stats.activity.summaryViews' },
  { key: 'signupCount', labelKey: 'stats.activity.summarySignups' },
  { key: 'speakerCount', labelKey: 'stats.activity.summarySpeakers' },
  { key: 'agendaCount', labelKey: 'stats.activity.summaryAgendas' },
]

/** 汇总卡数值（千分位字符串）；summary 未就绪时为 '0'。 */
function summaryValue(key: SummaryKey): string {
  return (summary.value ? summary.value[key] : 0).toLocaleString()
}
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="loadStats" />
    <div v-else class="activity-stats">
      <NGrid cols="2 s:3 m:5" :x-gap="16" :y-gap="16" responsive="screen">
        <NGi v-for="card in summaryCards" :key="card.key">
          <div class="activity-stats__stat">
            <NStatistic :label="t(card.labelKey)" :value="summaryValue(card.key)" />
          </div>
        </NGi>
      </NGrid>

      <FilterBar @search="onSearch" @reset="onReset">
        <NSelect
          v-model:value="activityId"
          :options="activityOptions"
          :placeholder="t('stats.activity.filterActivity')"
          class="activity-stats__filter-activity"
          filterable
        />
        <NSelect
          v-model:value="stageId"
          :options="stageOptions"
          :placeholder="t('stats.activity.filterStage')"
          class="activity-stats__filter-stage"
        />
        <div class="activity-stats__range">
          <span class="activity-stats__range-label">{{ t('stats.activity.filterDate') }}</span>
          <NDatePicker
            v-model:formatted-value="dateRange"
            type="daterange"
            value-format="yyyy-MM-dd"
            clearable
            :start-placeholder="t('stats.activity.dateStartPlaceholder')"
            :end-placeholder="t('stats.activity.dateEndPlaceholder')"
          />
        </div>
        <template #actions>
          <NButton type="primary" :disabled="!canExport()" :loading="exporting" @click="onExport">
            {{ t('stats.activity.export') }}
          </NButton>
        </template>
      </FilterBar>

      <DataTable
        :columns="columns"
        :data="tableData"
        :remote="true"
        :item-count="itemCount"
        :page="page"
        :page-size="pageSize"
        row-key-field="activityId"
        @update:page="onPageChange"
        @update:page-size="onPageSizeChange"
      />
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.activity-stats {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.activity-stats__stat {
  background: var(--surface);
  border-radius: var(--radius-md);
  padding: var(--space-4);
  box-shadow: var(--shadow-elev-1);
}

.activity-stats__filter-activity {
  width: 220px;
}

.activity-stats__filter-stage {
  width: 150px;
}

.activity-stats__range {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.activity-stats__range-label {
  font-size: 13px;
  color: var(--text-secondary);
  white-space: nowrap;
}
</style>
