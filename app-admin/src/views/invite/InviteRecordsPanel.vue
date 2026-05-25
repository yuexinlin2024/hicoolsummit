<script setup lang="ts">
/**
 * 邀请记录全量查询 / 导出面板（US-096）。
 * 全量记录（不受单邀请人限制），按 成功 / 发起时间区间、邀请人账号、是否内部员工、姓名 / 部门、
 * 页面类型、语种、被邀请状态 多维筛选（服务端筛选，镜像后端 Admin_Invite.records）。
 * 运营动作：查看详情（只读抽屉 + 二维码）、复制邀请链接、重新生成二维码、按当前筛选导出 CSV。
 * 读取受 invite.view 权限闸（页路由守卫），导出 / 重新生成受 invite.export 权限闸。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NDatePicker,
  NDescriptions,
  NDescriptionsItem,
  NDrawer,
  NDrawerContent,
  NInput,
  NQrCode,
  NSelect,
  NSpace,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState, FilterBar, StatusTag } from '@/components'
import { naive } from '@/utils/naive'
import { pickText } from '@/utils/lang'
import { toCsv, downloadTextFile } from '@/utils/csv'
import { useAuthStore } from '@/stores/auth'
import { buildInviteLink, exportInviteRecords, getInviteRecords, regenerateInviteQr } from '@/api/invite'
import type {
  InviteAdminRecord,
  InvitePageType,
  InviteRecordFilter,
  InviteVisitStatus,
} from '@/types'
import type { Locale } from '@/i18n'
import type { StatusOption } from '@/types/ui'

const { t, locale } = useI18n()
const authStore = useAuthStore()
/** 导出 / 重新生成二维码受 invite.export 权限闸（记录级运营动作）；查看 / 复制为读级，页守卫已控。 */
const canOperate = (): boolean => authStore.canAction('invite.export')

const loading = ref(true)
const error = ref(false)
const exporting = ref(false)
const regenerating = ref(false)
const items = ref<InviteAdminRecord[]>([])

const detailShow = ref(false)
const detail = ref<InviteAdminRecord | null>(null)

// —— 筛选草稿（查询 / 重置时同步，服务端筛选）——
const successRange = ref<[string, string] | null>(null)
const createdRange = ref<[string, string] | null>(null)
interface PanelFilter {
  inviterUserId: string
  isInternalStaff: string
  staffName: string
  department: string
  pageType: string
  lang: string
  visitStatus: string
}
function emptyFilter(): PanelFilter {
  return {
    inviterUserId: '',
    isInternalStaff: '',
    staffName: '',
    department: '',
    pageType: '',
    lang: '',
    visitStatus: '',
  }
}
const filterDraft = ref<PanelFilter>(emptyFilter())

function buildFilter(): Partial<InviteRecordFilter> {
  return {
    successFrom: successRange.value?.[0] ?? '',
    successTo: successRange.value?.[1] ?? '',
    dateFrom: createdRange.value?.[0] ?? '',
    dateTo: createdRange.value?.[1] ?? '',
    inviterUserId: filterDraft.value.inviterUserId.trim(),
    isInternalStaff: filterDraft.value.isInternalStaff,
    staffName: filterDraft.value.staffName.trim(),
    department: filterDraft.value.department.trim(),
    pageType: filterDraft.value.pageType,
    lang: filterDraft.value.lang,
    visitStatus: filterDraft.value.visitStatus,
  }
}

// —— 下拉选项 ——
const internalOptions = computed<SelectOption[]>(() => [
  { label: t('invite.records.internalAll'), value: '' },
  { label: t('invite.records.internalYes'), value: '1' },
  { label: t('invite.records.internalNo'), value: '0' },
])
const pageTypeOptions = computed<SelectOption[]>(() => [
  { label: t('invite.records.pageTypeAll'), value: '' },
  { label: t('invite.pageTypeOptions.en_page'), value: 'en_page' },
  { label: t('invite.pageTypeOptions.mp'), value: 'mp' },
  { label: t('invite.pageTypeOptions.h5'), value: 'h5' },
])
const langOptions = computed<SelectOption[]>(() => [
  { label: t('invite.records.langAll'), value: '' },
  { label: t('invite.langOptions.zh'), value: 'zh' },
  { label: t('invite.langOptions.en'), value: 'en' },
])
const statusFilterOptions = computed<SelectOption[]>(() => [
  { label: t('invite.records.statusAll'), value: '' },
  { label: t('invite.statusOptions.not_visited'), value: 'not_visited' },
  { label: t('invite.statusOptions.visited'), value: 'visited' },
  { label: t('invite.statusOptions.registered'), value: 'registered' },
])

// —— 被邀请状态 → StatusTag 映射 ——
const statusMap = computed<Record<string, StatusOption>>(() => ({
  not_visited: { label: t('invite.statusOptions.not_visited'), type: 'default' },
  visited: { label: t('invite.statusOptions.visited'), type: 'info' },
  registered: { label: t('invite.statusOptions.registered'), type: 'success' },
}))

