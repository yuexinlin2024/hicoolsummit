<script setup lang="ts">
/**
 * 合作申请处理池面板（US-092 AC#1/#2）。
 *  - 列表：按 类型 / 状态 / 姓名 / 手机 / 公司 / 跟进人 / 提交时间 筛选（FilterBar + DataTable）；
 *  - 详情抽屉：只读原始表单（NDescriptions + contentPayload）+ 跟进记录 / 操作日志时间线（NTimeline）+
 *    三类独立处理动作——审核状态写（decision，cooperation.audit）、分配跟进人（cooperation.assign）、
 *    记录跟进 / 标记联系刷新首次 / 最近联系时间（cooperation.audit）。
 * 各动作走各自后端端点（audit/assign/follow），完成后重拉详情 + 列表并 emit saved 刷新页头版本。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NCheckbox,
  NDatePicker,
  NDescriptions,
  NDescriptionsItem,
  NDivider,
  NEmpty,
  NInput,
  NSelect,
  NSpace,
  NTag,
  NTimeline,
  NTimelineItem,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState, FilterBar, FormDrawer } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import {
  assignCooperationApplication,
  auditCooperationApplication,
  followCooperationApplication,
  getCooperationApplication,
  getCooperationApplications,
  getCooperationAssignees,
} from '@/api/cooperation'
import type {
  ApplicationType,
  CooperationApplication,
  CooperationApplicationDetail,
  CooperationApplicationFilter,
  CooperationAssignee,
  CooperationDecision,
  CooperationStatus,
} from '@/types'
import {
  APPLICATION_TYPE_CODES,
  COOPERATION_STATUS_CODES,
  DECISION_CODES,
  cooperationStatusTagType,
  decisionNeedsReason,
} from './cooperationDict'

const emit = defineEmits<{
  (e: 'saved'): void
}>()

const { t, te } = useI18n()
const authStore = useAuthStore()
const canAudit = (): boolean => authStore.canAction('cooperation.audit')
const canAssign = (): boolean => authStore.canAction('cooperation.assign')

const loading = ref(true)
const error = ref(false)
const items = ref<CooperationApplication[]>([])
const assignees = ref<CooperationAssignee[]>([])

// —— 筛选：草稿 + 已应用快照（'' = 不限） ——
interface FilterDraft {
  applicationType: ApplicationType | ''
  status: CooperationStatus | ''
  name: string
  mobile: string
  company: string
  assigneeUserId: string
}
function emptyDraft(): FilterDraft {
  return { applicationType: '', status: '', name: '', mobile: '', company: '', assigneeUserId: '' }
}
const filterDraft = ref<FilterDraft>(emptyDraft())
const dateRange = ref<[string, string] | null>(null)
const applied = ref<CooperationApplicationFilter>(buildFilter(emptyDraft(), null))

function buildFilter(draft: FilterDraft, range: [string, string] | null): CooperationApplicationFilter {
  return {
    applicationType: draft.applicationType,
    status: draft.status,
    name: draft.name.trim(),
    mobile: draft.mobile.trim(),
    company: draft.company.trim(),
    assigneeUserId: draft.assigneeUserId,
    dateFrom: range?.[0] ?? '',
    dateTo: range?.[1] ?? '',
  }
}

// —— 详情抽屉 ——
const drawerShow = ref(false)
const detailLoading = ref(false)
const detail = ref<CooperationApplicationDetail | null>(null)
const auditing = ref(false)
const assigning = ref(false)
const following = ref(false)
const auditDraft = ref<{ decision: CooperationDecision; reason: string }>({
  decision: 'follow',
  reason: '',
})
const assignDraft = ref('')
const followDraft = ref<{ remark: string; contact: boolean }>({ remark: '', contact: false })

// —— 选项 ——
const typeFilterOptions = computed<SelectOption[]>(() => [
  { label: t('cooperation.filter.allTypes'), value: '' },
  ...APPLICATION_TYPE_CODES.map((code) => ({ label: t(`cooperation.typeOptions.${code}`), value: code })),
])
const statusFilterOptions = computed<SelectOption[]>(() => [
  { label: t('cooperation.filter.allStatus'), value: '' },
  ...COOPERATION_STATUS_CODES.map((code) => ({
    label: t(`cooperation.statusOptions.${code}`),
    value: code,
  })),
])
const assigneeFilterOptions = computed<SelectOption[]>(() => [
  { label: t('cooperation.filter.allAssignee'), value: '' },
  ...assignees.value.map((a) => ({ label: a.name, value: a.userId })),
])
const assigneeFormOptions = computed<SelectOption[]>(() =>
  assignees.value.map((a) => ({ label: a.name, value: a.userId })),
)
const decisionOptions = computed<SelectOption[]>(() =>
  DECISION_CODES.map((code) => ({ label: t(`cooperation.decisionOptions.${code}`), value: code })),
)

/** 跟进人 / 处理人 user_id → 名称（找不到回退 id，空 → 占位）。 */
function userName(id: string): string {
  if (!id) return '—'
  return assignees.value.find((a) => a.userId === id)?.name ?? id
}

