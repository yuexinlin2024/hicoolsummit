<script setup lang="ts">
/**
 * 通用模块列表编辑器（US-085 共用）：schema 驱动的「增删 / 上移下移 / 显隐 / 双语 / 图片 / 文本 / 开关 / 下拉」。
 * 列表用 DataTable（本地数据、无分页），新增 / 编辑用 FormDrawer，删除用命令式确认。
 * 仅负责【编辑列表数组】（v-model:modelValue），保存由所属面板统一持久化；排序在保存时由面板归一。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NImage,
  NInput,
  NSelect,
  NSpace,
  NSwitch,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, DataTable, FormDrawer, ImageUpload } from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText, pickText } from '@/utils/lang'
import { useConfirm } from '@/composables/useConfirm'
import type { Locale } from '@/i18n'
import type { LangText } from '@/types'
import type { ListFieldDef, ListItem } from './listEditor'

const props = withDefaults(
  defineProps<{
    modelValue: ListItem[]
    fields: ListFieldDef[]
    canEdit?: boolean
    idPrefix?: string
    addTitle?: string
    editTitle?: string
    deleteConfirm?: string
  }>(),
  {
    canEdit: false,
    idPrefix: 'item',
    addTitle: '',
    editTitle: '',
    deleteConfirm: '',
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: ListItem[]): void
}>()

const { t, locale } = useI18n()
const confirm = useConfirm()

const drawerShow = ref(false)
const editingIndex = ref(-1)
const draft = ref<ListItem>(blankItem())

function blankItem(): ListItem {
  const item: ListItem = { id: `${props.idPrefix}-${Date.now()}`, sortOrder: 0, visible: true }
  props.fields.forEach((field) => {
    switch (field.type) {
      case 'lang':
        item[field.key] = emptyLangText()
        break
      case 'switch':
        item[field.key] = false
        break
      case 'select':
        item[field.key] = field.options?.[0]?.value ?? ''
        break
      default:
        item[field.key] = ''
    }
  })
  return item
}

function cloneItem(item: ListItem): ListItem {
  return JSON.parse(JSON.stringify(item)) as ListItem
}

const tableData = computed(() => props.modelValue as unknown as Record<string, unknown>[])

function move(index: number, delta: number): void {
  const target = index + delta
  if (target < 0 || target >= props.modelValue.length) return
  const next = [...props.modelValue]
  const [moved] = next.splice(index, 1)
  next.splice(target, 0, moved)
  emit('update:modelValue', next)
}

function toggleVisible(index: number, value: boolean): void {
  emit(
    'update:modelValue',
    props.modelValue.map((item, i) => (i === index ? { ...item, visible: value } : item)),
  )
}

function openAdd(): void {
  editingIndex.value = -1
  draft.value = blankItem()
  drawerShow.value = true
}

function openEdit(index: number): void {
  editingIndex.value = index
  draft.value = cloneItem(props.modelValue[index])
  drawerShow.value = true
}

async function removeItem(index: number): Promise<void> {
  const ok = await confirm({ content: props.deleteConfirm || t('cms.list.deleteConfirm') })
  if (!ok) return
  emit(
    'update:modelValue',
    props.modelValue.filter((_, i) => i !== index),
  )
}

function isEmptyLang(value: unknown): boolean {
  const lang = value as LangText | undefined
  return !lang || (!lang.zh?.trim() && !lang.en?.trim())
}

function validate(): boolean {
  for (const field of props.fields) {
    if (!field.required) continue
    const value = draft.value[field.key]
    const empty = field.type === 'lang' ? isEmptyLang(value) : !String(value ?? '').trim()
    if (empty) {
      naive.message?.error(t('cms.list.requiredField', { field: field.label }))
      return false
    }
  }
  return true
}

function onDrawerSubmit(): void {
  if (!validate()) return
  if (editingIndex.value === -1) {
    emit('update:modelValue', [...props.modelValue, cloneItem(draft.value)])
  } else {
    const idx = editingIndex.value
    emit(
      'update:modelValue',
      props.modelValue.map((item, i) => (i === idx ? cloneItem(draft.value) : item)),
    )
  }
  drawerShow.value = false
}

/** 表单内字段读写（draft 不可变更新）。 */
function langOf(key: string): LangText {
  return (draft.value[key] as LangText | undefined) ?? emptyLangText()
}
function strOf(key: string): string {
  return (draft.value[key] as string | undefined) ?? ''
}
function boolOf(key: string): boolean {
  return Boolean(draft.value[key])
}
function setField(key: string, value: unknown): void {
  draft.value = { ...draft.value, [key]: value }
}