function pageTypeLabel(value: InvitePageType): string {
  return t(`invite.pageTypeOptions.${value}`)
}
function langLabel(value: string): string {
  return value === 'en' ? t('invite.langOptions.en') : t('invite.langOptions.zh')
}
function statusLabel(value: InviteVisitStatus): string {
  return statusMap.value[value]?.label ?? value
}

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getInviteRecords(buildFilter())
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onSearch(): void {
  void load()
}
function onReset(): void {
  successRange.value = null
  createdRange.value = null
  filterDraft.value = emptyFilter()
  void load()
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

function openDetail(row: InviteAdminRecord): void {
  detail.value = { ...row }
  detailShow.value = true
}

const currentLink = computed<string>(() =>
  detail.value ? buildInviteLink(detail.value) : '',
)

async function copyLink(): Promise<void> {
  const link = currentLink.value
  if (link === '') return
  try {
    await navigator.clipboard.writeText(link)
    naive.message?.success(t('invite.records.copied'))
  } catch {
    naive.message?.error(t('invite.records.copyFailed'))
  }
}

async function regenerate(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canOperate()) {
    naive.message?.error(t('invite.records.noPerm'))
    return
  }
  regenerating.value = true
  try {
    const result = await regenerateInviteQr(current.id)
    detail.value = { ...current, inviteCode: result.inviteCode }
    naive.message?.success(t('invite.records.regenerated'))
    await load()
  } catch {
    // 错误已由请求层提示
  } finally {
    regenerating.value = false
  }
}

/** 导出单元格取值：枚举 / 布尔降维为本地化文本，其余原样。 */
function exportCellValue(record: InviteAdminRecord, key: string): string {
  switch (key) {
    case 'isInternalStaff':
      return record.isInternalStaff ? t('invite.records.internalYes') : t('invite.records.internalNo')
    case 'inviterUserId':
      return record.inviterUserId || t('invite.records.guest')
    case 'pageType':
      return pageTypeLabel(record.pageType)
    case 'lang':
      return langLabel(record.lang)
    case 'status':
      return statusLabel(record.status)
    default: {
      const value = (record as unknown as Record<string, unknown>)[key]
      return value == null ? '' : String(value)
    }
  }
}

