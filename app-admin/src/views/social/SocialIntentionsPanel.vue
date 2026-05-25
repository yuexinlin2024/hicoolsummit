<script setup lang="ts">
/**
 * 交流意向处理池面板（US-093 AC#1/#2）。
 *  - 列表：按 目标类型 / 交流类型 / 状态 / 提交人 / 公司 / 跟进人 / 提交时间 筛选（FilterBar + DataTable）；
 *  - 详情抽屉：只读原始表单（NDescriptions）+ 两类独立处理动作——
 *    处理状态写（decision: 转达 / 完成 / 关闭，关闭必填原因，social.process）、分配跟进人（social.assign）。
 * 各动作走各自后端端点（process/assign），完成后重拉详情 + 列表并 emit saved 刷新页头版本。
 * 后端处理池详情无操作时间线（仅意向行），故本面板不渲染时间线（区别于合作申请 US-092）。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NDatePicker,
  NDescriptions,
  NDescriptionsItem,
  NDivider,
  NEmpty,
  NInput,
  NSelect,
  NSpace,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState, FilterBar, FormDrawer } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import {
  assignSocialIntention,
  getSocialAssignees,
  getSocialIntention,
  getSocialIntentions,
  processSocialIntention,
} from '@/api/social'
import type {
  IntentionTargetType,
  IntentionType,
  SocialAssignee,
  SocialDecision,
  SocialIntention,
  SocialIntentionFilter,
  SocialIntentionStatus,
} from '@/types'
import {
  INTENTION_TARGET_TYPE_CODES,
  INTENTION_TYPE_CODES,
  SOCIAL_DECISION_CODES,
  SOCIAL_STATUS_CODES,
  decisionNeedsReason,
  socialStatusTagType,
  statusToDecision,
} from './socialDict'

const emit = defineEmits<{
  (e: 'saved'): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const canHandle = (): boolean => authStore.canAction('social.handle')

const loading = ref(true)
const error = ref(false)
const items = ref<SocialIntention[]>([])
const assignees = ref<SocialAssignee[]>([])

// —— 筛选：草稿 + 已应用快照（'' = 不限） ——
interface FilterDraft {
  targetType: IntentionTargetType | ''
  intentionType: IntentionType | ''
  status: SocialIntentionStatus | ''
  name: string
  company: string
  assigneeUserId: string
}
function emptyDraft(): FilterDraft {
  return { targetType: '', intentionType: '', status: '', name: '', company: '', assigneeUserId: '' }
}
const filterDraft = ref<FilterDraft>(emptyDraft())
const dateRange = ref<[string, string] | null>(null)
const applied = ref<SocialIntentionFilter>(buildFilter(emptyDraft(), null))

function buildFilter(draft: FilterDraft, range: [string, string] | null): SocialIntentionFilter {
  return {
    targetType: draft.targetType,
    intentionType: draft.intentionType,
    status: draft.status,
    name: draft.name.trim(),
    company: draft.company.trim(),
    assigneeUserId: draft.assigneeUserId,
    dateFrom: range?.[0] ?? '',
    dateTo: range?.[1] ?? '',
  }
}

// —— 详情抽屉 ——
const drawerShow = ref(false)
const detailLoading = ref(false)
const detail = ref<SocialIntention | null>(null)
const processing = ref(false)
const assigning = ref(false)
const processDraft = ref<{ decision: SocialDecision; remark: string; reason: string }>({
  decision: 'deliver',
  remark: '',
  reason: '',
})
const assignDraft = ref('')

// —— 选项 ——
const targetTypeFilterOptions = computed<SelectOption[]>(() => [
  { label: t('social.filter.allTargets'), value: '' },
  ...INTENTION_TARGET_TYPE_CODES.map((code) => ({
    label: t(`social.targetTypeOptions.${code}`),
    value: code,
  })),
])
const typeFilterOptions = computed<SelectOption[]>(() => [
  { label: t('social.filter.allTypes'), value: '' },
  ...INTENTION_TYPE_CODES.map((code) => ({ label: t(`social.typeOptions.${code}`), value: code })),
])
const statusFilterOptions = computed<SelectOption[]>(() => [
  { label: t('social.filter.allStatus'), value: '' },
  ...SOCIAL_STATUS_CODES.map((code) => ({ label: t(`social.statusOptions.${code}`), value: code })),
])
const assigneeFilterOptions = computed<SelectOption[]>(() => [
  { label: t('social.filter.allAssignee'), value: '' },
  ...assignees.value.map((a) => ({ label: a.name, value: a.userId })),
])
const assigneeFormOptions = computed<SelectOption[]>(() =>
  assignees.value.map((a) => ({ label: a.name, value: a.userId })),
)
const decisionOptions = computed<SelectOption[]>(() =>
  SOCIAL_DECISION_CODES.map((code) => ({ label: t(`social.decisionOptions.${code}`), value: code })),
)

/** 跟进人 / 处理人 user_id → 名称（找不到回退 id，空 → 占位）。 */
function userName(id: string): string {
  if (!id) return '—'
  return assignees.value.find((a) => a.userId === id)?.name ?? id
}

