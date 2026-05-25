<script setup lang="ts">
/**
 * 合作入口页配置面板（US-092 AC#4 · 对应原始 PRD §3.7.1）。
 * 管理 4 入口（成为展商 / 项目路演 / 新产品 / 赞助商）的 显示开关 / 排序值 / 跳转链接 / 图标 + zh-en 标题 / 副标题 / 帮助文案。
 * DataTable 列内行内显隐开关（即时 upsert）+ 编辑抽屉（BilingualInput 双语 + 图标 / 链接 / 排序 / 显隐）。
 * 入口固定四类（按 type 即 entry_key upsert），写操作走 cooperation.save 权限闸，保存后 emit saved 刷新页头版本。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NInput,
  NInputNumber,
  NSpace,
  NSwitch,
  type DataTableColumns,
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
import { pickText } from '@/utils/lang'
import { useAuthStore } from '@/stores/auth'
import { getCooperationEntries, saveCooperationEntry } from '@/api/cooperation'
import type { Locale } from '@/i18n'
import type { CooperationEntryConfig, LangText } from '@/types'
import { cloneEntry } from './cooperationDict'

const emit = defineEmits<{
  (e: 'saved'): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const canSave = (): boolean => authStore.canAction('cooperation.save')

const loading = ref(true)
const error = ref(false)
const items = ref<CooperationEntryConfig[]>([])
const togglingType = ref('')

// —— 编辑抽屉 ——
const drawerShow = ref(false)
const submitting = ref(false)
const draft = ref<CooperationEntryConfig | null>(null)

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getCooperationEntries()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function openEdit(type: string): void {
  const found = items.value.find((e) => e.type === type)
  if (!found) return
  draft.value = cloneEntry(found)
  drawerShow.value = true
}

function setTitle(value: LangText): void {
  if (draft.value) draft.value = { ...draft.value, title: value }
}
function setSubtitle(value: LangText): void {
  if (draft.value) draft.value = { ...draft.value, subtitle: value }
}
function setHelpText(value: LangText): void {
  if (draft.value) draft.value = { ...draft.value, helpText: value }
}

/** 行内显隐切换：即时 upsert（保留其余字段）。 */
async function toggleVisible(type: string, value: boolean): Promise<void> {
  if (!canSave()) {
    naive.message?.error(t('cooperation.entries.noSavePerm'))
    return
  }
  const found = items.value.find((e) => e.type === type)
  if (!found) return
  togglingType.value = type
  try {
    await saveCooperationEntry({ ...cloneEntry(found), visible: value })
    naive.message?.success(t('cooperation.entries.saved'))
    await load()
    emit('saved')
  } catch {
    // 保存失败已由请求层提示
  } finally {
    togglingType.value = ''
  }
}

async function onSubmit(): Promise<void> {
  const entry = draft.value
  if (!entry) return
  if (!canSave()) {
    naive.message?.error(t('cooperation.entries.noSavePerm'))
    return
  }
  if (entry.title.zh.trim() === '') {
    naive.message?.error(t('cooperation.entries.titleRequired'))
    return
  }
  if (entry.link.trim() === '') {
    naive.message?.error(t('cooperation.entries.linkRequired'))
    return
  }
  submitting.value = true
  try {
    await saveCooperationEntry(entry)
    naive.message?.success(t('cooperation.entries.saved'))
    drawerShow.value = false
    await load()
    emit('saved')
  } catch {
    // 校验 / 保存错误已提示，抽屉保持打开供修正
  } finally {
    submitting.value = false
  }
}

// NTabs animated 惰性激活面板的 onMounted 钩子不稳定，setup 阶段直接拉取。
void load()

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('cooperation.entries.sortOrder'),
    key: 'sortOrder',
    width: 72,
    render: (row) => (row as unknown as CooperationEntryConfig).sortOrder,
  },
  {
    title: t('cooperation.entries.type'),
    key: 'type',
    width: 120,
    render: (row) => t(`cooperation.typeOptions.${(row as unknown as CooperationEntryConfig).type}`),
  },
  {
    title: t('cooperation.entries.title'),
    key: 'title',
    minWidth: 160,
    render: (row) =>
      pickText((row as unknown as CooperationEntryConfig).title, locale.value as Locale) || '—',
  },
  {
    title: t('cooperation.entries.icon'),
    key: 'icon',
    width: 110,
    render: (row) => (row as unknown as CooperationEntryConfig).icon || '—',
  },
  {
    title: t('cooperation.entries.link'),
    key: 'link',
    minWidth: 200,
    render: (row) => (row as unknown as CooperationEntryConfig).link || '—',
  },
  {
    title: t('cooperation.entries.visible'),
    key: 'visible',
    width: 90,
    render: (row) => {
      const item = row as unknown as CooperationEntryConfig
      return h(NSwitch, {
        value: item.visible,
        size: 'small',
        disabled: !canSave() || togglingType.value === item.type,
        loading: togglingType.value === item.type,
        'onUpdate:value': (v: boolean) => void toggleVisible(item.type, v),
      })
    },
  },
  {
    title: t('cooperation.entries.actions'),
    key: 'actions',
    width: 80,
    render: (row) => {
      const item = row as unknown as CooperationEntryConfig
      return h(
        NButton,
        { size: 'small', disabled: !canSave(), onClick: () => openEdit(item.type) },
        () => t('common.edit'),
      )
    },
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="5">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="coop-entries">
      <p class="coop-entries__hint">{{ t('cooperation.entries.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="560"
        :submitting="submitting"
        :title="t('cooperation.entries.editTitle')"
        @submit="onSubmit"
      >
        <NSpace v-if="draft" vertical :size="16">
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.type') }}</label>
            <NInput :value="t(`cooperation.typeOptions.${draft.type}`)" disabled />
          </div>
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.title') }}</label>
            <BilingualInput
              :model-value="draft.title"
              @update:model-value="(v: LangText) => setTitle(v)"
            />
          </div>
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.subtitle') }}</label>
            <BilingualInput
              :model-value="draft.subtitle"
              @update:model-value="(v: LangText) => setSubtitle(v)"
            />
          </div>
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.helpText') }}</label>
            <BilingualInput
              :model-value="draft.helpText"
              type="textarea"
              @update:model-value="(v: LangText) => setHelpText(v)"
            />
          </div>
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.icon') }}</label>
            <NInput
              v-model:value="draft.icon"
              :placeholder="t('cooperation.entries.iconPlaceholder')"
            />
          </div>
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.link') }}</label>
            <NInput
              v-model:value="draft.link"
              :placeholder="t('cooperation.entries.linkPlaceholder')"
            />
          </div>
          <div class="coop-entries__field">
            <label class="coop-entries__label">{{ t('cooperation.entries.sortOrder') }}</label>
            <NInputNumber v-model:value="draft.sortOrder" :min="0" />
          </div>
          <div class="coop-entries__field coop-entries__field--row">
            <label class="coop-entries__label">{{ t('cooperation.entries.visible') }}</label>
            <NSwitch v-model:value="draft.visible" />
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.coop-entries {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.coop-entries__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.coop-entries__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.coop-entries__field--row {
  flex-direction: row;
  align-items: center;
  gap: var(--space-3);
}

.coop-entries__label {
  font-size: 13px;
  color: var(--text-secondary);
}
</style>
