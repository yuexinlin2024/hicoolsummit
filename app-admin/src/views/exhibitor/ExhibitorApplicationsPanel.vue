<script setup lang="ts">
/**
 * 展商申请审核与账号绑定面板（US-089）。
 *  - AC1：审核字段 申请人 / 手机 / 邮箱 / 公司 / 职位 / 意向面积 / 业务方向 / 留言 + 审核状态 + 驳回原因；
 *  - AC2：通过后建立「用户账号 ↔ 展商主体」唯一绑定（一账号一主体）。
 * 列表（FilterBar 关键词 + 状态筛选 + DataTable 本地分页）+ 审核抽屉（只读申请详情 NDescriptions + 审核表单）。
 * 审核走 exhibitor.audit 权限闸；「通过」涉及绑定，额外需 exhibitor.bind 权限。保存成功刷新版本（emit saved）。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NDescriptions,
  NDescriptionsItem,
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
import { pickText } from '@/utils/lang'
import { useAuthStore } from '@/stores/auth'
import {
  auditExhibitorApplication,
  getExhibitorApplications,
  getExhibitors,
} from '@/api/exhibitor'
import type { Locale } from '@/i18n'
import type {
  AdminExhibitor,
  ExhibitorApplication,
  ExhibitorApplicationStatus,
} from '@/types'
import { APPLICATION_STATUS_CODES, applicationStatusTagType } from './exhibitorDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const canAudit = (): boolean => authStore.canAction('exhibitor.audit')
const canBind = (): boolean => authStore.canAction('exhibitor.bind')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<ExhibitorApplication[]>([])
const entities = ref<AdminExhibitor[]>([])

// —— 审核抽屉：当前申请 + 审核草稿 ——
const drawerShow = ref(false)
const current = ref<ExhibitorApplication | null>(null)
interface AuditDraft {
  status: ExhibitorApplicationStatus
  rejectReason: string
  boundUserAccount: string
  boundExhibitorId: string
}
const auditDraft = ref<AuditDraft>({
  status: 'pending',
  rejectReason: '',
  boundUserAccount: '',
  boundExhibitorId: '',
})

// —— 筛选：草稿 + 已应用快照 ——
interface ApplicationFilter {
  keyword: string
  status: ExhibitorApplicationStatus | 'all'
}
function emptyFilter(): ApplicationFilter {
  return { keyword: '', status: 'all' }
}
const filterDraft = ref<ApplicationFilter>(emptyFilter())
const appliedFilter = ref<ApplicationFilter>(emptyFilter())

const statusFilterOptions = computed<SelectOption[]>(() => [
  { label: t('exhibitor.filter.all'), value: 'all' },
  ...APPLICATION_STATUS_CODES.map((code) => ({
    label: t(`exhibitor.applicationStatus.${code}`),
    value: code,
  })),
])
const statusFormOptions = computed<SelectOption[]>(() =>
  APPLICATION_STATUS_CODES.map((code) => ({
    label: t(`exhibitor.applicationStatus.${code}`),
    value: code,
  })),
)

/** 绑定展商主体下拉项：名称（当前语言）+ 已绑账号提示。 */
const exhibitorOptions = computed<SelectOption[]>(() => {
  const lang = locale.value as Locale
  return entities.value.map((e) => {
    const name = pickText(e.name, lang) || e.id
    const bound = e.boundUserAccount ? `（${e.boundUserAccount}）` : ''
    return { label: `${name}${bound}`, value: e.id }
  })
})

const displayItems = computed<ExhibitorApplication[]>(() => {
  const f = appliedFilter.value
  const kw = f.keyword.trim().toLowerCase()
  return items.value.filter((item) => {
    if (kw) {
      const hay = `${item.contactName} ${item.company} ${item.phone} ${item.email}`.toLowerCase()
      if (!hay.includes(kw)) return false
    }
    if (f.status !== 'all' && item.status !== f.status) return false
    return true
  })
})

const tableData = computed(() => displayItems.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const [apps, ents] = await Promise.all([getExhibitorApplications(), getExhibitors()])
    items.value = apps
    entities.value = ents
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
    status: found.status,
    rejectReason: found.rejectReason,
    // 通过时默认以申请人手机号为绑定账号（运营可改为邮箱）。
    boundUserAccount: found.boundUserAccount || found.phone,
    boundExhibitorId: found.boundExhibitorId,
  }
  drawerShow.value = true
}

function setStatus(value: ExhibitorApplicationStatus): void {
  auditDraft.value = { ...auditDraft.value, status: value }
}
function setBoundExhibitor(value: string): void {
  auditDraft.value = { ...auditDraft.value, boundExhibitorId: value }
}