/** contentPayload 键 → 友好标签（未登记键回退原始键）。 */
function payloadLabel(key: string): string {
  const k = `cooperation.payload.${key}`
  return te(k) ? t(k) : key
}

/** 当前详情的 payload 键值对（用于只读展示）。 */
const payloadEntries = computed<Array<{ key: string; label: string; value: string }>>(() => {
  const payload = detail.value?.contentPayload ?? {}
  return Object.keys(payload).map((key) => {
    const raw = payload[key]
    const value = raw === null || raw === undefined ? '' : String(raw)
    return { key, label: payloadLabel(key), value: value || '—' }
  })
})

/** 时间线项类型映射（审核=信息 / 联系=成功 / 其余=默认）。 */
function logType(action: string): 'info' | 'success' | 'default' {
  if (action === 'audit') return 'info'
  if (action === 'contact') return 'success'
  return 'default'
}

/** 由当前状态推导默认审核决策（pending 默认转跟进）。 */
function statusToDecision(status: CooperationStatus): CooperationDecision {
  switch (status) {
    case 'approved':
      return 'approve'
    case 'rejected':
      return 'reject'
    case 'closed':
      return 'close'
    case 'following':
      return 'follow'
    default:
      return 'follow'
  }
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const [list, ops] = await Promise.all([
      getCooperationApplications(applied.value),
      getCooperationAssignees(),
    ])
    items.value = list
    assignees.value = ops
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onSearch(): void {
  applied.value = buildFilter(filterDraft.value, dateRange.value)
  void load()
}
function onReset(): void {
  filterDraft.value = emptyDraft()
  dateRange.value = null
  applied.value = buildFilter(emptyDraft(), null)
  void load()
}

async function openDetail(id: string): Promise<void> {
  drawerShow.value = true
  detailLoading.value = true
  detail.value = null
  try {
    const data = await getCooperationApplication(id)
    detail.value = data
    auditDraft.value = { decision: statusToDecision(data.status), reason: data.rejectReason }
    assignDraft.value = data.assigneeUserId
    followDraft.value = { remark: '', contact: false }
  } catch {
    // 错误已由请求层提示；抽屉显示空态供关闭重试
  } finally {
    detailLoading.value = false
  }
}

function setDecision(value: CooperationDecision): void {
  auditDraft.value = { ...auditDraft.value, decision: value }
}

/** 重拉当前详情（动作完成后刷新只读区与时间线）。 */
async function reloadDetail(): Promise<void> {
  if (!detail.value) return
  try {
    detail.value = await getCooperationApplication(detail.value.id)
  } catch {
    // 静默：列表已刷新，详情刷新失败不致命
  }
}

async function onAudit(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canAudit()) {
    naive.message?.error(t('cooperation.applications.noAuditPerm'))
    return
  }
  auditing.value = true
  try {
    await auditCooperationApplication(current.id, {
      decision: auditDraft.value.decision,
      reason: auditDraft.value.reason,
    })
    naive.message?.success(t('cooperation.applications.auditSaved'))
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 校验错误（如驳回原因为空）已由请求层提示，保持抽屉打开供修正
  } finally {
    auditing.value = false
  }
}