/** 列内字段展示。 */
function fieldText(item: ListItem, field: ListFieldDef): string {
  const lang = locale.value as Locale
  const value = item[field.key]
  if (field.type === 'lang') return pickText(value as LangText, lang) || '—'
  if (field.type === 'select') {
    const opt = field.options?.find((o) => o.value === value)
    return opt?.label ?? String(value ?? '—')
  }
  return String(value ?? '').trim() || '—'
}

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const editable = props.canEdit
  const cols: DataTableColumns<Record<string, unknown>> = [
    {
      title: t('cms.list.order'),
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
              disabled: !editable || index === props.modelValue.length - 1,
              onClick: () => move(index, 1),
            },
            () => '↓',
          ),
        ]),
    },
  ]

  props.fields
    .filter((field) => field.inColumn)
    .forEach((field) => {
      cols.push({
        title: field.label,
        key: field.key,
        ellipsis: { tooltip: true },
        render: (row) => {
          const item = row as unknown as ListItem
          if (field.type === 'image') {
            const url = strOf0(item, field.key)
            return url
              ? h(NImage, { src: url, width: 40, height: 28, objectFit: 'cover' })
              : '—'
          }
          if (field.type === 'switch') {
            return h(
              NTag,
              { size: 'small', type: item[field.key] ? 'success' : 'default', bordered: false },
              () => (item[field.key] ? t('cms.list.on') : t('cms.list.off')),
            )
          }
          return fieldText(item, field)
        },
      })
    })

  cols.push(
    {
      title: t('cms.list.visible'),
      key: 'visible',
      width: 84,
      render: (row, index) => {
        const item = row as unknown as ListItem
        return editable
          ? h(NSwitch, {
              value: item.visible,
              size: 'small',
              'onUpdate:value': (v: boolean) => toggleVisible(index, v),
            })
          : h(
              NTag,
              { size: 'small', type: item.visible ? 'success' : 'default', bordered: false },
              () => (item.visible ? t('cms.list.on') : t('cms.list.off')),
            )
      },
    },
    {
      title: t('cms.list.actions'),
      key: 'actions',
      width: 132,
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
  )
  return cols
})

/** 取条目某字符串字段（列渲染用，避免与 strOf(draft) 混淆）。 */
function strOf0(item: ListItem, key: string): string {
  return (item[key] as string | undefined) ?? ''
}
</script>

<template>
  <div class="list-editor">
    <NSpace justify="space-between" align="center" class="list-editor__bar">
      <span class="list-editor__count">{{ t('cms.list.total', { count: modelValue.length }) }}</span>
      <NButton size="small" :disabled="!canEdit" @click="openAdd">{{ t('common.add') }}</NButton>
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
      :title="editingIndex === -1 ? addTitle || t('cms.list.addTitle') : editTitle || t('cms.list.editTitle')"
      @submit="onDrawerSubmit"
    >
      <NSpace vertical :size="16">
        <div v-for="field in fields" :key="field.key" class="list-editor__field">
          <label class="list-editor__label">{{ field.label }}</label>
          <BilingualInput
            v-if="field.type === 'lang'"
            :model-value="langOf(field.key)"
            :type="field.textarea ? 'textarea' : 'text'"
            @update:model-value="(v: LangText) => setField(field.key, v)"
          />
          <ImageUpload
            v-else-if="field.type === 'image'"
            :model-value="strOf(field.key)"
            @update:model-value="(v: string) => setField(field.key, v)"
          />
          <NSwitch
            v-else-if="field.type === 'switch'"
            :value="boolOf(field.key)"
            @update:value="(v: boolean) => setField(field.key, v)"
          />
          <NSelect
            v-else-if="field.type === 'select'"
            :value="strOf(field.key)"
            :options="(field.options ?? []) as SelectOption[]"
            @update:value="(v: string) => setField(field.key, v)"
          />
          <NInput
            v-else
            :type="field.textarea ? 'textarea' : 'text'"
            :value="strOf(field.key)"
            :placeholder="field.placeholder"
            @update:value="(v: string) => setField(field.key, v)"
          />
        </div>
      </NSpace>
    </FormDrawer>
  </div>
</template>

<style scoped>
.list-editor {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.list-editor__bar {
  width: 100%;
}

.list-editor__count {
  color: var(--text-secondary);
  font-size: 13px;
}

.list-editor__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.list-editor__label {
  font-size: 13px;
  color: var(--text-secondary);
}
</style>
