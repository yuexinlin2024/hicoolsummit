<script setup lang="ts">
/**
 * 地图标记管理面板（US-098 AC1）：设施点位（热点）+ 区域高亮（zone），归属某张地图（parentKey）。
 * 列表（DataTable）+ 新增 / 编辑（FormDrawer：业务键 / 所属地图下拉 / 形态 / 双语标签 / 图标 / 颜色 /
 * 百分比坐标，区域另含尺寸）+ 删除（useConfirm）。单条 upsert 镜像后端 saveMarker；按 venue.save 闸控。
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
import { getVenueConfig, removeVenueItem, saveVenueMarker } from '@/api/venue'
import type { AdminVenueMap, AdminVenueMarker, LangText, VenueMarkerKind } from '@/types'
import { blankMarker, enabledTagType } from './venueDict'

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
const items = ref<AdminVenueMarker[]>([])
const maps = ref<AdminVenueMap[]>([])

const drawerShow = ref(false)
const editingId = ref('')
const draft = ref<AdminVenueMarker>(blankMarker())

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const mapOptions = computed<SelectOption[]>(() =>
  maps.value.map((m) => ({ label: `${pickText(m.title, loc())} · ${m.mapKey}`, value: m.mapKey })),
)
const kindOptions = computed<SelectOption[]>(() => [
  { label: t('venue.markers.kindHotspot'), value: 'hotspot' },
  { label: t('venue.markers.kindZone'), value: 'zone' },
])

/** parentKey → 地图标题（列表展示用）。 */
function mapTitle(parentKey: string): string {
  const found = maps.value.find((m) => m.mapKey === parentKey)
  return found ? pickText(found.title, loc()) : parentKey || '—'
}

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const config = await getVenueConfig()
    items.value = config.markers
    maps.value = config.maps
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankMarker()
  drawerShow.value = true
}
function openEdit(row: AdminVenueMarker): void {
  editingId.value = row.id
  draft.value = JSON.parse(JSON.stringify(row)) as AdminVenueMarker
  drawerShow.value = true
}

function setLabel(v: LangText): void {
  draft.value = { ...draft.value, label: v }
}
function setKind(v: VenueMarkerKind): void {
  draft.value = { ...draft.value, kind: v }
}
function setParent(v: string | null): void {
  draft.value = { ...draft.value, parentKey: v ?? '' }
}

async function onSubmit(): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  submitting.value = true
  try {
    await saveVenueMarker({ ...draft.value, id: editingId.value })
    naive.message?.success(t('venue.saved'))
    drawerShow.value = false
    emit('saved', '')
    await load()
  } catch {
    // 校验错误已由请求层提示，抽屉保持打开
  } finally {
    submitting.value = false
  }
}

async function onDelete(row: AdminVenueMarker): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  const ok = await confirm({ content: t('venue.markers.deleteConfirm') })
  if (!ok) return
  try {
    await removeVenueItem('marker', row.id)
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
      title: t('venue.markers.markerKey'),
      key: 'markerKey',
      minWidth: 140,
      render: (row) => (row as unknown as AdminVenueMarker).markerKey || '—',
    },
    {
      title: t('venue.markers.parentKey'),
      key: 'parentKey',
      width: 130,
      render: (row) => mapTitle((row as unknown as AdminVenueMarker).parentKey),
    },
    {
      title: t('venue.markers.kind'),
      key: 'kind',
      width: 90,
      render: (row) => {
        const m = row as unknown as AdminVenueMarker
        return h(NTag, { size: 'small', type: m.kind === 'zone' ? 'info' : 'default', bordered: false }, () =>
          m.kind === 'zone' ? t('venue.markers.kindZone') : t('venue.markers.kindHotspot'),
        )
      },
    },
    {
      title: t('venue.markers.label'),
      key: 'label',
      minWidth: 120,
      render: (row) => pickText((row as unknown as AdminVenueMarker).label, loc()) || '—',
    },
    {
      title: t('venue.markers.position'),
      key: 'position',
      width: 120,
      render: (row) => {
        const m = row as unknown as AdminVenueMarker
        return `${m.top} · ${m.left}`
      },
    },
    {
      title: t('venue.sortOrder'),
      key: 'sortOrder',
      width: 80,
      render: (row) => String((row as unknown as AdminVenueMarker).sortOrder),
    },
    {
      title: t('venue.enabled'),
      key: 'enabled',
      width: 90,
      render: (row) => {
        const on = (row as unknown as AdminVenueMarker).enabled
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
        const item = row as unknown as AdminVenueMarker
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
        <span class="venue-panel__hint">{{ t('venue.markers.hint') }}</span>
        <NButton type="primary" :disabled="!canEdit()" @click="openAdd">
          {{ t('venue.markers.add') }}
        </NButton>
      </NSpace>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="560"
        :submitting="submitting"
        :title="editingId === '' ? t('venue.markers.addTitle') : t('venue.markers.editTitle')"
        @submit="onSubmit"
      >
        <NSpace vertical :size="16">
          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.markers.markerKey') }}<span class="venue-field__req">*</span>
            </label>
            <NInput
              v-model:value="draft.markerKey"
              :placeholder="t('venue.markers.markerKeyPlaceholder')"
            />
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">
                {{ t('venue.markers.parentKey') }}<span class="venue-field__req">*</span>
              </label>
              <NSelect
                :value="draft.parentKey || null"
                :options="mapOptions"
                :placeholder="t('venue.markers.parentKeyPlaceholder')"
                clearable
                @update:value="(v: string | null) => setParent(v)"
              />
            </div>
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.kind') }}</label>
              <NSelect
                :value="draft.kind"
                :options="kindOptions"
                @update:value="(v: VenueMarkerKind) => setKind(v)"
              />
            </div>
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.markers.label') }}</label>
            <BilingualInput :model-value="draft.label" @update:model-value="setLabel" />
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.icon') }}</label>
              <NInput v-model:value="draft.icon" :placeholder="t('venue.markers.iconPlaceholder')" />
            </div>
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.color') }}</label>
              <NInput
                v-model:value="draft.color"
                :placeholder="t('venue.markers.colorPlaceholder')"
              />
            </div>
          </div>

          <div class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.top') }}</label>
              <NInputNumber
                v-model:value="draft.top"
                :min="0"
                :max="100"
                class="venue-field__number"
              />
            </div>
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.left') }}</label>
              <NInputNumber
                v-model:value="draft.left"
                :min="0"
                :max="100"
                class="venue-field__number"
              />
            </div>
          </div>

          <div v-if="draft.kind === 'zone'" class="venue-field__grid">
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.width') }}</label>
              <NInputNumber
                v-model:value="draft.width"
                :min="0"
                :max="100"
                class="venue-field__number"
              />
            </div>
            <div class="venue-field">
              <label class="venue-field__label">{{ t('venue.markers.height') }}</label>
              <NInputNumber
                v-model:value="draft.height"
                :min="0"
                :max="100"
                class="venue-field__number"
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
