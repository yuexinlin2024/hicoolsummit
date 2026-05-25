<script setup lang="ts">
/**
 * 展商活动审核面板（US-091）。
 *  - AC1：列表 + 详情，前台状态 待审核 / 已开启 / 已关闭 / 审核驳回；支持通过 / 驳回（驳回原因）与启停；
 *  - AC2：审核通过 + 已开启（enabled）才进入前台展示候选（前台派生状态见 exhibitorDict.activityFrontStatus）。
 * 列表（FilterBar 关键词 + 前台状态筛选 + DataTable 本地分页 + 行内启停开关）+ 审核抽屉
 * （只读活动详情 NDescriptions + 审核表单：审核状态 NSelect、通过时启停 NSwitch、驳回时驳回原因）。
 * 审核 / 启停均走 exhibitor.audit 权限闸。保存成功刷新版本（emit saved）。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NDescriptions,
  NDescriptionsItem,
  NInput,
  NSelect,
  NSpace,
  NSwitch,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState, FilterBar, FormDrawer } from '@/components'
import { naive } from '@/utils/naive'
import { pickText } from '@/utils/lang'
import { useAuthStore } from '@/stores/auth'
import { auditExhibitorActivity, getExhibitorActivities } from '@/api/exhibitor'
import type { Locale } from '@/i18n'
import type {
  AdminExhibitorActivity,
  ExhibitorActivityAuditStatus,
  ExhibitorActivityFrontStatus,
} from '@/types'
import {
  ACTIVITY_AUDIT_CODES,
  ACTIVITY_FRONT_STATUS_CODES,
  activityFrontStatus,
  activityFrontStatusTagType,
} from './exhibitorDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const canAudit = (): boolean => authStore.canAction('exhibitor.audit')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const togglingId = ref<string | null>(null)
const items = ref<AdminExhibitorActivity[]>([])

// —— 审核抽屉：当前活动 + 审核草稿 ——
const drawerShow = ref(false)
const current = ref<AdminExhibitorActivity | null>(null)
interface AuditDraft {
  auditStatus: ExhibitorActivityAuditStatus
  enabled: boolean
  rejectReason: string
}
const auditDraft = ref<AuditDraft>({ auditStatus: 'pending', enabled: false, rejectReason: '' })

// —— 筛选：草稿 + 已应用快照 ——
interface ActivityFilter {
  keyword: string
  status: ExhibitorActivityFrontStatus | 'all'
}
function emptyFilter(): ActivityFilter {
  return { keyword: '', status: 'all' }
}
const filterDraft = ref<ActivityFilter>(emptyFilter())
const appliedFilter = ref<ActivityFilter>(emptyFilter())

const statusFilterOptions = computed<SelectOption[]>(() => [
  { label: t('exhibitor.filter.all'), value: 'all' },
  ...ACTIVITY_FRONT_STATUS_CODES.map((code) => ({
    label: t(`exhibitor.activityStatus.${code}`),
    value: code,
  })),
])
const auditFormOptions = computed<SelectOption[]>(() =>
  ACTIVITY_AUDIT_CODES.map((code) => ({
    label: t(`exhibitor.auditOptions.${code}`),
    value: code,
  })),
)

function activityName(item: AdminExhibitorActivity): string {
  return pickText(item.title, locale.value as Locale) || item.id
}
function exhibitorName(item: AdminExhibitorActivity): string {
  return pickText(item.exhibitorName, locale.value as Locale) || '—'
}

const displayItems = computed<AdminExhibitorActivity[]>(() => {
  const f = appliedFilter.value
  const kw = f.keyword.trim().toLowerCase()
  return items.value.filter((item) => {
    if (kw) {
      const hay = [
        pickText(item.title, 'zh'),
        pickText(item.title, 'en'),
        pickText(item.exhibitorName, 'zh'),
        pickText(item.exhibitorName, 'en'),
      ]
        .join(' ')
        .toLowerCase()
      if (!hay.includes(kw)) return false
    }
    if (f.status !== 'all' && activityFrontStatus(item) !== f.status) return false
    return true
  })
})

const tableData = computed(() => displayItems.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getExhibitorActivities()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onSearch(): void {
  appliedFilter.value = { ...filterDraft.value }
}
function onReset(): void {
  filterDraft.value = emptyFilter()
  appliedFilter.value = emptyFilter()
}

function openAudit(id: string): void {
  const found = items.value.find((item) => item.id === id)
  if (!found) return
  current.value = found
  auditDraft.value = {
    auditStatus: found.auditStatus,
    enabled: found.enabled,
    rejectReason: found.rejectReason,
  }
  drawerShow.value = true
}

function setAuditStatus(value: ExhibitorActivityAuditStatus): void {
  auditDraft.value = { ...auditDraft.value, auditStatus: value }
}

/** 行内启停：仅对已审核通过的活动可切换（未通过不进前台，开关禁用）。 */
async function onToggleEnabled(item: AdminExhibitorActivity, value: boolean): Promise<void> {
  if (!canAudit()) {
    naive.message?.error(t('exhibitor.activities.noAuditPerm'))
    return
  }
  togglingId.value = item.id
  try {
    const result = await auditExhibitorActivity(item.id, {
      auditStatus: 'approved',
      enabled: value,
    })
    naive.message?.success(
      t(value ? 'exhibitor.activities.opened' : 'exhibitor.activities.closed'),
    )
    emit('saved', result.version)
    await load()
  } catch {
    // 失败已由请求层统一提示；重新拉取保证开关回到真实状态。
    await load()
  } finally {
    togglingId.value = null
  }
}

