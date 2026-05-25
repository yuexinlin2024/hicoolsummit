<script setup lang="ts">
/**
 * 快捷入口面板（US-084 AC2）：增删 / 排序（上移下移）/ 显隐 / 图标 / 链接 / 双语标签。
 * 列表用 DataTable（无分页、本地数据），新增/编辑用 FormDrawer，删除用命令式确认。
 * 保存整表覆盖并刷新 version；sortOrder 按列表顺序在保存时归一。编辑按 cms.save 闸控。
 */
import { computed, h, ref } from 'vue'
import { NButton, NInput, NSpace, NSwitch, NTag, type DataTableColumns } from 'naive-ui'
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
import { getQuickNav, saveQuickNav } from '@/api/cms'
import type { Locale } from '@/i18n'
import type { QuickNavItem } from '@/types'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const confirm = useConfirm()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<QuickNavItem[]>([])

const drawerShow = ref(false)
const editingIndex = ref(-1)
const draft = ref<QuickNavItem>(blankItem())

function blankItem(): QuickNavItem {
  return { id: '', icon: '', label: emptyLangText(), link: '', sortOrder: 0, visible: true }
}

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getQuickNav()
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

function toggleVisible(index: number, value: boolean): void {
  items.value = items.value.map((item, i) => (i === index ? { ...item, visible: value } : item))
}

function openAdd(): void {
  editingIndex.value = -1
  draft.value = { ...blankItem(), id: `qn-${Date.now()}` }
  drawerShow.value = true
}

function openEdit(index: number): void {
  editingIndex.value = index
  const item = items.value[index]
  draft.value = { ...item, label: { ...item.label } }
  drawerShow.value = true
}

async function removeItem(index: number): Promise<void> {
  const ok = await confirm({ content: t('cms.quickNav.deleteConfirm') })
  if (!ok) return
  items.value = items.value.filter((_, i) => i !== index)
}

function onDrawerSubmit(): void {
  const labelEmpty = !draft.value.label.zh.trim() && !draft.value.label.en.trim()
  if (labelEmpty) {
    naive.message?.error(t('cms.quickNav.labelRequired'))
    return
  }
  if (!draft.value.link.trim()) {
    naive.message?.error(t('cms.quickNav.linkRequired'))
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
    const result = await saveQuickNav(normalized)
    items.value = normalized
    naive.message?.success(t('cms.saved'))
    emit('saved', result.version)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（实例创建即触发）：NTabs animated 下惰性激活的面板，
// onMounted 在 tab 切换过渡中不稳定，故不依赖 mount 钩子。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const lang = locale.value as Locale
  const editable = canEdit()
  return [
    {
      title: t('cms.quickNav.order'),
      key: 'order',
      width: 110,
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
      title: t('cms.quickNav.icon'),
      key: 'icon',
      width: 120,
      render: (row) => (row as unknown as QuickNavItem).icon || '—',
    },
    {
      title: t('cms.quickNav.label'),
      key: 'label',
      render: (row) => pickText((row as unknown as QuickNavItem).label, lang),
    },
    {
      title: t('cms.quickNav.link'),
      key: 'link',
      ellipsis: true,
      render: (row) => (row as unknown as QuickNavItem).link,
    },
    {
      title: t('cms.quickNav.visible'),
      key: 'visible',
      width: 90,
      render: (row, index) => {
        const item = row as unknown as QuickNavItem
        return editable
          ? h(NSwitch, {
              value: item.visible,
              size: 'small',
              'onUpdate:value': (v: boolean) => toggleVisible(index, v),
            })
          : h(
              NTag,
              { size: 'small', type: item.visible ? 'success' : 'default', bordered: false },
              () => (item.visible ? t('cms.quickNav.on') : t('cms.quickNav.off')),
            )
      },
    },
    {
      title: t('cms.quickNav.actions'),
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
  <ContentSkeleton :loading="loading" :rows="5">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="quick-nav">
      <NSpace justify="space-between" align="center" class="quick-nav__bar">
        <span class="quick-nav__hint">{{ t('cms.quickNav.hint') }}</span>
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
        :title="editingIndex === -1 ? t('cms.quickNav.addTitle') : t('cms.quickNav.editTitle')"
        @submit="onDrawerSubmit"
      >
        <NSpace vertical :size="16">
          <div class="quick-nav__field">
            <label class="quick-nav__label">{{ t('cms.quickNav.icon') }}</label>
            <NInput v-model:value="draft.icon" :placeholder="t('cms.quickNav.iconPlaceholder')" />
          </div>
          <div class="quick-nav__field">
            <label class="quick-nav__label">{{ t('cms.quickNav.label') }}</label>
            <BilingualInput v-model="draft.label" />
          </div>
          <div class="quick-nav__field">
            <label class="quick-nav__label">{{ t('cms.quickNav.link') }}</label>
            <NInput v-model:value="draft.link" :placeholder="t('cms.quickNav.linkPlaceholder')" />
          </div>
          <div class="quick-nav__field">
            <label class="quick-nav__label">{{ t('cms.quickNav.visible') }}</label>
            <NSwitch v-model:value="draft.visible" />
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.quick-nav {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.quick-nav__bar {
  width: 100%;
}

.quick-nav__hint {
  color: var(--text-secondary);
  font-size: 13px;
}

.quick-nav__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.quick-nav__label {
  font-size: 13px;
  color: var(--text-secondary);
}
</style>
