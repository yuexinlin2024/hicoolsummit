<script setup lang="ts">
/**
 * 票种配置面板（US-087 AC1）：新增 / 编辑 / 排序（上移下移）/ 启用开关 / 双语名称与说明 /
 * 编码 / 供应商内部标识（必填）/ 权益（双语逐条）/ 票面主色·渐变起止·文字色·角标色 / 默认角色映射。
 * 列表用 DataTable（无分页、本地数据），新增 / 编辑用 FormDrawer，删除用命令式确认；
 * 保存整表覆盖并刷新 version（sortOrder 按列表顺序在保存时归一）。编辑按 ticket.save 闸控。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NColorPicker,
  NInput,
  NSelect,
  NSpace,
  NSwitch,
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
  FormDrawer,
} from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText, pickText } from '@/utils/lang'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { getTicketTypes, saveTicketTypes } from '@/api/ticket'
import type { Locale } from '@/i18n'
import type { AdminTicketType, LangText, TicketRoleCode } from '@/types'
import { ROLE_CODES, blankTicketType, cloneTicketType } from './ticketDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const confirm = useConfirm()
const canEdit = (): boolean => authStore.canAction('ticket.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<AdminTicketType[]>([])

const drawerShow = ref(false)
const editingIndex = ref(-1)
const draft = ref<AdminTicketType>(blankTicketType())

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const roleOptions = computed<SelectOption[]>(() =>
  ROLE_CODES.map((code) => ({ label: t(`ticket.roleOptions.${code}`), value: code })),
)

const colorModes: Array<'hex'> = ['hex']

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getTicketTypes()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function move(index: number, delta: number): void {
  const target = index + delta
  if (target < 0 || target >= items.value.length) return
  const next = [...items.value]
  const [moved] = next.splice(index, 1)
  next.splice(target, 0, moved)
  items.value = next
}

function toggleEnabled(index: number, value: boolean): void {
  items.value = items.value.map((item, i) => (i === index ? { ...item, enabled: value } : item))
}

function openAdd(): void {
  editingIndex.value = -1
  draft.value = { ...blankTicketType(), id: `tt-${Date.now()}` }
  drawerShow.value = true
}

function openEdit(index: number): void {
  editingIndex.value = index
  draft.value = cloneTicketType(items.value[index])
  drawerShow.value = true
}

async function removeItem(index: number): Promise<void> {
  const ok = await confirm({ content: t('ticket.types.deleteConfirm') })
  if (!ok) return
  items.value = items.value.filter((_, i) => i !== index)
}

// —— 权益（双语逐条）不可变编辑 ——
function addBenefit(): void {
  draft.value = { ...draft.value, benefits: [...draft.value.benefits, emptyLangText()] }
}

function updateBenefit(index: number, value: LangText): void {
  draft.value = {
    ...draft.value,
    benefits: draft.value.benefits.map((b, i) => (i === index ? value : b)),
  }
}

function removeBenefit(index: number): void {
  draft.value = { ...draft.value, benefits: draft.value.benefits.filter((_, i) => i !== index) }
}

// —— 渐变起止色不可变更新 ——
function updateGradient(index: 0 | 1, value: string): void {
  const gradient: [string, string] = [...draft.value.theme.gradient] as [string, string]
  gradient[index] = value
  draft.value = { ...draft.value, theme: { ...draft.value.theme, gradient } }
}

function setRole(value: TicketRoleCode): void {
  draft.value = { ...draft.value, defaultRoleCode: value }
}

function onDrawerSubmit(): void {
  const nameEmpty = !draft.value.name.zh.trim() && !draft.value.name.en.trim()
  if (nameEmpty) {
    naive.message?.error(t('ticket.types.nameRequired'))
    return
  }
  if (!draft.value.code.trim()) {
    naive.message?.error(t('ticket.types.codeRequired'))
    return
  }
  if (!draft.value.supplierTicketCode.trim()) {
    naive.message?.error(t('ticket.types.supplierRequired'))
    return
  }
  if (editingIndex.value === -1) {
    items.value = [...items.value, { ...draft.value }]
  } else {
    const idx = editingIndex.value
    items.value = items.value.map((item, i) => (i === idx ? { ...draft.value } : item))
  }
  drawerShow.value = false
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalized = items.value.map((item, i) => ({ ...item, sortOrder: i + 1 }))
    const result = await saveTicketTypes(normalized)
    items.value = normalized
    naive.message?.success(t('ticket.saved'))
    emit('saved', result.version)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const lang = locale.value as Locale
  const editable = canEdit()
  return [
    {
      title: t('ticket.types.order'),
      key: 'order',
      width: 96,
      render: (_row, index) =>
        h(NSpace, { size: 4 }, () => [
          h(
            NButton,
            { size: 'tiny', disabled: !editable || index === 0, onClick: () => move(index, -1) },
            () => '↑',
          ),
          h(
            NButton,
            {
              size: 'tiny',
              disabled: !editable || index === items.value.length - 1,
              onClick: () => move(index, 1),
            },
            () => '↓',
          ),
        ]),
    },
    {
      title: t('ticket.types.name'),
      key: 'name',
      render: (row) => pickText((row as unknown as AdminTicketType).name, lang),
    },
    {
      title: t('ticket.types.code'),
      key: 'code',
      width: 110,
      render: (row) => (row as unknown as AdminTicketType).code || '—',
    },
    {
      title: t('ticket.types.supplierCode'),
      key: 'supplierTicketCode',
      width: 150,
      render: (row) => {
        const code = (row as unknown as AdminTicketType).supplierTicketCode
        return code
          ? code
          : h(NTag, { size: 'small', type: 'warning', bordered: false }, () => t('ticket.types.supplierMissing'))
      },
    },
    {
      title: t('ticket.types.role'),
      key: 'role',
      width: 110,
      render: (row) =>
        h(
          NTag,
          { size: 'small', bordered: false },
          () => t(`ticket.roleOptions.${(row as unknown as AdminTicketType).defaultRoleCode}`),
        ),
    },
    {
      title: t('ticket.types.theme'),
      key: 'theme',
      width: 96,
      render: (row) => {
        const theme = (row as unknown as AdminTicketType).theme
        return h('div', { class: 'ticket-types__swatches' }, [
          h('span', {
            class: 'ticket-types__swatch',
            style: { background: `linear-gradient(135deg, ${theme.gradient[0]}, ${theme.gradient[1]})` },
            title: t('ticket.types.themeGradient'),
          }),
          h('span', {
            class: 'ticket-types__swatch',
            style: { background: theme.badgeColor },
            title: t('ticket.types.themeBadge'),
          }),
        ])
      },
    },
    {
      title: t('ticket.types.enabled'),
      key: 'enabled',
      width: 84,
      render: (row, index) => {
        const item = row as unknown as AdminTicketType
        return editable
          ? h(NSwitch, {
              value: item.enabled,
              size: 'small',
              'onUpdate:value': (v: boolean) => toggleEnabled(index, v),
            })
          : h(
              NTag,
              { size: 'small', type: item.enabled ? 'success' : 'default', bordered: false },
              () => (item.enabled ? t('ticket.types.on') : t('ticket.types.off')),
            )
      },
    },
    {
      title: t('ticket.types.actions'),
      key: 'actions',
      width: 140,
      render: (_row, index) =>
        h(NSpace, { size: 4 }, () => [
          h(NButton, { size: 'small', disabled: !editable, onClick: () => openEdit(index) }, () =>
            t('common.edit'),
          ),
          h(
            NButton,
            {
              size: 'small',
              type: 'error',
              quaternary: true,
              disabled: !editable,
              onClick: () => removeItem(index),
            },
            () => t('common.delete'),
          ),
        ]),
    },
  ]
})
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="ticket-types">
      <NSpace justify="space-between" align="center" class="ticket-types__bar">
        <span class="ticket-types__hint">{{ t('ticket.types.hint') }}</span>
        <NSpace>
          <NButton :disabled="!canEdit()" @click="openAdd">{{ t('common.add') }}</NButton>
          <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
            {{ t('common.save') }}
          </NButton>
        </NSpace>
      </NSpace>

      <DataTable
        :columns="columns"
        :data="tableData"
        :remote="false"
        :show-pagination="false"
        row-key-field="id"
      />

      <FormDrawer
        v-model:show="drawerShow"
        :width="560"
        :title="editingIndex === -1 ? t('ticket.types.addTitle') : t('ticket.types.editTitle')"
        @submit="onDrawerSubmit"
      >
        <NSpace vertical :size="16">
          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.name') }}</label>
            <BilingualInput v-model="draft.name" />
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.code') }}</label>
            <NInput v-model:value="draft.code" :placeholder="t('ticket.types.codePlaceholder')" />
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.supplierCode') }}</label>
            <NInput
              v-model:value="draft.supplierTicketCode"
              :placeholder="t('ticket.types.supplierPlaceholder')"
            />
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.role') }}</label>
            <NSelect
              :value="draft.defaultRoleCode"
              :options="roleOptions"
              @update:value="(v: TicketRoleCode) => setRole(v)"
            />
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.description') }}</label>
            <BilingualInput v-model="draft.description" />
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.benefits') }}</label>
            <NSpace vertical :size="8">
              <div v-for="(b, i) in draft.benefits" :key="i" class="ticket-types__benefit">
                <BilingualInput
                  :model-value="b"
                  @update:model-value="(v: LangText) => updateBenefit(i, v)"
                />
                <NButton size="small" quaternary type="error" @click="removeBenefit(i)">
                  {{ t('common.delete') }}
                </NButton>
              </div>
              <NButton size="small" dashed @click="addBenefit">
                {{ t('ticket.types.addBenefit') }}
              </NButton>
            </NSpace>
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.theme') }}</label>
            <div class="ticket-types__colors">
              <div class="ticket-types__color">
                <span class="ticket-types__color-label">{{ t('ticket.types.themePrimary') }}</span>
                <NColorPicker v-model:value="draft.theme.primary" :modes="colorModes" :show-alpha="false" />
              </div>
              <div class="ticket-types__color">
                <span class="ticket-types__color-label">{{ t('ticket.types.themeGradientFrom') }}</span>
                <NColorPicker
                  :value="draft.theme.gradient[0]"
                  :modes="colorModes"
                  :show-alpha="false"
                  @update:value="(v: string) => updateGradient(0, v)"
                />
              </div>
              <div class="ticket-types__color">
                <span class="ticket-types__color-label">{{ t('ticket.types.themeGradientTo') }}</span>
                <NColorPicker
                  :value="draft.theme.gradient[1]"
                  :modes="colorModes"
                  :show-alpha="false"
                  @update:value="(v: string) => updateGradient(1, v)"
                />
              </div>
              <div class="ticket-types__color">
                <span class="ticket-types__color-label">{{ t('ticket.types.themeText') }}</span>
                <NColorPicker v-model:value="draft.theme.textColor" :modes="colorModes" :show-alpha="false" />
              </div>
              <div class="ticket-types__color">
                <span class="ticket-types__color-label">{{ t('ticket.types.themeBadge') }}</span>
                <NColorPicker v-model:value="draft.theme.badgeColor" :modes="colorModes" :show-alpha="false" />
              </div>
            </div>
          </div>

          <div class="ticket-types__field">
            <label class="ticket-types__label">{{ t('ticket.types.enabled') }}</label>
            <NSwitch v-model:value="draft.enabled" />
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.ticket-types {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.ticket-types__bar {
  width: 100%;
}

.ticket-types__hint {
  color: var(--text-secondary);
  font-size: 13px;
}

.ticket-types__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.ticket-types__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.ticket-types__benefit {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
}

.ticket-types__benefit :deep(.bilingual-input),
.ticket-types__benefit > :first-child {
  flex: 1;
}

.ticket-types__colors {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
}

.ticket-types__color {
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
}

.ticket-types__color-label {
  font-size: 12px;
  color: var(--text-tertiary);
}

.ticket-types__swatches {
  display: flex;
  gap: var(--space-1);
}

.ticket-types__swatch {
  width: 20px;
  height: 20px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--divider);
}
</style>