async function onAuditSubmit(): Promise<void> {
  const act = current.value
  if (!act) return
  if (!canAudit()) {
    naive.message?.error(t('exhibitor.activities.noAuditPerm'))
    return
  }
  const draft = auditDraft.value
  submitting.value = true
  try {
    const result = await auditExhibitorActivity(act.id, {
      auditStatus: draft.auditStatus,
      enabled: draft.enabled,
      rejectReason: draft.rejectReason,
    })
    naive.message?.success(t('exhibitor.activities.auditSaved'))
    emit('saved', result.version)
    drawerShow.value = false
    await load()
  } catch {
    // 错误（校验失败）已由请求层统一提示，抽屉保持打开供修正。
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('exhibitor.activities.title'),
    key: 'title',
    minWidth: 180,
    render: (row) => activityName(row as unknown as AdminExhibitorActivity),
  },
  {
    title: t('exhibitor.activities.exhibitor'),
    key: 'exhibitor',
    minWidth: 160,
    render: (row) => exhibitorName(row as unknown as AdminExhibitorActivity),
  },
  {
    title: t('exhibitor.activities.time'),
    key: 'time',
    width: 200,
    render: (row) => {
      const item = row as unknown as AdminExhibitorActivity
      return `${item.startTime} ~ ${item.endTime}`
    },
  },
  {
    title: t('exhibitor.activities.frontStatus'),
    key: 'frontStatus',
    width: 110,
    render: (row) => {
      const status = activityFrontStatus(row as unknown as AdminExhibitorActivity)
      return h(NTag, { size: 'small', type: activityFrontStatusTagType(status), bordered: false }, () =>
        t(`exhibitor.activityStatus.${status}`),
      )
    },
  },
  {
    title: t('exhibitor.activities.enabled'),
    key: 'enabled',
    width: 90,
    render: (row) => {
      const item = row as unknown as AdminExhibitorActivity
      // 仅审核通过的活动可启停；待审核 / 驳回的活动开关禁用（不进前台）。
      const editable = item.auditStatus === 'approved'
      return h(NSwitch, {
        value: item.enabled,
        disabled: !editable || !canAudit() || togglingId.value === item.id,
        loading: togglingId.value === item.id,
        'onUpdate:value': (v: boolean) => onToggleEnabled(item, v),
      })
    },
  },
  {
    title: t('exhibitor.entities.actions'),
    key: 'actions',
    width: 90,
    render: (row) => {
      const item = row as unknown as AdminExhibitorActivity
      return h(
        NButton,
        { size: 'small', disabled: !canAudit(), onClick: () => openAudit(item.id) },
        () => t('exhibitor.activities.audit'),
      )
    },
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="exhibitor-acts">
      <FilterBar @search="onSearch" @reset="onReset">
        <NInput
          v-model:value="filterDraft.keyword"
          clearable
          :placeholder="t('exhibitor.activities.keywordPlaceholder')"
          class="exhibitor-acts__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.status"
          :options="statusFilterOptions"
          class="exhibitor-acts__filter-select"
        />
      </FilterBar>

      <p class="exhibitor-acts__hint">{{ t('exhibitor.activities.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="600"
        :submitting="submitting"
        :title="t('exhibitor.activities.auditTitle')"
        @submit="onAuditSubmit"
      >
        <NSpace v-if="current" vertical :size="20">
          <!-- 只读活动详情（AC1） -->
          <NDescriptions
            label-placement="left"
            bordered
            :column="1"
            size="small"
            :title="t('exhibitor.activities.detailTitle')"
          >
            <NDescriptionsItem :label="t('exhibitor.activities.title')">
              {{ activityName(current) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.activities.exhibitor')">
              {{ exhibitorName(current) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.activities.time')">
              {{ current.startTime }} ~ {{ current.endTime }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.activities.location')">
              {{ pickText(current.location, locale as Locale) || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.activities.summary')">
              {{ pickText(current.summary, locale as Locale) || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.activities.images')">
              {{ current.images.length || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.activities.frontStatus')">
              {{ t(`exhibitor.activityStatus.${activityFrontStatus(current)}`) }}
            </NDescriptionsItem>
          </NDescriptions>

          <!-- 审核操作（通过 / 驳回 + 启停） -->
          <div class="exhibitor-acts__field">
            <label class="exhibitor-acts__label">{{ t('exhibitor.activities.status') }}</label>
            <NSelect
              :value="auditDraft.auditStatus"
              :options="auditFormOptions"
              @update:value="(v: ExhibitorActivityAuditStatus) => setAuditStatus(v)"
            />
          </div>

          <div v-if="auditDraft.auditStatus === 'approved'" class="exhibitor-acts__field">
            <NSpace align="center" :size="12">
              <label class="exhibitor-acts__label exhibitor-acts__label--inline">
                {{ t('exhibitor.activities.enabledLabel') }}
              </label>
              <NSwitch v-model:value="auditDraft.enabled" />
            </NSpace>
            <p class="exhibitor-acts__bind-hint">{{ t('exhibitor.activities.enabledHint') }}</p>
          </div>

          <div v-if="auditDraft.auditStatus === 'rejected'" class="exhibitor-acts__field">
            <label class="exhibitor-acts__label">{{ t('exhibitor.activities.rejectReason') }}</label>
            <NInput
              v-model:value="auditDraft.rejectReason"
              type="textarea"
              :autosize="{ minRows: 2, maxRows: 4 }"
              :placeholder="t('exhibitor.activities.rejectReasonPlaceholder')"
            />
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.exhibitor-acts {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.exhibitor-acts__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.exhibitor-acts__filter-input {
  width: 240px;
}

.exhibitor-acts__filter-select {
  width: 150px;
}

.exhibitor-acts__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.exhibitor-acts__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.exhibitor-acts__label--inline {
  margin: 0;
}

.exhibitor-acts__bind-hint {
  margin: 0;
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--bg-subtle);
  color: var(--text-secondary);
  font-size: 12px;
  line-height: 1.5;
}
</style>