async function onAuditSubmit(): Promise<void> {
  const app = current.value
  if (!app) return
  if (!canAudit()) {
    naive.message?.error(t('exhibitor.applications.noAuditPerm'))
    return
  }
  const draft = auditDraft.value
  // 「通过」涉及账号↔主体绑定，额外需绑定权限。
  if (draft.status === 'approved' && !canBind()) {
    naive.message?.error(t('exhibitor.applications.noBindPerm'))
    return
  }
  submitting.value = true
  try {
    const result = await auditExhibitorApplication(app.id, {
      status: draft.status,
      rejectReason: draft.rejectReason,
      boundUserAccount: draft.boundUserAccount,
      boundExhibitorId: draft.boundExhibitorId,
    })
    naive.message?.success(t('exhibitor.applications.auditSaved'))
    emit('saved', result.version)
    drawerShow.value = false
    // 绑定可能回写展商主体，重新拉取保证列表 / 下拉一致。
    await load()
  } catch {
    // 错误（校验 / 唯一性冲突）已由请求层统一提示，抽屉保持打开供修正。
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('exhibitor.applications.contactName'),
    key: 'contactName',
    minWidth: 100,
    render: (row) => (row as unknown as ExhibitorApplication).contactName || '—',
  },
  {
    title: t('exhibitor.applications.company'),
    key: 'company',
    minWidth: 160,
    render: (row) => (row as unknown as ExhibitorApplication).company || '—',
  },
  {
    title: t('exhibitor.applications.phone'),
    key: 'phone',
    width: 130,
    render: (row) => (row as unknown as ExhibitorApplication).phone || '—',
  },
  {
    title: t('exhibitor.applications.intendedArea'),
    key: 'intendedArea',
    width: 150,
    render: (row) => (row as unknown as ExhibitorApplication).intendedArea || '—',
  },
  {
    title: t('exhibitor.applications.status'),
    key: 'status',
    width: 96,
    render: (row) => {
      const status = (row as unknown as ExhibitorApplication).status
      return h(NTag, { size: 'small', type: applicationStatusTagType(status), bordered: false }, () =>
        t(`exhibitor.applicationStatus.${status}`),
      )
    },
  },
  {
    title: t('exhibitor.applications.boundAccount'),
    key: 'boundAccount',
    width: 160,
    render: (row) => {
      const account = (row as unknown as ExhibitorApplication).boundUserAccount
      return account
        ? account
        : h(NTag, { size: 'small', type: 'default', bordered: false }, () =>
            t('exhibitor.entities.unbound'),
          )
    },
  },
  {
    title: t('exhibitor.entities.actions'),
    key: 'actions',
    width: 96,
    render: (row) => {
      const item = row as unknown as ExhibitorApplication
      return h(
        NButton,
        { size: 'small', disabled: !canAudit(), onClick: () => openAudit(item.id) },
        () => t('exhibitor.applications.audit'),
      )
    },
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="exhibitor-apps">
      <FilterBar @search="onSearch" @reset="onReset">
        <NInput
          v-model:value="filterDraft.keyword"
          clearable
          :placeholder="t('exhibitor.applications.keywordPlaceholder')"
          class="exhibitor-apps__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.status"
          :options="statusFilterOptions"
          class="exhibitor-apps__filter-select"
        />
      </FilterBar>

      <p class="exhibitor-apps__hint">{{ t('exhibitor.applications.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="600"
        :submitting="submitting"
        :title="t('exhibitor.applications.auditTitle')"
        @submit="onAuditSubmit"
      >
        <NSpace v-if="current" vertical :size="20">
          <!-- 只读申请详情（AC1 审核字段） -->
          <NDescriptions
            label-placement="left"
            bordered
            :column="1"
            size="small"
            :title="t('exhibitor.applications.detailTitle')"
          >
            <NDescriptionsItem :label="t('exhibitor.applications.contactName')">
              {{ current.contactName || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.phone')">
              {{ current.phone || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.email')">
              {{ current.email || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.company')">
              {{ current.company || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.position')">
              {{ current.position || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.intendedArea')">
              {{ current.intendedArea || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.businessDirection')">
              {{ current.businessDirection || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('exhibitor.applications.message')">
              {{ current.message || '—' }}
            </NDescriptionsItem>
          </NDescriptions>

          <!-- 审核操作 -->
          <div class="exhibitor-apps__field">
            <label class="exhibitor-apps__label">{{ t('exhibitor.applications.status') }}</label>
            <NSelect
              :value="auditDraft.status"
              :options="statusFormOptions"
              @update:value="(v: ExhibitorApplicationStatus) => setStatus(v)"
            />
          </div>

          <div v-if="auditDraft.status === 'rejected'" class="exhibitor-apps__field">
            <label class="exhibitor-apps__label">{{ t('exhibitor.applications.rejectReason') }}</label>
            <NInput
              v-model:value="auditDraft.rejectReason"
              type="textarea"
              :autosize="{ minRows: 2, maxRows: 4 }"
              :placeholder="t('exhibitor.applications.rejectReasonPlaceholder')"
            />
          </div>

          <template v-if="auditDraft.status === 'approved'">
            <p class="exhibitor-apps__bind-hint">{{ t('exhibitor.applications.bindHint') }}</p>
            <div class="exhibitor-apps__field">
              <label class="exhibitor-apps__label">
                {{ t('exhibitor.applications.boundUserAccount') }}
              </label>
              <NInput
                v-model:value="auditDraft.boundUserAccount"
                :placeholder="t('exhibitor.applications.boundAccountPlaceholder')"
              />
            </div>
            <div class="exhibitor-apps__field">
              <label class="exhibitor-apps__label">
                {{ t('exhibitor.applications.boundExhibitor') }}
              </label>
              <NSelect
                :value="auditDraft.boundExhibitorId || null"
                :options="exhibitorOptions"
                filterable
                :placeholder="t('exhibitor.applications.boundExhibitorPlaceholder')"
                @update:value="(v: string) => setBoundExhibitor(v)"
              />
            </div>
          </template>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.exhibitor-apps {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.exhibitor-apps__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.exhibitor-apps__filter-input {
  width: 240px;
}

.exhibitor-apps__filter-select {
  width: 150px;
}

.exhibitor-apps__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.exhibitor-apps__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.exhibitor-apps__bind-hint {
  margin: 0;
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--bg-subtle);
  color: var(--text-secondary);
  font-size: 12px;
  line-height: 1.5;
}
</style>
