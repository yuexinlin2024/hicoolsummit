<script setup lang="ts">
/**
 * 周边酒店管理面板（US-098 AC1/AC2）：单独维护酒店列表，支持启用灰态。
 * 列表（DataTable）+ 新增 / 编辑（FormDrawer：双语名称 / 元信息 / 地址 / 导航关键词 / 排序 / 启用）+
 * 删除（useConfirm）。单条新增 / 更新镜像后端 saveHotel；按 venue.save 闸控。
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
import { getVenueConfig, removeVenueItem, saveVenueHotel } from '@/api/venue'
import type { AdminVenueHotel, LangText } from '@/types'
import { blankHotel, enabledTagType } from './venueDict'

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
const items = ref<AdminVenueHotel[]>([])

const drawerShow = ref(false)
const editingId = ref('')
const draft = ref<AdminVenueHotel>(blankHotel())

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = (await getVenueConfig()).hotels
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankHotel()
  drawerShow.value = true
}
function openEdit(row: AdminVenueHotel): void {
  editingId.value = row.id
  draft.value = JSON.parse(JSON.stringify(row)) as AdminVenueHotel
  drawerShow.value = true
}

function setName(v: LangText): void {
  draft.value = { ...draft.value, name: v }
}
function setMeta(v: LangText): void {
  draft.value = { ...draft.value, meta: v }
}
function setAddress(v: LangText): void {
  draft.value = { ...draft.value, address: v }
}

async function onSubmit(): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  submitting.value = true
  try {
    await saveVenueHotel({ ...draft.value, id: editingId.value })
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

async function onDelete(row: AdminVenueHotel): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  const ok = await confirm({ content: t('venue.hotels.deleteConfirm') })
  if (!ok) return
  try {
    await removeVenueItem('hotel', row.id)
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
      title: t('venue.hotels.name'),
      key: 'name',
      minWidth: 150,
      render: (row) => pickText((row as unknown as AdminVenueHotel).name, loc()) || '—',
    },
    {
      title: t('venue.hotels.meta'),
      key: 'meta',
      minWidth: 200,
      ellipsis: { tooltip: true },
      render: (row) => pickText((row as unknown as AdminVenueHotel).meta, loc()) || '—',
    },
    {
      title: t('venue.hotels.address'),
      key: 'address',
      minWidth: 180,
      ellipsis: { tooltip: true },
      render: (row) => pickText((row as unknown as AdminVenueHotel).address, loc()) || '—',
    },
    {
      title: t('venue.hotels.navKeyword'),
      key: 'navKeyword',
      width: 140,
      render: (row) => (row as unknown as AdminVenueHotel).navKeyword || '—',
    },
    {
      title: t('venue.sortOrder'),
      key: 'sortOrder',
      width: 80,
      render: (row) => String((row as unknown as AdminVenueHotel).sortOrder),
    },
    {
      title: t('venue.enabled'),
      key: 'enabled',
      width: 90,
      render: (row) => {
        const on = (row as unknown as AdminVenueHotel).enabled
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
        const item = row as unknown as AdminVenueHotel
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
        <span class="venue-panel__hint">{{ t('venue.hotels.hint') }}</span>
        <NButton type="primary" :disabled="!canEdit()" @click="openAdd">
          {{ t('venue.hotels.add') }}
        </NButton>
      </NSpace>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="520"
        :submitting="submitting"
        :title="editingId === '' ? t('venue.hotels.addTitle') : t('venue.hotels.editTitle')"
        @submit="onSubmit"
      >
        <NSpace vertical :size="16">
          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.hotels.name') }}<span class="venue-field__req">*</span>
            </label>
            <BilingualInput :model-value="draft.name" @update:model-value="setName" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.hotels.meta') }}</label>
            <BilingualInput type="textarea" :model-value="draft.meta" @update:model-value="setMeta" />
            <span class="venue-field__tip">{{ t('venue.hotels.metaTip') }}</span>
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.hotels.address') }}</label>
            <BilingualInput
              type="textarea"
              :model-value="draft.address"
              @update:model-value="setAddress"
            />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.hotels.navKeyword') }}</label>
            <NInput
              v-model:value="draft.navKeyword"
              :placeholder="t('venue.hotels.navKeywordPlaceholder')"
            />
            <span class="venue-field__tip">{{ t('venue.hotels.navKeywordTip') }}</span>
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