async function onAssign(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canAssign()) {
    naive.message?.error(t('cooperation.applications.noAssignPerm'))
    return
  }
  assigning.value = true
  try {
    await assignCooperationApplication(current.id, assignDraft.value)
    naive.message?.success(t('cooperation.applications.assignSaved'))
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 未选择跟进人等错误已提示
  } finally {
    assigning.value = false
  }
}

async function onFollow(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canAudit()) {
    naive.message?.error(t('cooperation.applications.noAuditPerm'))
    return
  }
  following.value = true
  try {
    await followCooperationApplication(current.id, {
      remark: followDraft.value.remark,
      contact: followDraft.value.contact,
    })
    naive.message?.success(t('cooperation.applications.followSaved'))
    followDraft.value = { remark: '', contact: false }
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 跟进内容为空等错误已提示
  } finally {
    following.value = false
  }
}

// NTabs animated 惰性激活面板的 onMounted 钩子不稳定，setup 阶段直接拉取。
void load()

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('cooperation.applications.type'),
    key: 'applicationType',
    width: 120,
    render: (row) => {
      const type = (row as unknown as CooperationApplication).applicationType
      return h(NTag, { size: 'small', bordered: false }, () => t(`cooperation.typeOptions.${type}`))
    },
  },
  {
    title: t('cooperation.applications.contactName'),
    key: 'contactName',
    minWidth: 96,
    render: (row) => (row as unknown as CooperationApplication).contactName || '—',
  },
  {
    title: t('cooperation.applications.company'),
    key: 'contactCompany',
    minWidth: 160,
    render: (row) => (row as unknown as CooperationApplication).contactCompany || '—',
  },
  {
    title: t('cooperation.applications.mobile'),
    key: 'contactMobile',
    width: 130,
    render: (row) => (row as unknown as CooperationApplication).contactMobile || '—',
  },
  {
    title: t('cooperation.applications.status'),
    key: 'status',
    width: 96,
    render: (row) => {
      const status = (row as unknown as CooperationApplication).status
      return h(
        NTag,
        { size: 'small', type: cooperationStatusTagType(status), bordered: false },
        () => t(`cooperation.statusOptions.${status}`),
      )
    },
  },
  {
    title: t('cooperation.applications.assignee'),
    key: 'assigneeUserId',
    width: 110,
    render: (row) => {
      const id = (row as unknown as CooperationApplication).assigneeUserId
      return id
        ? userName(id)
        : h(NTag, { size: 'small', type: 'default', bordered: false }, () =>
            t('cooperation.applications.unassigned'),
          )
    },
  },
  {
    title: t('cooperation.applications.createdAt'),
    key: 'createdAt',
    width: 160,
    render: (row) => (row as unknown as CooperationApplication).createdAt || '—',
  },
  {
    title: t('cooperation.applications.actions'),
    key: 'actions',
    width: 88,
    render: (row) => {
      const item = row as unknown as CooperationApplication
      return h(NButton, { size: 'small', onClick: () => void openDetail(item.id) }, () =>
        t('cooperation.applications.process'),
      )
    },
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="coop-apps">
      <FilterBar @search="onSearch" @reset="onReset">
        <NSelect
          v-model:value="filterDraft.applicationType"
          :options="typeFilterOptions"
          class="coop-apps__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.status"
          :options="statusFilterOptions"
          class="coop-apps__filter-select"
        />
        <NInput
          v-model:value="filterDraft.name"
          clearable
          :placeholder="t('cooperation.applications.namePlaceholder')"
          class="coop-apps__filter-input"
        />
        <NInput
          v-model:value="filterDraft.mobile"
          clearable
          :placeholder="t('cooperation.applications.mobilePlaceholder')"
          class="coop-apps__filter-input"
        />
        <NInput
          v-model:value="filterDraft.company"
          clearable
          :placeholder="t('cooperation.applications.companyPlaceholder')"
          class="coop-apps__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.assigneeUserId"
          :options="assigneeFilterOptions"
          class="coop-apps__filter-select"
        />
        <NDatePicker
          v-model:formatted-value="dateRange"
          type="daterange"
          value-format="yyyy-MM-dd"
          clearable
          :start-placeholder="t('cooperation.applications.dateFrom')"
          :end-placeholder="t('cooperation.applications.dateTo')"
        />
      </FilterBar>

      <p class="coop-apps__hint">{{ t('cooperation.applications.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="640"
        :title="t('cooperation.applications.detailTitle')"
        :submitting="false"
        @submit="() => (drawerShow = false)"
      >
        <ContentSkeleton :loading="detailLoading" :rows="8">
          <NEmpty v-if="!detail" :description="t('common.empty')" />
          <NSpace v-else vertical :size="20">
            <!-- 只读原始表单（AC#2） -->
            <NDescriptions
              label-placement="left"
              bordered
              :column="1"
              size="small"
              :title="t('cooperation.applications.detailFormTitle')"
            >
              <NDescriptionsItem :label="t('cooperation.applications.type')">
                {{ t(`cooperation.typeOptions.${detail.applicationType}`) }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.status')">
                <NTag size="small" :type="cooperationStatusTagType(detail.status)" :bordered="false">
                  {{ t(`cooperation.statusOptions.${detail.status}`) }}
                </NTag>
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.contactName')">
                {{ detail.contactName || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.mobile')">
                {{ detail.contactMobile || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.email')">
                {{ detail.contactEmail || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.company')">
                {{ detail.contactCompany || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem
                v-for="entry in payloadEntries"
                :key="entry.key"
                :label="entry.label"
              >
                {{ entry.value }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.assignee')">
                {{ userName(detail.assigneeUserId) }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.firstContactAt')">
                {{ detail.firstContactAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.lastContactAt')">
                {{ detail.lastContactAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.processedInfo')">
                {{ detail.processedAt ? `${detail.processedAt}（${userName(detail.processedBy)}）` : '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.followRemark')">
                {{ detail.followRemark || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('cooperation.applications.rejectReason')">
                {{ detail.rejectReason || '—' }}
              </NDescriptionsItem>
            </NDescriptions>

            <!-- 审核状态写（cooperation.audit） -->
            <div class="coop-apps__section">
              <h4 class="coop-apps__section-title">{{ t('cooperation.applications.auditSection') }}</h4>
              <div class="coop-apps__field">
                <label class="coop-apps__label">{{ t('cooperation.applications.decision') }}</label>
                <NSelect
                  :value="auditDraft.decision"
                  :options="decisionOptions"
                  @update:value="(v: CooperationDecision) => setDecision(v)"
                />
              </div>
              <div v-if="decisionNeedsReason(auditDraft.decision)" class="coop-apps__field">
                <label class="coop-apps__label">{{ t('cooperation.applications.reason') }}</label>
                <NInput
                  v-model:value="auditDraft.reason"
                  type="textarea"
                  :autosize="{ minRows: 2, maxRows: 4 }"
                  :placeholder="t('cooperation.applications.reasonPlaceholder')"
                />
              </div>
              <NButton
                type="primary"
                :loading="auditing"
                :disabled="!canAudit()"
                @click="onAudit"
              >
                {{ t('cooperation.applications.saveAudit') }}
              </NButton>
            </div>

            <NDivider class="coop-apps__divider" />

            <!-- 分配跟进人（cooperation.assign） -->
            <div class="coop-apps__section">
              <h4 class="coop-apps__section-title">{{ t('cooperation.applications.assignSection') }}</h4>
              <div class="coop-apps__field">
                <label class="coop-apps__label">{{ t('cooperation.applications.assignee') }}</label>
                <NSelect
                  v-model:value="assignDraft"
                  :options="assigneeFormOptions"
                  :placeholder="t('cooperation.applications.assigneePlaceholder')"
                />
              </div>
              <NButton :loading="assigning" :disabled="!canAssign()" @click="onAssign">
                {{ t('cooperation.applications.saveAssign') }}
              </NButton>
            </div>

            <NDivider class="coop-apps__divider" />

            <!-- 记录跟进 / 联系（cooperation.audit） -->
            <div class="coop-apps__section">
              <h4 class="coop-apps__section-title">{{ t('cooperation.applications.followSection') }}</h4>
              <div class="coop-apps__field">
                <label class="coop-apps__label">{{ t('cooperation.applications.followRemark') }}</label>
                <NInput
                  v-model:value="followDraft.remark"
                  type="textarea"
                  :autosize="{ minRows: 2, maxRows: 4 }"
                  :placeholder="t('cooperation.applications.followPlaceholder')"
                />
              </div>
              <NCheckbox v-model:checked="followDraft.contact">
                {{ t('cooperation.applications.markContact') }}
              </NCheckbox>
              <p class="coop-apps__contact-hint">{{ t('cooperation.applications.contactHint') }}</p>
              <NButton :loading="following" :disabled="!canAudit()" @click="onFollow">
                {{ t('cooperation.applications.saveFollow') }}
              </NButton>
            </div>

            <NDivider class="coop-apps__divider" />

            <!-- 跟进记录 / 操作日志时间线（AC#2） -->
            <div class="coop-apps__section">
              <h4 class="coop-apps__section-title">{{ t('cooperation.applications.timeline') }}</h4>
              <NEmpty
                v-if="detail.followLogs.length === 0"
                size="small"
                :description="t('cooperation.applications.noLogs')"
              />
              <NTimeline v-else>
                <NTimelineItem
                  v-for="log in detail.followLogs"
                  :key="log.id"
                  :type="logType(log.action)"
                  :title="t(`cooperation.logAction.${log.action}`)"
                  :time="log.createdAt"
                >
                  <div class="coop-apps__log">
                    <span v-if="log.statusFrom || log.statusTo" class="coop-apps__log-status">
                      {{ log.statusFrom ? t(`cooperation.statusOptions.${log.statusFrom}`) : '—' }}
                      →
                      {{ log.statusTo ? t(`cooperation.statusOptions.${log.statusTo}`) : '—' }}
                    </span>
                    <span v-if="log.remark" class="coop-apps__log-remark">{{ log.remark }}</span>
                    <span class="coop-apps__log-operator">
                      {{ t('cooperation.applications.operator') }}: {{ userName(log.operatorUserId) }}
                    </span>
                  </div>
                </NTimelineItem>
              </NTimeline>
            </div>
          </NSpace>
        </ContentSkeleton>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.coop-apps {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.coop-apps__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.coop-apps__filter-input {
  width: 180px;
}

.coop-apps__filter-select {
  width: 150px;
}

.coop-apps__section {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.coop-apps__section-title {
  margin: 0;
  font-size: 14px;
  color: var(--text-title);
}

.coop-apps__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.coop-apps__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.coop-apps__divider {
  margin: 0;
}

.coop-apps__contact-hint {
  margin: 0;
  color: var(--text-tertiary);
  font-size: 12px;
  line-height: 1.5;
}

.coop-apps__log {
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
  font-size: 13px;
  color: var(--text-secondary);
}

.coop-apps__log-operator {
  color: var(--text-tertiary);
  font-size: 12px;
}
</style>
