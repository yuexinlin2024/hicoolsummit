<script setup lang="ts">
/**
 * 通知推送管理面板（US-097）：配置并发送站内通知与系统推送。
 * 字段：类型* / 标题* / 内容* / 标签色 / 投递通道（站内恒发 + Push / 微信订阅消息 / 短信）/
 *       跳转链接 / 目标页 / 发送对象 / 发送时间（即时 / 定时）/ 是否已发送。
 * 列表筛选：标题关键词 / 类型 / 通道 / 状态；新增 / 编辑用 FormDrawer，发送 / 删除用 useConfirm 命令式确认。
 * 「站内通知 vs 系统推送」由 channels 区分（insite=站内、push/wechat_subscribe/sms=系统推送）。
 * 写操作按 notify.send 权限闸控；保存仅持久化配置，发送动作对位后端 NotificationService::create。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NCheckbox,
  NDatePicker,
  NDescriptions,
  NDescriptionsItem,
  NDrawer,
  NDrawerContent,
  NInput,
  NSelect,
  NSpace,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import {
  BilingualInput,
  ContentSkeleton,
  DataTable,
  ErrorState,
  FilterBar,
  FormDrawer,
} from '@/components'
import { naive } from '@/utils/naive'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { pickText } from '@/utils/lang'
import type { Locale } from '@/i18n'
import {
  deleteNotification,
  getNotifications,
  saveNotification,
  sendNotification,
} from '@/api/notify'
import type {
  AdminNotification,
  NotificationFilter,
  NotifyAudienceType,
  NotifyChannel,
  NotifySendMode,
  NotifyTone,
  NotifyType,
} from '@/types'
import { displayTone, statusTagType, toneTagType } from './notifyDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const confirm = useConfirm()
const canManage = (): boolean => authStore.canAction('notify.send')

const NOTIFY_TYPES: NotifyType[] = [
  'agenda',
  'signup',
  'live',
  'ticket',
  'invite',
  'connect',
  'card_request',
  'system',
]
const TONES: NotifyTone[] = ['blue', 'green', 'gray', 'orange', 'red']
const AUDIENCE_TYPES: NotifyAudienceType[] = [
  'all',
  'audience',
  'speaker',
  'exhibitor',
  'staff',
  'custom',
]
const EXTERNAL_CHANNELS: NotifyChannel[] = ['push', 'wechat_subscribe', 'sms']

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<AdminNotification[]>([])

const drawerShow = ref(false)
const editingId = ref<string>('')
const draft = ref<AdminNotification>(blankNotification())

const detailShow = ref(false)
const detail = ref<AdminNotification | null>(null)

// —— 筛选：草稿（列表服务端筛选，onSearch/onReset 均 reload）——
interface PanelFilter {
  keyword: string
  type: string
  channel: string
  status: string
}
function emptyFilter(): PanelFilter {
  return { keyword: '', type: '', channel: '', status: '' }
}
const filterDraft = ref<PanelFilter>(emptyFilter())

function blankNotification(): AdminNotification {
  return {
    id: '',
    type: 'system',
    title: { zh: '', en: '' },
    content: { zh: '', en: '' },
    tone: '',
    link: '',
    targetPage: '',
    channels: ['insite'],
    audienceType: 'all',
    targetUserIds: '',
    sendMode: 'immediate',
    sendAt: '',
    status: 'draft',
    sent: false,
    recipientCount: 0,
    sentAt: '',
    createdAt: '',
    updatedAt: '',
  }
}

function typeLabel(value: NotifyType): string {
  return t(`notify.typeOptions.${value}`)
}
function channelLabel(value: NotifyChannel): string {
  return t(`notify.channelOptions.${value}`)
}
function audienceLabel(value: NotifyAudienceType): string {
  return t(`notify.audienceOptions.${value}`)
}

// —— 选项（表单内不含「全部」哨兵；筛选下拉单独前置「全部」项）——
const typeOptions = computed<SelectOption[]>(() =>
  NOTIFY_TYPES.map((v) => ({ label: typeLabel(v), value: v })),
)
const toneOptions = computed<SelectOption[]>(() => [
  { label: t('notify.toneOptions.auto'), value: '' },
  ...TONES.map((v) => ({ label: t(`notify.toneOptions.${v}`), value: v })),
])
const audienceOptions = computed<SelectOption[]>(() =>
  AUDIENCE_TYPES.map((v) => ({ label: audienceLabel(v), value: v })),
)
const sendModeOptions = computed<SelectOption[]>(() => [
  { label: t('notify.sendModeOptions.immediate'), value: 'immediate' },
  { label: t('notify.sendModeOptions.scheduled'), value: 'scheduled' },
])

const filterTypeOptions = computed<SelectOption[]>(() => [
  { label: t('notify.filter.allType'), value: '' },
  ...typeOptions.value,
])
const filterChannelOptions = computed<SelectOption[]>(() => [
  { label: t('notify.filter.allChannel'), value: '' },
  { label: channelLabel('insite'), value: 'insite' },
  ...EXTERNAL_CHANNELS.map((v) => ({ label: channelLabel(v), value: v })),
])
const filterStatusOptions = computed<SelectOption[]>(() => [
  { label: t('notify.filter.allStatus'), value: '' },
  { label: t('notify.statusOptions.draft'), value: 'draft' },
  { label: t('notify.statusOptions.scheduled'), value: 'scheduled' },
  { label: t('notify.statusOptions.sent'), value: 'sent' },
])

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

// —— 投递通道：insite 恒含（disabled 展示），外部通道增删保序 ——
function hasChannel(ch: NotifyChannel): boolean {
  return draft.value.channels.includes(ch)
}
function toggleChannel(ch: NotifyChannel, on: boolean): void {
  const set = new Set<NotifyChannel>(draft.value.channels)
  if (on) set.add(ch)
  else set.delete(ch)
  set.add('insite')
  const ordered: NotifyChannel[] = (['insite', ...EXTERNAL_CHANNELS] as NotifyChannel[]).filter(
    (c) => set.has(c),
  )
  draft.value = { ...draft.value, channels: ordered }
}

// —— 计划发送时间：''↔null 互转（避开空串 NDatePicker setup 崩溃）——
const sendAtModel = computed<string | null>({
  get: () => (draft.value.sendAt === '' ? null : draft.value.sendAt),
  set: (v) => {
    draft.value = { ...draft.value, sendAt: v ?? '' }
  },
})

function setType(v: NotifyType): void {
  draft.value = { ...draft.value, type: v }
}
function setTone(v: NotifyTone | ''): void {
  draft.value = { ...draft.value, tone: v }
}
function setAudience(v: NotifyAudienceType): void {
  draft.value = { ...draft.value, audienceType: v }
}
function setSendMode(v: NotifySendMode): void {
  // 切回即时发送时清空计划时间。
  draft.value = { ...draft.value, sendMode: v, sendAt: v === 'immediate' ? '' : draft.value.sendAt }
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const filter: Partial<NotificationFilter> = {
      keyword: filterDraft.value.keyword.trim(),
      type: filterDraft.value.type,
      channel: filterDraft.value.channel,
      status: filterDraft.value.status,
    }
    items.value = await getNotifications(filter)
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
  filterDraft.value = emptyFilter()
  void load()
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankNotification()
  drawerShow.value = true
}
function openEdit(row: AdminNotification): void {
  if (row.sent) {
    naive.message?.warning(t('notify.alreadySent'))
    return
  }
  editingId.value = row.id
  draft.value = JSON.parse(JSON.stringify(row)) as AdminNotification
  drawerShow.value = true
}
function openDetail(row: AdminNotification): void {
  detail.value = JSON.parse(JSON.stringify(row)) as AdminNotification
  detailShow.value = true
}

async function onDrawerSubmit(): Promise<void> {
  if (!canManage()) {
    naive.message?.error(t('notify.noPerm'))
    return
  }
  submitting.value = true
  try {
    await saveNotification({
      id: editingId.value,
      type: draft.value.type,
      title: draft.value.title,
      content: draft.value.content,
      tone: draft.value.tone,
      link: draft.value.link,
      targetPage: draft.value.targetPage,
      channels: draft.value.channels,
      audienceType: draft.value.audienceType,
      targetUserIds: draft.value.targetUserIds,
      sendMode: draft.value.sendMode,
      sendAt: draft.value.sendAt,
    })
    naive.message?.success(t('notify.saved'))
    drawerShow.value = false
    emit('saved', '')
    await load()
  } catch {
    // 校验错误已由请求层经 ApiError 提示，抽屉保持打开供修正
  } finally {
    submitting.value = false
  }
}

async function onSend(row: AdminNotification): Promise<void> {
  if (!canManage()) {
    naive.message?.error(t('notify.noPerm'))
    return
  }
  const ok = await confirm({
    title: t('notify.send'),
    content: t('notify.sendConfirm'),
    positiveText: t('notify.send'),
  })
  if (!ok) return
  try {
    const result = await sendNotification(row.id)
    naive.message?.success(t('notify.sent', { count: result.recipientCount }))
    emit('saved', '')
    await load()
  } catch {
    // 失败（已发送 / 校验）已由请求层提示
  }
}

async function onDelete(row: AdminNotification): Promise<void> {
  if (!canManage()) {
    naive.message?.error(t('notify.noPerm'))
    return
  }
  const ok = await confirm({
    title: t('notify.delete'),
    content: t('notify.deleteConfirm'),
    positiveText: t('notify.delete'),
  })
  if (!ok) return
  try {
    await deleteNotification(row.id)
    naive.message?.success(t('notify.deleted'))
    emit('saved', '')
    await load()
  } catch {
    // 失败已由请求层提示
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

function sendTimeText(row: AdminNotification): string {
  if (row.sent) return row.sentAt || '—'
  if (row.sendMode === 'scheduled') return row.sendAt || '—'
  return t('notify.immediateLabel')
}

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const manageable = canManage()
  return [
    {
      title: t('notify.typeLabel'),
      key: 'type',
      width: 116,
      render: (row) => {
        const item = row as unknown as AdminNotification
        return h(
          NTag,
          { size: 'small', type: toneTagType(displayTone(item.type, item.tone)), bordered: false },
          () => typeLabel(item.type),
        )
      },
    },
    {
      title: t('notify.titleLabel'),
      key: 'title',
      minWidth: 200,
      ellipsis: { tooltip: true },
      render: (row) =>
        pickText((row as unknown as AdminNotification).title, locale.value as Locale) || '—',
    },
    {
      title: t('notify.channelsLabel'),
      key: 'channels',
      width: 220,
      render: (row) => {
        const item = row as unknown as AdminNotification
        return h(
          NSpace,
          { size: 4, wrap: true },
          () =>
            item.channels.map((ch) =>
              h(
                NTag,
                {
                  key: ch,
                  size: 'small',
                  bordered: false,
                  type: ch === 'insite' ? 'info' : 'default',
                },
                () => channelLabel(ch),
              ),
            ),
        )
      },
    },
    {
      title: t('notify.audienceLabel'),
      key: 'audience',
      width: 150,
      render: (row) => {
        const item = row as unknown as AdminNotification
        if (item.audienceType === 'custom') {
          return `${audienceLabel('custom')}（${item.recipientCount}）`
        }
        return audienceLabel(item.audienceType)
      },
    },
    {
      title: t('notify.sendTimeLabel'),
      key: 'sendTime',
      width: 160,
      render: (row) => sendTimeText(row as unknown as AdminNotification),
    },
    {
      title: t('notify.statusLabel'),
      key: 'status',
      width: 96,
      render: (row) => {
        const item = row as unknown as AdminNotification
        return h(
          NTag,
          { size: 'small', type: statusTagType(item.status), bordered: false },
          () => t(`notify.statusOptions.${item.status}`),
        )
      },
    },
    {
      title: t('notify.recipientsLabel'),
      key: 'recipients',
      width: 96,
      render: (row) => {
        const item = row as unknown as AdminNotification
        return item.sent
          ? String(item.recipientCount)
          : `${t('notify.estimatePrefix')}${item.recipientCount}`
      },
    },
    {
      title: t('notify.actions'),
      key: 'actions',
      width: 220,
      render: (row) => {
        const item = row as unknown as AdminNotification
        const actions = [
          h(
            NButton,
            { size: 'small', tertiary: true, onClick: () => openDetail(item) },
            () => t('notify.view'),
          ),
        ]
        if (!item.sent) {
          actions.push(
            h(
              NButton,
              { size: 'small', disabled: !manageable, onClick: () => openEdit(item) },
              () => t('common.edit'),
            ),
            h(
              NButton,
              {
                size: 'small',
                type: 'primary',
                disabled: !manageable,
                onClick: () => {
                  void onSend(item)
                },
              },
              () => t('notify.send'),
            ),
            h(
              NButton,
              {
                size: 'small',
                type: 'error',
                quaternary: true,
                disabled: !manageable,
                onClick: () => {
                  void onDelete(item)
                },
              },
              () => t('notify.delete'),
            ),
          )
        }
        return h(NSpace, { size: 6, wrap: false }, () => actions)
      },
    },
  ]
})
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="notify-push">
      <FilterBar @search="onSearch" @reset="onReset">
        <NInput
          v-model:value="filterDraft.keyword"
          clearable
          :placeholder="t('notify.filter.keywordPlaceholder')"
          class="notify-push__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.type"
          :options="filterTypeOptions"
          class="notify-push__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.channel"
          :options="filterChannelOptions"
          class="notify-push__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.status"
          :options="filterStatusOptions"
          class="notify-push__filter-select"
        />
        <template #actions>
          <NButton type="primary" :disabled="!canManage()" @click="openAdd">
            {{ t('notify.add') }}
          </NButton>
        </template>
      </FilterBar>

      <p class="notify-push__hint">{{ t('notify.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <!-- 新增 / 编辑 -->
      <FormDrawer
        v-model:show="drawerShow"
        :width="600"
        :submitting="submitting"
        :title="editingId === '' ? t('notify.addTitle') : t('notify.editTitle')"
        @submit="onDrawerSubmit"
      >
        <NSpace vertical :size="16">
          <div class="notify-push__field">
            <label class="notify-push__label">
              {{ t('notify.typeLabel') }}<span class="notify-push__required">*</span>
            </label>
            <NSelect
              :value="draft.type"
              :options="typeOptions"
              @update:value="(v: NotifyType) => setType(v)"
            />
          </div>

          <div class="notify-push__field">
            <label class="notify-push__label">
              {{ t('notify.titleLabel') }}<span class="notify-push__required">*</span>
            </label>
            <BilingualInput v-model="draft.title" />
          </div>

          <div class="notify-push__field">
            <label class="notify-push__label">
              {{ t('notify.contentLabel') }}<span class="notify-push__required">*</span>
            </label>
            <BilingualInput v-model="draft.content" type="textarea" />
          </div>

          <div class="notify-push__field">
            <label class="notify-push__label">{{ t('notify.toneLabel') }}</label>
            <NSelect
              :value="draft.tone"
              :options="toneOptions"
              @update:value="(v: NotifyTone | '') => setTone(v)"
            />
          </div>

          <div class="notify-push__field">
            <label class="notify-push__label">{{ t('notify.channelsLabel') }}</label>
            <div class="notify-push__channels">
              <NCheckbox :checked="true" disabled>{{ channelLabel('insite') }}</NCheckbox>
              <NCheckbox
                :checked="hasChannel('push')"
                @update:checked="(v: boolean) => toggleChannel('push', v)"
              >
                {{ channelLabel('push') }}
              </NCheckbox>
              <NCheckbox
                :checked="hasChannel('wechat_subscribe')"
                @update:checked="(v: boolean) => toggleChannel('wechat_subscribe', v)"
              >
                {{ channelLabel('wechat_subscribe') }}
              </NCheckbox>
              <NCheckbox
                :checked="hasChannel('sms')"
                @update:checked="(v: boolean) => toggleChannel('sms', v)"
              >
                {{ channelLabel('sms') }}
              </NCheckbox>
            </div>
            <span class="notify-push__tip">{{ t('notify.channelTip') }}</span>
          </div>

          <div class="notify-push__grid">
            <div class="notify-push__field">
              <label class="notify-push__label">{{ t('notify.linkLabel') }}</label>
              <NInput v-model:value="draft.link" :placeholder="t('notify.linkPlaceholder')" />
            </div>
            <div class="notify-push__field">
              <label class="notify-push__label">{{ t('notify.targetPageLabel') }}</label>
              <NInput
                v-model:value="draft.targetPage"
                :placeholder="t('notify.targetPagePlaceholder')"
              />
            </div>
          </div>
          <span class="notify-push__tip">{{ t('notify.linkTip') }}</span>

          <div class="notify-push__field">
            <label class="notify-push__label">{{ t('notify.audienceLabel') }}</label>
            <NSelect
              :value="draft.audienceType"
              :options="audienceOptions"
              @update:value="(v: NotifyAudienceType) => setAudience(v)"
            />
          </div>

          <div v-if="draft.audienceType === 'custom'" class="notify-push__field">
            <label class="notify-push__label">
              {{ t('notify.targetUserIdsLabel') }}<span class="notify-push__required">*</span>
            </label>
            <NInput
              v-model:value="draft.targetUserIds"
              type="textarea"
              :autosize="{ minRows: 2, maxRows: 3 }"
              :placeholder="t('notify.targetUserIdsPlaceholder')"
            />
            <span class="notify-push__tip">{{ t('notify.targetUserIdsTip') }}</span>
          </div>

          <div class="notify-push__field">
            <label class="notify-push__label">{{ t('notify.sendModeLabel') }}</label>
            <NSelect
              :value="draft.sendMode"
              :options="sendModeOptions"
              @update:value="(v: NotifySendMode) => setSendMode(v)"
            />
          </div>

          <div v-if="draft.sendMode === 'scheduled'" class="notify-push__field">
            <label class="notify-push__label">
              {{ t('notify.sendAtLabel') }}<span class="notify-push__required">*</span>
            </label>
            <NDatePicker
              v-model:formatted-value="sendAtModel"
              type="datetime"
              value-format="yyyy-MM-dd HH:mm:ss"
              clearable
              :placeholder="t('notify.sendAtPlaceholder')"
            />
          </div>
        </NSpace>
      </FormDrawer>

      <!-- 只读详情 -->
      <NDrawer :show="detailShow" :width="520" @update:show="(v: boolean) => (detailShow = v)">
        <NDrawerContent :title="t('notify.detailTitle')" closable>
          <NDescriptions
            v-if="detail"
            label-placement="left"
            bordered
            :column="1"
            size="small"
          >
            <NDescriptionsItem :label="t('notify.typeLabel')">
              {{ typeLabel(detail.type) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.titleLabel')">
              {{ pickText(detail.title, locale as Locale) || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.contentLabel')">
              {{ pickText(detail.content, locale as Locale) || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.channelsLabel')">
              {{ detail.channels.map((c) => channelLabel(c)).join('、') }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.audienceLabel')">
              {{ audienceLabel(detail.audienceType)
              }}{{ detail.audienceType === 'custom' ? `（${detail.targetUserIds || '—'}）` : '' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.linkLabel')">
              {{ detail.link || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.targetPageLabel')">
              {{ detail.targetPage || '—' }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.sendTimeLabel')">
              {{ sendTimeText(detail) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.statusLabel')">
              {{ t(`notify.statusOptions.${detail.status}`) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.recipientsLabel')">
              {{ detail.recipientCount }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('notify.createdAt')">
              {{ detail.createdAt || '—' }}
            </NDescriptionsItem>
          </NDescriptions>
        </NDrawerContent>
      </NDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.notify-push {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.notify-push__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.notify-push__filter-input {
  width: 200px;
}

.notify-push__filter-select {
  width: 150px;
}

.notify-push__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.notify-push__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.notify-push__required {
  margin-left: 2px;
  color: var(--color-error);
}

.notify-push__tip {
  font-size: 12px;
  color: var(--text-tertiary);
}

.notify-push__channels {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
}

.notify-push__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
}
</style>
