<script setup lang="ts">
/**
 * 名片交换申请管理面板（US-094）。
 *  - 列表：按 申请状态 / 申请人 / 被申请嘉宾 / 发起时间 筛选（FilterBar + DataTable）；
 *    展示申请状态与联系方式授权状态两列。
 *  - 详情抽屉：只读申请信息（NDescriptions）+ 处理动作——
 *    · 待处理：同意 / 拒绝（同意自动生成长期联系方式查看授权，AC#1/#2）；
 *    · 已同意 + 授权有效：手动撤销授权（AC#2 已同意历史授权默认有效，除非手动撤销）。
 * 各动作走各自后端端点（respond / contact-access revoke），完成后重拉详情 + 列表并 emit saved 刷新页头版本。
 * 嘉宾关闭名片仅隐藏 C 端新申请入口，已生成授权不自动撤销（targetCardClosed 仅作展示提示）。
 */
import { computed, h, ref } from 'vue'
import {
  NAlert,
  NButton,
  NDatePicker,
  NDescriptions,
  NDescriptionsItem,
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
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import {
  getCardExchangeRequest,
  getCardExchangeRequests,
  respondCardExchange,
  revokeContactAccess,
} from '@/api/social'
import type {
  CardExchangeDecision,
  CardExchangeFilter,
  CardExchangeRequest,
  CardExchangeStatus,
} from '@/types'
import {
  CARD_EXCHANGE_STATUS_CODES,
  cardExchangeStatusTagType,
  contactAccessStatusTagType,
} from './socialDict'

const emit = defineEmits<{
  (e: 'saved'): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const confirm = useConfirm()
const canHandle = (): boolean => authStore.canAction('social.handle')

const loading = ref(true)
const error = ref(false)
const items = ref<CardExchangeRequest[]>([])

// —— 筛选：草稿 + 已应用快照（'' = 不限） ——
interface FilterDraft {
  status: CardExchangeStatus | ''
  applicantName: string
  targetName: string
}
function emptyDraft(): FilterDraft {
  return { status: '', applicantName: '', targetName: '' }
}
const filterDraft = ref<FilterDraft>(emptyDraft())
const dateRange = ref<[string, string] | null>(null)
const applied = ref<CardExchangeFilter>(buildFilter(emptyDraft(), null))

function buildFilter(draft: FilterDraft, range: [string, string] | null): CardExchangeFilter {
  return {
    status: draft.status,
    applicantName: draft.applicantName.trim(),
    targetName: draft.targetName.trim(),
    dateFrom: range?.[0] ?? '',
    dateTo: range?.[1] ?? '',
  }
}

// —— 详情抽屉 ——
const drawerShow = ref(false)
const detailLoading = ref(false)
const detail = ref<CardExchangeRequest | null>(null)
const responding = ref(false)
const revoking = ref(false)

// —— 选项 ——
const statusFilterOptions = computed<SelectOption[]>(() => [
  { label: t('social.filter.allStatus'), value: '' },
  ...CARD_EXCHANGE_STATUS_CODES.map((code) => ({
    label: t(`social.exchangeStatusOptions.${code}`),
    value: code,
  })),
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getCardExchangeRequests(applied.value)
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
    detail.value = await getCardExchangeRequest(id)
  } catch {
    // 错误已由请求层提示；抽屉显示空态供关闭重试
  } finally {
    detailLoading.value = false
  }
}

/** 重拉当前详情（动作完成后刷新只读区）。 */
async function reloadDetail(): Promise<void> {
  if (!detail.value) return
  try {
    detail.value = await getCardExchangeRequest(detail.value.id)
  } catch {
    // 静默：列表已刷新，详情刷新失败不致命
  }
}

async function onRespond(decision: CardExchangeDecision): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canHandle()) {
    naive.message?.error(t('social.cardExchange.noHandlePerm'))
    return
  }
  const ok = await confirm({
    content:
      decision === 'agree'
        ? t('social.cardExchange.agreeConfirm')
        : t('social.cardExchange.rejectConfirm'),
  })
  if (!ok) return
  responding.value = true
  try {
    await respondCardExchange(current.id, decision)
    naive.message?.success(
      decision === 'agree' ? t('social.cardExchange.agreed') : t('social.cardExchange.rejected'),
    )
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 已处理 / 权限等错误已由请求层提示，保持抽屉打开
  } finally {
    responding.value = false
  }
}

