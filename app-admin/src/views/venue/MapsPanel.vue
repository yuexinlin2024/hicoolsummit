<script setup lang="ts">
/**
 * 场馆地图管理面板（US-098 AC1）：馆区底图 + 标题徽标 + 图例筛选 + 排序 + 启用。
 * 列表（DataTable）+ 新增 / 编辑（FormDrawer 富表单：双语标题 / 徽标 / 颜色 / 底图 / 嵌套图例列表）+
 * 删除（useConfirm）。每次保存为【单条】upsert（空 id 新增 / 非空 id 更新），镜像后端 saveMap。
 * 编辑 / 删除按 venue.save 权限闸控。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NColorPicker,
  NInput,
  NInputNumber,
  NSpace,
  NSwitch,
  NTag,
  type DataTableColumns,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import {
  BilingualInput,
  ContentSkeleton,
  DataTable,
  ErrorState,
  FormDrawer,
  ImageUpload,
} from '@/components'
import { naive } from '@/utils/naive'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { pickText } from '@/utils/lang'
import type { Locale } from '@/i18n'
import { getVenueConfig, removeVenueItem, saveVenueMap } from '@/api/venue'
import type { AdminVenueMap, LangText } from '@/types'
import { blankMap, enabledTagType } from './venueDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const confirm = useConfirm()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('venue.save')
const loc = (): Locale => locale.value as Locale

/** 仅可写数组属性允许写入颜色模式（避免 readonly 数组赋值类型摩擦）。 */
const colorModes: Array<'hex'> = ['hex']

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<AdminVenueMap[]>([])

const drawerShow = ref(false)
const editingId = ref('')
const draft = ref<AdminVenueMap>(blankMap())

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = (await getVenueConfig()).maps
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankMap()
  drawerShow.value = true
}
function openEdit(row: AdminVenueMap): void {
  editingId.value = row.id
  draft.value = JSON.parse(JSON.stringify(row)) as AdminVenueMap
  drawerShow.value = true
}

function setTitle(v: LangText): void {
  draft.value = { ...draft.value, title: v }
}
function setBadgeText(v: LangText): void {
  draft.value = { ...draft.value, badgeText: v }
}

function addLegend(): void {
  draft.value = {
    ...draft.value,
    legends: [...draft.value.legends, { filter: '', label: { zh: '', en: '' } }],
  }
}
function removeLegend(index: number): void {
  draft.value = {
    ...draft.value,
    legends: draft.value.legends.filter((_, i) => i !== index),
  }
}
function updateLegendFilter(index: number, value: string): void {
  draft.value = {
    ...draft.value,
    legends: draft.value.legends.map((l, i) => (i === index ? { ...l, filter: value } : l)),
  }
}
function updateLegendLabel(index: number, value: LangText): void {
  draft.value = {
    ...draft.value,
    legends: draft.value.legends.map((l, i) => (i === index ? { ...l, label: value } : l)),
  }
}

async function onSubmit(): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  submitting.value = true
  try {
    await saveVenueMap({ ...draft.value, id: editingId.value })
    naive.message?.success(t('venue.saved'))
    drawerShow.value = false
    emit('saved', '')
    await load()
  } catch {
    // 校验错误已由请求层经 ApiError 提示，抽屉保持打开供修正
  } finally {
    submitting.value = false
  }
}

