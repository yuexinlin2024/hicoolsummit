<script setup lang="ts">
/**
 * 展馆服务管理面板（US-098 AC1）：医疗急救 / 失物招领 / 联系会务等服务项。
 * 列表（DataTable）+ 新增 / 编辑（FormDrawer：业务键 / 双语名称 / 双语说明 / 图标 / 排序 / 启用）+
 * 删除（useConfirm）。单条 upsert 镜像后端 saveService；按 venue.save 闸控。
 */
import { computed, h, ref } from 'vue'
import { NButton, NInput, NInputNumber, NSpace, NSwitch, NTag, type DataTableColumns } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, DataTable, ErrorState, FormDrawer } from '@/components'
import { naive } from '@/utils/naive'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { pickText } from '@/utils/lang'
import type { Locale } from '@/i18n'
import { getVenueConfig, removeVenueItem, saveVenueService } from '@/api/venue'
import type { AdminVenueService, LangText } from '@/types'
import { blankService, enabledTagType } from './venueDict'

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
const items = ref<AdminVenueService[]>([])

const drawerShow = ref(false)
const editingId = ref('')
const draft = ref<AdminVenueService>(blankService())

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = (await getVenueConfig()).services
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankService()
  drawerShow.value = true
}
function openEdit(row: AdminVenueService): void {
  editingId.value = row.id
  draft.value = JSON.parse(JSON.stringify(row)) as AdminVenueService
  drawerShow.value = true
}

function setName(v: LangText): void {
  draft.value = { ...draft.value, name: v }
}
function setDesc(v: LangText): void {
  draft.value = { ...draft.value, desc: v }
}

async function onSubmit(): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  submitting.value = true
  try {
    await saveVenueService({ ...draft.value, id: editingId.value })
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

async function onDelete(row: AdminVenueService): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  const ok = await confirm({ content: t('venue.services.deleteConfirm') })
  if (!ok) return
  try {
    await removeVenueItem('service', row.id)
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
      title: t('venue.services.name'),
      key: 'name',
      minWidth: 140,
      render: (row) => {
        const s = row as unknown as AdminVenueService
        return h('div', { style: { display: 'flex', alignItems: 'center', gap: 'var(--space-2)' } }, [
          s.icon ? h('span', { style: { fontSize: '16px' } }, s.icon) : null,
          h('span', null, pickText(s.name, loc()) || '—'),
        ])
      },
    },
    {
      title: t('venue.services.serviceKey'),
      key: 'serviceKey',
      width: 120,
      render: (row) => (row as unknown as AdminVenueService).serviceKey || '—',
    },
    {
      title: t('venue.services.desc'),
      key: 'desc',
      minWidth: 180,
      ellipsis: { tooltip: true },
      render: (row) => pickText((row as unknown as AdminVenueService).desc, loc()) || '—',
    },
    {
      title: t('venue.sortOrder'),
      key: 'sortOrder',
      width: 80,
      render: (row) => String((row as unknown as AdminVenueService).sortOrder),
    },
    {
      title: t('venue.enabled'),
      key: 'enabled',
      width: 90,
      render: (row) => {
        const on = (row as unknown as AdminVenueService).enabled
        return h(NTag, { size: 'small', type: enabledTagType(on), bordered: false }, () =>
          on ? t('venue.statusEnabled') : t('venue.statusDisabled'),
        )
      },
    },
    {
      title: t('venue.actions'),
      key: 'actions',
      width: 130,
      render: (row) => {
        const item = row as unknown as AdminVenueService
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
        <span class="venue-panel__hint">{{ t('venue.services.hint') }}</span>
        <NButton type="primary" :disabled="!canEdit()" @click="openAdd">
          {{ t('venue.services.add') }}
        </NButton>
      </NSpace>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="520"
        :submitting="submitting"
        :title="editingId === '' ? t('venue.services.addTitle') : t('venue.services.editTitle')"
        @submit="onSubmit"
      >
        <NSpace vertical :size="16">
          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.services.serviceKey') }}<span class="venue-field__req">*</span>
            </label>
            <NInput
              v-model:value="draft.serviceKey"
              :placeholder="t('venue.services.serviceKeyPlaceholder')"
            />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.services.name') }}<span class="venue-field__req">*</span>
            </label>
            <BilingualInput :model-value="draft.name" @update:model-value="setName" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.services.desc') }}</label>
            <BilingualInput type="textarea" :model-value="draft.desc" @update:model-value="setDesc" />
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.services.icon') }}</label>
              <NInput v-model:value="draft.icon" :placeholder="t('venue.services.iconPlaceholder')" />
            </div>
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.services.iconColor') }}</label>
              <NInput
                v-model:value="draft.iconColor"
                :placeholder="t('venue.services.iconColorPlaceholder')"
              />
            </div>
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.sortOrder') }}</label>
              <NInputNumber v-model:value="draft.sortOrder" :min="0" class="venue-field__number" />
            </div>
            <div class="venue-field venue-field--inline">
              <label class="venue-field__label">{{ t('venue.enabled') }}</label>
              <NSwitch v-model:value="draft.enabled" />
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

.venue-field__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
}

.venue-field__number {
  width: 100%;
}
</style>
