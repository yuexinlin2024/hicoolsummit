<script setup lang="ts">
/**
 * 餐饮管理面板（US-098 AC1/AC2）：馆内 / 馆外餐饮点，单独维护、营业状态（关闭灰态）。
 * 列表（DataTable）+ 新增 / 编辑（FormDrawer：分组 / 双语名称 / 双语元信息 / 图标 / 营业状态 / 排序）+
 * 删除（useConfirm）。单条新增 / 更新镜像后端 saveDining；按 venue.save 闸控。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NInput,
  NInputNumber,
  NSelect,
  NSpace,
  NSwitch,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, DataTable, ErrorState, FormDrawer } from '@/components'
import { naive } from '@/utils/naive'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { pickText } from '@/utils/lang'
import type { Locale } from '@/i18n'
import { getVenueConfig, removeVenueItem, saveVenueDining } from '@/api/venue'
import type { AdminVenueDining, LangText, VenueDiningGroup } from '@/types'
import { blankDining } from './venueDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const confirm = useConfirm()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('venue.save')
const loc = (): Locale => locale.value as Locale

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<AdminVenueDining[]>([])

const drawerShow = ref(false)
const editingId = ref('')
const draft = ref<AdminVenueDining>(blankDining())

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const groupOptions = computed<SelectOption[]>(() => [
  { label: t('venue.dining.groupInside'), value: 'inside' },
  { label: t('venue.dining.groupOutside'), value: 'outside' },
])

function groupLabel(group: VenueDiningGroup): string {
  return group === 'outside' ? t('venue.dining.groupOutside') : t('venue.dining.groupInside')
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = (await getVenueConfig()).dining
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankDining()
  drawerShow.value = true
}
function openEdit(row: AdminVenueDining): void {
  editingId.value = row.id
  draft.value = JSON.parse(JSON.stringify(row)) as AdminVenueDining
  drawerShow.value = true
}

function setName(v: LangText): void {
  draft.value = { ...draft.value, name: v }
}
function setMeta(v: LangText): void {
  draft.value = { ...draft.value, meta: v }
}
function setGroup(v: VenueDiningGroup): void {
  draft.value = { ...draft.value, group: v }
}

async function onSubmit(): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  submitting.value = true
  try {
    await saveVenueDining({ ...draft.value, id: editingId.value })
    naive.message?.success(t('venue.saved'))
    drawerShow.value = false
    emit('saved', '')
    await load()
  } catch {
    // 校验错误已由请求层提示
  } finally {
    submitting.value = false
  }
}

async function onDelete(row: AdminVenueDining): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  const ok = await confirm({ content: t('venue.dining.deleteConfirm') })
  if (!ok) return
  try {
    await removeVenueItem('dining', row.id)
    naive.message?.success(t('venue.deleted'))
    emit('saved', '')
    await load()
  } catch {
    // 错误已由请求层提示
  }
}

void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const editable = canEdit()
  return [
    {
      title: t('venue.dining.name'),
      key: 'name',
      minWidth: 160,
      render: (row) => {
        const d = row as unknown as AdminVenueDining
        return h('div', { style: { display: 'flex', alignItems: 'center', gap: 'var(--space-2)' } }, [
          d.icon ? h('span', { style: { fontSize: '16px' } }, d.icon) : null,
          h('span', null, pickText(d.name, loc()) || '—'),
        ])
      },
    },
    {
      title: t('venue.dining.group'),
      key: 'group',
      width: 90,
      render: (row) => groupLabel((row as unknown as AdminVenueDining).group),
    },
    {
      title: t('venue.dining.meta'),
      key: 'meta',
      minWidth: 200,
      ellipsis: { tooltip: true },
      render: (row) => pickText((row as unknown as AdminVenueDining).meta, loc()) || '—',
    },
    {
      title: t('venue.dining.open'),
      key: 'open',
      width: 90,
      render: (row) => {
        const open = (row as unknown as AdminVenueDining).open
        return h(NTag, { size: 'small', type: open ? 'success' : 'default', bordered: false }, () =>
          open ? t('venue.dining.openYes') : t('venue.dining.openNo'),
        )
      },
    },
    {
      title: t('venue.sortOrder'),
      key: 'sortOrder',
      width: 80,
      render: (row) => String((row as unknown as AdminVenueDining).sortOrder),
    },
    {
      title: t('venue.actions'),
      key: 'actions',
      width: 130,
      render: (row) => {
        const item = row as unknown as AdminVenueDining
        return h(NSpace, { size: 8 }, () => [
          h(
            NButton,
            { size: 'small', disabled: !editable, onClick: () => openEdit(item) },
            () => t('common.edit'),
          ),
          h(
            NButton,
            { size: 'small', type: 'error', quaternary: true, disabled: !editable, onClick: () => onDelete(item) },
            () => t('common.delete'),
          ),
        ])
      },
    },
  ]
})
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="venue-panel">
      <NSpace justify="space-between" align="center" class="venue-panel__bar">
        <span class="venue-panel__hint">{{ t('venue.dining.hint') }}</span>
        <NButton type="primary" :disabled="!canEdit()" @click="openAdd">
          {{ t('venue.dining.add') }}
        </NButton>
      </NSpace>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="520"
        :submitting="submitting"
        :title="editingId === '' ? t('venue.dining.addTitle') : t('venue.dining.editTitle')"
        @submit="onSubmit"
      >
        <NSpace vertical :size="16">
          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.dining.group') }}</label>
            <NSelect
              :value="draft.group"
              :options="groupOptions"
              @update:value="(v: VenueDiningGroup) => setGroup(v)"
            />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.dining.name') }}<span class="venue-field__req">*</span>
            </label>
            <BilingualInput :model-value="draft.name" @update:model-value="setName" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.dining.meta') }}</label>
            <BilingualInput type="textarea" :model-value="draft.meta" @update:model-value="setMeta" />
            <span class="venue-field__tip">{{ t('venue.dining.metaTip') }}</span>
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.dining.icon') }}</label>
              <NInput v-model:value="draft.icon" :placeholder="t('venue.dining.iconPlaceholder')" />
            </div>
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.dining.iconColor') }}</label>
              <NInput
                v-model:value="draft.iconColor"
                :placeholder="t('venue.dining.iconColorPlaceholder')"
              />
            </div>
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.sortOrder') }}</label>
              <NInputNumber v-model:value="draft.sortOrder" :min="0" class="venue-field__number" />
            </div>
            <div class="venue-field venue-field--inline">
              <label class="venue-field__label">{{ t('venue.dining.open') }}</label>
              <NSwitch v-model:value="draft.open" />
            </div>
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.venue-panel {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.venue-panel__bar {
  width: 100%;
}

.venue-panel__hint {
  color: var(--text-secondary);
  font-size: 13px;
}

.venue-field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.venue-field--inline {
  flex-direction: row;
  align-items: center;
  gap: var(--space-3);
}

.venue-field__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.venue-field__req {
  margin-left: 2px;
  color: var(--color-error);
}

.venue-field__tip {
  font-size: 12px;
  color: var(--text-tertiary);
}

.venue-field__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
}

.venue-field__number {
  width: 100%;
}
</style>