/** 目标展示文案：「类型 · #id」（无 id 仅类型）。 */
function targetText(it: SocialIntention): string {
  const type = it.targetType ? t(`social.targetTypeOptions.${it.targetType}`) : '—'
  return it.targetId ? `${type} · #${it.targetId}` : type
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const [list, ops] = await Promise.all([getSocialIntentions(applied.value), getSocialAssignees()])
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
    const data = await getSocialIntention(id)
    detail.value = data
    processDraft.value = {
      decision: statusToDecision(data.status),
      remark: '',
      reason: data.closeReason,
    }
    assignDraft.value = data.assigneeUserId
  } catch {
    // 错误已由请求层提示；抽屉显示空态供关闭重试
  } finally {
    detailLoading.value = false
  }
}

function setDecision(value: SocialDecision): void {
  processDraft.value = { ...processDraft.value, decision: value }
}

/** 重拉当前详情（动作完成后刷新只读区）。 */
async function reloadDetail(): Promise<void> {
  if (!detail.value) return
  try {
    detail.value = await getSocialIntention(detail.value.id)
  } catch {
    // 静默：列表已刷新，详情刷新失败不致命
  }
}

async function onProcess(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canHandle()) {
    naive.message?.error(t('social.intentions.noHandlePerm'))
    return
  }
  processing.value = true
  try {
    await processSocialIntention(current.id, {
      decision: processDraft.value.decision,
      remark: processDraft.value.remark,
      reason: processDraft.value.reason,
    })
    naive.message?.success(t('social.intentions.processSaved'))
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 校验错误（如关闭原因为空）已由请求层提示，保持抽屉打开供修正
  } finally {
    processing.value = false
  }
}

async function onAssign(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canHandle()) {
    naive.message?.error(t('social.intentions.noHandlePerm'))
    return
  }
  assigning.value = true
  try {
    await assignSocialIntention(current.id, assignDraft.value)
    naive.message?.success(t('social.intentions.assignSaved'))
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 未选择跟进人等错误已提示
  } finally {
    assigning.value = false
  }
}