async function onExport(): Promise<void> {
  if (!canOperate()) {
    naive.message?.error(t('invite.records.noPerm'))
    return
  }
  exporting.value = true
  try {
    const result = await exportInviteRecords(buildFilter())
    if (result.total === 0) {
      naive.message?.warning(t('invite.records.exportEmpty'))
      return
    }
    const headers = result.columns.map((c) => pickText(c.label, locale.value as Locale))
    const rows = result.rows.map((r) => result.columns.map((c) => exportCellValue(r, c.key)))
    const stamp = new Date().toISOString().slice(0, 10)
    downloadTextFile(`invite-records-${stamp}.csv`, toCsv(headers, rows))
    naive.message?.success(t('invite.records.exported', { total: result.total }))
  } catch {
    // 错误已由请求层提示
  } finally {
    exporting.value = false
  }
}

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('invite.records.inviteCode'),
    key: 'inviteCode',
    minWidth: 160,
    render: (row) => (row as unknown as InviteAdminRecord).inviteCode || '—',
  },
  {
    title: t('invite.records.inviter'),
    key: 'inviterUserId',
    width: 96,
    render: (row) => {
      const value = (row as unknown as InviteAdminRecord).inviterUserId
      return value
        ? value
        : h(NTag, { size: 'small', type: 'default', bordered: false }, () =>
            t('invite.records.guest'),
          )
    },
  },
  {
    title: t('invite.records.internalStaff'),
    key: 'isInternalStaff',
    width: 104,
    render: (row) => {
      const internal = (row as unknown as InviteAdminRecord).isInternalStaff
      return h(
        NTag,
        { size: 'small', type: internal ? 'success' : 'default', bordered: false },
        () => (internal ? t('invite.records.internalYes') : t('invite.records.internalNo')),
      )
    },
  },
  {
    title: t('invite.records.staffName'),
    key: 'staffName',
    width: 110,
    render: (row) => (row as unknown as InviteAdminRecord).staffName || '—',
  },
  {
    title: t('invite.records.department'),
    key: 'department',
    width: 120,
    render: (row) => (row as unknown as InviteAdminRecord).department || '—',
  },
  {
    title: t('invite.records.pageType'),
    key: 'pageType',
    width: 100,
    render: (row) => pageTypeLabel((row as unknown as InviteAdminRecord).pageType),
  },
  {
    title: t('invite.records.status'),
    key: 'status',
    width: 110,
    render: (row) =>
      h(StatusTag, {
        status: (row as unknown as InviteAdminRecord).status,
        map: statusMap.value,
      }),
  },
  {
    title: t('invite.records.createdAt'),
    key: 'createdAt',
    width: 160,
    render: (row) => (row as unknown as InviteAdminRecord).createdAt || '—',
  },
  {
    title: t('invite.records.succeededAt'),
    key: 'succeededAt',
    width: 160,
    render: (row) => (row as unknown as InviteAdminRecord).succeededAt || '—',
  },
  {
    title: t('invite.records.actions'),
    key: 'actions',
    width: 84,
    render: (row) =>
      h(
        NButton,
        { size: 'small', onClick: () => openDetail(row as unknown as InviteAdminRecord) },
        () => t('invite.records.view'),
      ),
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="invite-records">
      <FilterBar @search="onSearch" @reset="onReset">
        <div class="invite-records__range">
          <span class="invite-records__range-label">{{ t('invite.records.succeededAt') }}</span>
          <NDatePicker
            v-model:formatted-value="successRange"
            type="daterange"
            value-format="yyyy-MM-dd"
            clearable
            :start-placeholder="t('invite.records.successStartPlaceholder')"
            :end-placeholder="t('invite.records.successEndPlaceholder')"
          />
        </div>
        <div class="invite-records__range">
          <span class="invite-records__range-label">{{ t('invite.records.createdAt') }}</span>
          <NDatePicker
            v-model:formatted-value="createdRange"
            type="daterange"
            value-format="yyyy-MM-dd"
            clearable
            :start-placeholder="t('invite.records.createdStartPlaceholder')"
            :end-placeholder="t('invite.records.createdEndPlaceholder')"
          />
        </div>
        <NInput
          v-model:value="filterDraft.inviterUserId"
          clearable
          :placeholder="t('invite.records.inviterPlaceholder')"
          class="invite-records__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.isInternalStaff"
          :options="internalOptions"
          class="invite-records__filter-select"
        />
        <NInput
          v-model:value="filterDraft.staffName"
          clearable
          :placeholder="t('invite.records.staffNamePlaceholder')"
          class="invite-records__filter-input"
        />
        <NInput
          v-model:value="filterDraft.department"
          clearable
          :placeholder="t('invite.records.departmentPlaceholder')"
          class="invite-records__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.pageType"
          :options="pageTypeOptions"
          class="invite-records__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.lang"
          :options="langOptions"
          class="invite-records__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.visitStatus"
          :options="statusFilterOptions"
          class="invite-records__filter-select"
        />
        <template #actions>
          <NButton
            type="primary"
            :disabled="!canOperate()"
            :loading="exporting"
            @click="onExport"
          >
            {{ t('invite.records.export') }}
          </NButton>
        </template>
      </FilterBar>

      <p class="invite-records__hint">{{ t('invite.records.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <NDrawer
        :show="detailShow"
        :width="480"
        @update:show="(value: boolean) => (detailShow = value)"
      >
        <NDrawerContent :title="t('invite.records.detailTitle')" closable>
          <template v-if="detail">
            <NDescriptions :column="1" label-placement="left" bordered size="small">
              <NDescriptionsItem :label="t('invite.records.inviteCode')">
                {{ detail.inviteCode || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.inviter')">
                {{ detail.inviterUserId || t('invite.records.guest') }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.internalStaff')">
                {{
                  detail.isInternalStaff
                    ? t('invite.records.internalYes')
                    : t('invite.records.internalNo')
                }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.staffName')">
                {{ detail.staffName || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.department')">
                {{ detail.department || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.pageType')">
                {{ pageTypeLabel(detail.pageType) }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.lang')">
                {{ langLabel(detail.lang) }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.targetPage')">
                {{ detail.targetPage || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.status')">
                <StatusTag :status="detail.status" :map="statusMap" />
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.createdAt')">
                {{ detail.createdAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('invite.records.succeededAt')">
                {{ detail.succeededAt || '—' }}
              </NDescriptionsItem>
            </NDescriptions>

            <div class="invite-records__qr">
              <span class="invite-records__qr-title">{{ t('invite.records.qrTitle') }}</span>
              <NQrCode :value="currentLink" :size="160" />
              <span class="invite-records__link-label">{{ t('invite.records.linkLabel') }}</span>
              <code class="invite-records__link">{{ currentLink }}</code>
              <NSpace>
                <NButton size="small" @click="copyLink">
                  {{ t('invite.records.copyLink') }}
                </NButton>
                <NButton
                  size="small"
                  type="primary"
                  :disabled="!canOperate()"
                  :loading="regenerating"
                  @click="regenerate"
                >
                  {{ t('invite.records.regenerate') }}
                </NButton>
              </NSpace>
            </div>
          </template>
        </NDrawerContent>
      </NDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.invite-records {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.invite-records__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.invite-records__range {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.invite-records__range-label {
  font-size: 13px;
  color: var(--text-secondary);
  white-space: nowrap;
}

.invite-records__filter-input {
  width: 160px;
}

.invite-records__filter-select {
  width: 150px;
}

.invite-records__qr {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--space-3);
  margin-top: var(--space-5);
  padding: var(--space-4);
  background: var(--surface);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-elev-1);
}

.invite-records__qr-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-title);
}

.invite-records__link-label {
  font-size: 12px;
  color: var(--text-tertiary);
}

.invite-records__link {
  width: 100%;
  word-break: break-all;
  font-size: 12px;
  color: var(--text-secondary);
  text-align: center;
}
</style>