async function onRevoke(): Promise<void> {
  const current = detail.value
  if (!current) return
  if (!canHandle()) {
    naive.message?.error(t('social.cardExchange.noHandlePerm'))
    return
  }
  const ok = await confirm({ content: t('social.cardExchange.revokeConfirm') })
  if (!ok) return
  revoking.value = true
  try {
    await revokeContactAccess(current.id)
    naive.message?.success(t('social.cardExchange.revoked'))
    await Promise.all([reloadDetail(), load()])
    emit('saved')
  } catch {
    // 不可撤销 / 权限等错误已提示
  } finally {
    revoking.value = false
  }
}

// NTabs animated 惰性激活面板的 onMounted 钩子不稳定，setup 阶段直接拉取。
void load()

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('social.cardExchange.applicant'),
    key: 'applicantName',
    minWidth: 96,
    render: (row) => (row as unknown as CardExchangeRequest).applicantName || '—',
  },
  {
    title: t('social.cardExchange.applicantCompany'),
    key: 'applicantCompany',
    minWidth: 150,
    render: (row) => (row as unknown as CardExchangeRequest).applicantCompany || '—',
  },
  {
    title: t('social.cardExchange.target'),
    key: 'targetName',
    minWidth: 96,
    render: (row) => (row as unknown as CardExchangeRequest).targetName || '—',
  },
  {
    title: t('social.cardExchange.status'),
    key: 'status',
    width: 96,
    render: (row) => {
      const status = (row as unknown as CardExchangeRequest).status
      return h(
        NTag,
        { size: 'small', type: cardExchangeStatusTagType(status), bordered: false },
        () => t(`social.exchangeStatusOptions.${status}`),
      )
    },
  },
  {
    title: t('social.cardExchange.accessStatus'),
    key: 'accessStatus',
    width: 110,
    render: (row) => {
      const access = (row as unknown as CardExchangeRequest).accessStatus
      return h(
        NTag,
        { size: 'small', type: contactAccessStatusTagType(access), bordered: false },
        () => t(`social.accessStatusOptions.${access}`),
      )
    },
  },
  {
    title: t('social.cardExchange.createdAt'),
    key: 'createdAt',
    width: 160,
    render: (row) => (row as unknown as CardExchangeRequest).createdAt || '—',
  },
  {
    title: t('social.cardExchange.actions'),
    key: 'actions',
    width: 88,
    render: (row) => {
      const req = row as unknown as CardExchangeRequest
      return h(NButton, { size: 'small', onClick: () => void openDetail(req.id) }, () =>
        t('social.cardExchange.view'),
      )
    },
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="card-ex">
      <FilterBar @search="onSearch" @reset="onReset">
        <NSelect
          v-model:value="filterDraft.status"
          :options="statusFilterOptions"
          class="card-ex__filter-select"
        />
        <NInput
          v-model:value="filterDraft.applicantName"
          clearable
          :placeholder="t('social.cardExchange.applicantNamePlaceholder')"
          class="card-ex__filter-input"
        />
        <NInput
          v-model:value="filterDraft.targetName"
          clearable
          :placeholder="t('social.cardExchange.targetNamePlaceholder')"
          class="card-ex__filter-input"
        />
        <NDatePicker
          v-model:formatted-value="dateRange"
          type="daterange"
          value-format="yyyy-MM-dd"
          clearable
          :start-placeholder="t('social.cardExchange.dateFrom')"
          :end-placeholder="t('social.cardExchange.dateTo')"
        />
      </FilterBar>

      <p class="card-ex__hint">{{ t('social.cardExchange.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="640"
        :title="t('social.cardExchange.detailTitle')"
        :submitting="false"
        @submit="() => (drawerShow = false)"
      >
        <ContentSkeleton :loading="detailLoading" :rows="8">
          <NEmpty v-if="!detail" :description="t('social.cardExchange.empty')" />
          <NSpace v-else vertical :size="20">
            <!-- 只读申请信息（AC#1） -->
            <NDescriptions
              label-placement="left"
              bordered
              :column="1"
              size="small"
              :title="t('social.cardExchange.detailFormTitle')"
            >
              <NDescriptionsItem :label="t('social.cardExchange.applicant')">
                {{ detail.applicantName || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.applicantTitle')">
                {{ detail.applicantTitle || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.applicantCompany')">
                {{ detail.applicantCompany || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.applicantMobile')">
                {{ detail.applicantMobile || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.applicantEmail')">
                {{ detail.applicantEmail || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.target')">
                {{ detail.targetName || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.targetCompany')">
                {{ detail.targetCompany || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.applyMessage')">
                {{ detail.applyMessage || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.status')">
                <NTag size="small" :type="cardExchangeStatusTagType(detail.status)" :bordered="false">
                  {{ t(`social.exchangeStatusOptions.${detail.status}`) }}
                </NTag>
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.accessStatus')">
                <NTag
                  size="small"
                  :type="contactAccessStatusTagType(detail.accessStatus)"
                  :bordered="false"
                >
                  {{ t(`social.accessStatusOptions.${detail.accessStatus}`) }}
                </NTag>
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.grantedAt')">
                {{ detail.grantedAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.revokedAt')">
                {{ detail.revokedAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.cardClosed')">
                {{
                  detail.targetCardClosed
                    ? t('social.cardExchange.cardClosedYes')
                    : t('social.cardExchange.cardClosedNo')
                }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.createdAt')">
                {{ detail.createdAt || '—' }}
              </NDescriptionsItem>
              <NDescriptionsItem :label="t('social.cardExchange.respondedInfo')">
                {{ detail.respondedAt ? `${detail.respondedAt}（#${detail.respondedBy || '—'}）` : '—' }}
              </NDescriptionsItem>
            </NDescriptions>

            <!-- 处理动作 -->
            <div class="card-ex__section">
              <h4 class="card-ex__section-title">{{ t('social.cardExchange.respondSection') }}</h4>

              <!-- 待处理：同意 / 拒绝 -->
              <template v-if="detail.status === 'pending'">
                <NSpace>
                  <NButton
                    type="primary"
                    :loading="responding"
                    :disabled="!canHandle()"
                    @click="onRespond('agree')"
                  >
                    {{ t('social.cardExchange.agree') }}
                  </NButton>
                  <NButton
                    type="error"
                    ghost
                    :loading="responding"
                    :disabled="!canHandle()"
                    @click="onRespond('reject')"
                  >
                    {{ t('social.cardExchange.reject') }}
                  </NButton>
                </NSpace>
              </template>

              <!-- 已同意 + 授权有效：手动撤销授权（AC#2） -->
              <template v-else-if="detail.status === 'agreed' && detail.accessStatus === 'active'">
                <NAlert type="success" :bordered="false" :show-icon="true">
                  {{ t('social.cardExchange.accessActiveHint') }}
                </NAlert>
                <NButton
                  type="error"
                  ghost
                  :loading="revoking"
                  :disabled="!canHandle()"
                  @click="onRevoke"
                >
                  {{ t('social.cardExchange.revoke') }}
                </NButton>
              </template>

              <!-- 已撤销授权 -->
              <template v-else-if="detail.accessStatus === 'revoked'">
                <NAlert type="warning" :bordered="false" :show-icon="true">
                  {{ t('social.cardExchange.accessRevokedHint') }}
                </NAlert>
              </template>

              <!-- 其余终态（拒绝 / 撤回）：无可操作 -->
              <p v-else class="card-ex__note">{{ t('social.cardExchange.noAction') }}</p>
            </div>
          </NSpace>
        </ContentSkeleton>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.card-ex {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.card-ex__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.card-ex__filter-input {
  width: 180px;
}

.card-ex__filter-select {
  width: 150px;
}

.card-ex__section {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.card-ex__section-title {
  margin: 0;
  font-size: 14px;
  color: var(--text-title);
}

.card-ex__note {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