// NTabs animated 惰性激活面板的 onMounted 钩子不稳定，setup 阶段直接拉取。
void load()

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('social.intentions.target'),
    key: 'target',
    width: 130,
    render: (row) => {
      const it = row as unknown as SocialIntention
      return h(NTag, { size: 'small', bordered: false }, () => targetText(it))
    },
  },
  {
    title: t('social.intentions.intentionType'),
    key: 'intentionType',
    width: 110,
    render: (row) => {
      const type = (row as unknown as SocialIntention).intentionType
      return type ? t(`social.typeOptions.${type}`) : '—'
    },
  },
  {
    title: t('social.intentions.submitterName'),
    key: 'submitterName',
    minWidth: 96,
    render: (row) => (row as unknown as SocialIntention).submitterName || '—',
  },
  {
    title: t('social.intentions.company'),
    key: 'submitterCompany',
    minWidth: 150,
    render: (row) => (row as unknown as SocialIntention).submitterCompany || '—',
  },
  {
    title: t('social.intentions.status'),
    key: 'status',
    width: 96,
    render: (row) => {
      const status = (row as unknown as SocialIntention).status
      return h(
        NTag,
        { size: 'small', type: socialStatusTagType(status), bordered: false },
        () => t(`social.statusOptions.${status}`),
      )
    },
  },
  {
    title: t('social.intentions.assignee'),
    key: 'assigneeUserId',
    width: 110,
    render: (row) => {
      const id = (row as unknown as SocialIntention).assigneeUserId
      return id
        ? userName(id)
        : h(NTag, { size: 'small', type: 'default', bordered: false }, () =>
            t('social.intentions.unassigned'),
          )
    },
  },
  {
    title: t('social.intentions.createdAt'),
    key: 'createdAt',
    width: 160,
    render: (row) => (row as unknown as SocialIntention).createdAt || '—',
  },
  {
    title: t('social.intentions.actions'),
    key: 'actions',
    width: 88,
    render: (row) => {
      const it = row as unknown as SocialIntention
      return h(NButton, { size: 'small', onClick: () => void openDetail(it.id) }, () =>
        t('social.intentions.process'),
      )
    },
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="social-int">
      <FilterBar @search="onSearch" @reset="onReset">
        <NSelect
          v-model:value="filterDraft.targetType"
          :options="targetTypeFilterOptions"
          class="social-int__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.intentionType"
          :options="typeFilterOptions"
          class="social-int__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.status"
          :options="statusFilterOptions"
          class="social-int__filter-select"
        />
        <NInput
          v-model:value="filterDraft.name"
          clearable
          :placeholder="t('social.intentions.namePlaceholder')"
          class="social-int__filter-input"
        />
        <NInput
          v-model:value="filterDraft.company"
          clearable
          :placeholder="t('social.intentions.companyPlaceholder')"
          class="social-int__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.assigneeUserId"
          :options="assigneeFilterOptions"
          class="social-int__filter-select"
        />
        <NDatePicker
          v-model:formatted-value="dateRange"
          type="daterange"
          value-format="yyyy-MM-dd"
          clearable
          :start-placeholder="t('social.intentions.dateFrom')"
          :end-placeholder="t('social.intentions.dateTo')"
        />
      </FilterBar>

      <p class="social-int__hint">{{ t('social.intentions.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="640"
        :title="t('social.intentions.detailTitle')"
        :submitting="false"
        @submit="() => (drawerShow = false)"
      >
        <ContentSkeleton :loading="detailLoading" :rows="8">
          <NEmpty v-if="!detail" :description="t('common.empty')" />
          <NSpace v-else vertical :size="20">
            <!-- 只读原始表单（AC#1） -->
            <NDescriptions
              label-placement="left"
              bordered
              :column="1"
              size="small"
              :title="t('social.intentions.detailFormTitle')"
            >
              <NDescriptionsItem :label="t('social.intentions.target')">
                {{ targetText(detail) }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.intentionType')">
                {{ detail.intentionType ? t(`social.typeOptions.${detail.intentionType}`) : '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.status')">
                <NTag size="small" :type="socialStatusTagType(detail.status)" :bordered="false">
                  {{ t(`social.statusOptions.${detail.status}`) }}
                </NTag>
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.submitterName')">
                {{ detail.submitterName || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.submitterTitle')">
                {{ detail.submitterTitle || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.company')">
                {{ detail.submitterCompany || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.mobile')">
                {{ detail.submitterMobile || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.email')">
                {{ detail.submitterEmail || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.purpose')">
                {{ detail.purpose || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.message')">
                {{ detail.message || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.assignee')">
                {{ userName(detail.assigneeUserId) }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.deliveredAt')">
                {{ detail.deliveredAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.processRemark')">
                {{ detail.processRemark || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.closeReason')">
                {{ detail.closeReason || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.intentions.processedInfo')">
                {{ detail.processedAt ? `${detail.processedAt}（${userName(detail.processedBy)}）` : '—' }}
              </NDescriptionsItem>
            </NDescriptions>

            <!-- 处理状态写（social.process） -->
            <div class="social-int__section">
              <h4 class="social-int__section-title">{{ t('social.intentions.processSection') }}</h4>
              <div class="social-int__field">
                <label class="social-int__label">{{ t('social.intentions.decision') }}</label>
                <NSelect
                  :value="processDraft.decision"
                  :options="decisionOptions"
                  @update:value="(v: SocialDecision) => setDecision(v)"
                />
              </div>
              <div class="social-int__field">
                <label class="social-int__label">{{ t('social.intentions.processRemark') }}</label>
                <NInput
                  v-model:value="processDraft.remark"
                  type="textarea"
                  :autosize="{ minRows: 2, maxRows: 4 }"
                  :placeholder="t('social.intentions.remarkPlaceholder')"
                />
              </div>
              <div v-if="decisionNeedsReason(processDraft.decision)" class="social-int__field">
                <label class="social-int__label">{{ t('social.intentions.closeReason') }}</label>
                <NInput
                  v-model:value="processDraft.reason"
                  type="textarea"
                  :autosize="{ minRows: 2, maxRows: 4 }"
                  :placeholder="t('social.intentions.reasonPlaceholder')"
                />
              </div>
              <NButton
                type="primary"
                :loading="processing"
                :disabled="!canHandle()"
                @click="onProcess"
              >
                {{ t('social.intentions.saveProcess') }}
              </NButton>
            </div>

            <NDivider class="social-int__divider" />

            <!-- 分配跟进人（social.assign） -->
            <div class="social-int__section">
              <h4 class="social-int__section-title">{{ t('social.intentions.assignSection') }}</h4>
              <div class="social-int__field">
                <label class="social-int__label">{{ t('social.intentions.assignee') }}</label>
                <NSelect
                  v-model:value="assignDraft"
                  :options="assigneeFormOptions"
                  :placeholder="t('social.intentions.assigneePlaceholder')"
                />
              </div>
              <NButton :loading="assigning" :disabled="!canHandle()" @click="onAssign">
                {{ t('social.intentions.saveAssign') }}
              </NButton>
            </div>
          </NSpace>
        </ContentSkeleton>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.social-int {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.social-int__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.social-int__filter-input {
  width: 180px;
}

.social-int__filter-select {
  width: 150px;
}

.social-int__section {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.social-int__section-title {
  margin: 0;
  font-size: 14px;
  color: var(--text-title);
}

.social-int__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.social-int__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.social-int__divider {
  margin: 0;
}
</style>