async function onDelete(row: AdminVenueMap): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('venue.noPerm'))
    return
  }
  const ok = await confirm({ content: t('venue.maps.deleteConfirm') })
  if (!ok) return
  try {
    await removeVenueItem('map', row.id)
    naive.message?.success(t('venue.deleted'))
    emit('saved', '')
    await load()
  } catch {
    // 错误已由请求层提示
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const editable = canEdit()
  return [
    {
      title: t('venue.maps.title'),
      key: 'title',
      minWidth: 140,
      render: (row) => pickText((row as unknown as AdminVenueMap).title, loc()) || '—',
    },
    {
      title: t('venue.maps.mapKey'),
      key: 'mapKey',
      width: 130,
      render: (row) => (row as unknown as AdminVenueMap).mapKey || '—',
    },
    {
      title: t('venue.maps.badge'),
      key: 'badge',
      width: 150,
      render: (row) => {
        const m = row as unknown as AdminVenueMap
        const text = pickText(m.badgeText, loc())
        return h('div', { style: { display: 'flex', alignItems: 'center', gap: 'var(--space-2)' } }, [
          h('span', {
            style: {
              display: 'inline-block',
              width: '16px',
              height: '16px',
              flex: '0 0 auto',
              borderRadius: 'var(--radius-sm)',
              border: '1px solid var(--divider)',
              background: m.badgeColor || 'transparent',
            },
          }),
          h('span', null, text || '—'),
        ])
      },
    },
    {
      title: t('venue.maps.legendCount'),
      key: 'legends',
      width: 90,
      render: (row) => String((row as unknown as AdminVenueMap).legends.length),
    },
    {
      title: t('venue.sortOrder'),
      key: 'sortOrder',
      width: 80,
      render: (row) => String((row as unknown as AdminVenueMap).sortOrder),
    },
    {
      title: t('venue.enabled'),
      key: 'enabled',
      width: 90,
      render: (row) => {
        const on = (row as unknown as AdminVenueMap).enabled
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
        const item = row as unknown as AdminVenueMap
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
        <span class="venue-panel__hint">{{ t('venue.maps.hint') }}</span>
        <NButton type="primary" :disabled="!canEdit()" @click="openAdd">
          {{ t('venue.maps.add') }}
        </NButton>
      </NSpace>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="560"
        :submitting="submitting"
        :title="editingId === '' ? t('venue.maps.addTitle') : t('venue.maps.editTitle')"
        @submit="onSubmit"
      >
        <NSpace vertical :size="16">
          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.maps.mapKey') }}<span class="venue-field__req">*</span>
            </label>
            <NInput v-model:value="draft.mapKey" :placeholder="t('venue.maps.mapKeyPlaceholder')" />
            <span class="venue-field__tip">{{ t('venue.maps.mapKeyTip') }}</span>
          </div>

          <div class="venue-field">
            <label class="venue-field__label">
              {{ t('venue.maps.title') }}<span class="venue-field__req">*</span>
            </label>
            <BilingualInput :model-value="draft.title" @update:model-value="setTitle" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.maps.badgeText') }}</label>
            <BilingualInput :model-value="draft.badgeText" @update:model-value="setBadgeText" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.maps.badgeColor') }}</label>
            <NColorPicker v-model:value="draft.badgeColor" :modes="colorModes" :show-alpha="false" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.maps.image') }}</label>
            <ImageUpload v-model="draft.image" :disabled="!canEdit()" />
          </div>

          <div class="venue-field">
            <label class="venue-field__label">{{ t('venue.maps.legends') }}</label>
            <div v-if="draft.legends.length === 0" class="venue-field__tip">
              {{ t('venue.maps.legendsEmpty') }}
            </div>
            <div
              v-for="(legend, index) in draft.legends"
              :key="index"
              class="venue-legend"
            >
              <NInput
                :value="legend.filter"
                :placeholder="t('venue.maps.legendFilter')"
                class="venue-legend__filter"
                @update:value="(v: string) => updateLegendFilter(index, v)"
              />
              <BilingualInput
                :model-value="legend.label"
                class="venue-legend__label"
                @update:model-value="(v: LangText) => updateLegendLabel(index, v)"
              />
              <NButton
                size="small"
                quaternary
                type="error"
                class="venue-legend__remove"
                @click="removeLegend(index)"
              >
                {{ t('common.delete') }}
              </NButton>
            </div>
            <NButton size="small" dashed @click="addLegend">{{ t('venue.maps.addLegend') }}</NButton>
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
  width: 140px;
}

.venue-legend {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
  padding: var(--space-2);
  border: 1px solid var(--divider);
  border-radius: var(--radius-base);
}

.venue-legend__filter {
  width: 140px;
}

.venue-legend__label {
  flex: 1;
}

.venue-legend__remove {
  flex: 0 0 auto;
}
</style>
