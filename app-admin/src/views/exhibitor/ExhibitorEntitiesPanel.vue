<script setup lang="ts">
/**
 * 展商主体管理面板（US-088 AC1/AC2）：列表筛选 + 新增 / 编辑 / 删除 + 审核状态、前台发布双字段维护。
 * 字段含：名称 / 简介（多语言）、分类、审核状态 + 前台发布双字段、推荐位、排序、展位信息（展馆 / 展位号）、
 * 导航补充、官网 / 视频、联系方式（联系人 / 电话 / 二维码列表）、权益文案列表、布展须知文档（多语言）、绑定用户账号。
 * 列表筛选：名称关键词 + 分类 + 审核状态 + 发布状态；「前台可见」列直观体现 AC2「审核通过 + 发布开启」双字段条件。
 * 列表用 DataTable（本地数据、分页），新增 / 编辑用 FormDrawer，删除用命令式确认；
 * 保存整表覆盖并刷新 version。编辑按 exhibitor.audit 权限闸控（展商主体的主要写操作为审核 / 发布）。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NImage,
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
import {
  BilingualInput,
  ContentSkeleton,
  DataTable,
  ErrorState,
  FilterBar,
  FormDrawer,
  ImageUpload,
} from '@/components'
import { naive } from '@/utils/naive'
import { emptyLangText, pickText } from '@/utils/lang'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'
import { getExhibitors, saveExhibitors } from '@/api/exhibitor'
import type { Locale } from '@/i18n'
import type {
  AdminExhibitor,
  ExhibitorAuditStatus,
  ExhibitorCategory,
  LangText,
} from '@/types'
import {
  AUDIT_CODES,
  CATEGORY_CODES,
  auditTagType,
  blankExhibitor,
  blankQr,
  cloneExhibitor,
} from './exhibitorDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const confirm = useConfirm()
const canEdit = (): boolean => authStore.canAction('exhibitor.audit')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<AdminExhibitor[]>([])

const drawerShow = ref(false)
const editingId = ref<string | null>(null)
const draft = ref<AdminExhibitor>(blankExhibitor())

// —— 筛选：草稿 + 已应用快照（查询时同步，重置时清空）——
type PublishFilter = 'all' | 'published' | 'unpublished'
interface ExhibitorFilter {
  keyword: string
  category: ExhibitorCategory | 'all'
  auditStatus: ExhibitorAuditStatus | 'all'
  publishStatus: PublishFilter
}
function emptyFilter(): ExhibitorFilter {
  return { keyword: '', category: 'all', auditStatus: 'all', publishStatus: 'all' }
}
const filterDraft = ref<ExhibitorFilter>(emptyFilter())
const appliedFilter = ref<ExhibitorFilter>(emptyFilter())

const categoryOptions = computed<SelectOption[]>(() => [
  { label: t('exhibitor.filter.all'), value: 'all' },
  ...CATEGORY_CODES.map((code) => ({ label: t(`exhibitor.categoryOptions.${code}`), value: code })),
])
const auditOptions = computed<SelectOption[]>(() => [
  { label: t('exhibitor.filter.all'), value: 'all' },
  ...AUDIT_CODES.map((code) => ({ label: t(`exhibitor.auditOptions.${code}`), value: code })),
])
const publishOptions = computed<SelectOption[]>(() => [
  { label: t('exhibitor.filter.all'), value: 'all' },
  { label: t('exhibitor.filter.published'), value: 'published' },
  { label: t('exhibitor.filter.unpublished'), value: 'unpublished' },
])
// 表单内分类 / 审核状态下拉（无「全部」项）。
const categoryFormOptions = computed<SelectOption[]>(() =>
  CATEGORY_CODES.map((code) => ({ label: t(`exhibitor.categoryOptions.${code}`), value: code })),
)
const auditFormOptions = computed<SelectOption[]>(() =>
  AUDIT_CODES.map((code) => ({ label: t(`exhibitor.auditOptions.${code}`), value: code })),
)

/** 前台可见 = 审核通过 AND 发布开启（AC2 双字段条件）。 */
function isFrontVisible(item: AdminExhibitor): boolean {
  return item.auditStatus === 'approved' && item.publishStatus
}

/** 应用筛选 + 按 sortOrder 升序（展示用，不改 items 原序）。 */
const displayItems = computed<AdminExhibitor[]>(() => {
  const f = appliedFilter.value
  const lang = locale.value as Locale
  const kw = f.keyword.trim().toLowerCase()
  return items.value
    .filter((item) => {
      if (kw) {
        const name = `${pickText(item.name, lang)} ${item.name.zh} ${item.name.en}`.toLowerCase()
        if (!name.includes(kw)) return false
      }
      if (f.category !== 'all' && item.category !== f.category) return false
      if (f.auditStatus !== 'all' && item.auditStatus !== f.auditStatus) return false
      if (f.publishStatus === 'published' && !item.publishStatus) return false
      if (f.publishStatus === 'unpublished' && item.publishStatus) return false
      return true
    })
    .sort((a, b) => a.sortOrder - b.sortOrder)
})

const tableData = computed(() => displayItems.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getExhibitors()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onSearch(): void {
  appliedFilter.value = { ...filterDraft.value }
}
function onReset(): void {
  filterDraft.value = emptyFilter()
  appliedFilter.value = emptyFilter()
}

// —— 行内开关 / 编辑 / 删除均按 id 定位（筛选 / 分页后行序与 items 不一致）——
function patchById(id: string, patch: Partial<AdminExhibitor>): void {
  items.value = items.value.map((item) => (item.id === id ? { ...item, ...patch } : item))
}
function togglePublish(id: string, value: boolean): void {
  patchById(id, { publishStatus: value })
}
function toggleRecommended(id: string, value: boolean): void {
  patchById(id, { recommended: value })
}

function openAdd(): void {
  editingId.value = null
  draft.value = { ...blankExhibitor(), id: `ex-${Date.now()}` }
  drawerShow.value = true
}
function openEdit(id: string): void {
  const found = items.value.find((item) => item.id === id)
  if (!found) return
  editingId.value = id
  draft.value = cloneExhibitor(found)
  drawerShow.value = true
}
async function removeItem(id: string): Promise<void> {
  const ok = await confirm({ content: t('exhibitor.entities.deleteConfirm') })
  if (!ok) return
  items.value = items.value.filter((item) => item.id !== id)
}

// —— 联系二维码（双语标签 + 图片）不可变编辑 ——
function addQr(): void {
  draft.value = { ...draft.value, qrs: [...draft.value.qrs, blankQr()] }
}
function updateQrLabel(index: number, value: LangText): void {
  draft.value = {
    ...draft.value,
    qrs: draft.value.qrs.map((q, i) => (i === index ? { ...q, label: value } : q)),
  }
}
function updateQrImage(index: number, value: string): void {
  draft.value = {
    ...draft.value,
    qrs: draft.value.qrs.map((q, i) => (i === index ? { ...q, image: value } : q)),
  }
}
function removeQr(index: number): void {
  draft.value = { ...draft.value, qrs: draft.value.qrs.filter((_, i) => i !== index) }
}

// —— 权益文案列表（双语逐条）不可变编辑 ——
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

function setCategory(value: ExhibitorCategory): void {
  draft.value = { ...draft.value, category: value }
}
function setAuditStatus(value: ExhibitorAuditStatus): void {
  draft.value = { ...draft.value, auditStatus: value }
}
function setSortOrder(value: number | null): void {
  draft.value = { ...draft.value, sortOrder: value ?? 0 }
}

function onDrawerSubmit(): void {
  const nameEmpty = !draft.value.name.zh.trim() && !draft.value.name.en.trim()
  if (nameEmpty) {
    naive.message?.error(t('exhibitor.entities.nameRequired'))
    return
  }
  if (editingId.value === null) {
    items.value = [...items.value, { ...draft.value }]
  } else {
    const id = editingId.value
    items.value = items.value.map((item) => (item.id === id ? { ...draft.value } : item))
  }
  drawerShow.value = false
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const result = await saveExhibitors(items.value)
    naive.message?.success(t('exhibitor.saved'))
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
      title: t('exhibitor.entities.logo'),
      key: 'logo',
      width: 72,
      render: (row) => {
        const item = row as unknown as AdminExhibitor
        if (item.logo) {
          return h(NImage, {
            src: item.logo,
            width: 40,
            height: 40,
            objectFit: 'cover',
            class: 'exhibitor-entities__logo',
          })
        }
        const initial = pickText(item.name, lang).slice(0, 1) || '—'
        return h('span', { class: 'exhibitor-entities__logo exhibitor-entities__logo--empty' }, initial)
      },
    },
    {
      title: t('exhibitor.entities.name'),
      key: 'name',
      minWidth: 160,
      render: (row) => pickText((row as unknown as AdminExhibitor).name, lang),
    },
    {
      title: t('exhibitor.entities.category'),
      key: 'category',
      width: 96,
      render: (row) =>
        h(
          NTag,
          { size: 'small', bordered: false },
          () => t(`exhibitor.categoryOptions.${(row as unknown as AdminExhibitor).category}`),
        ),
    },
    {
      title: t('exhibitor.entities.booth'),
      key: 'booth',
      width: 130,
      render: (row) => {
        const item = row as unknown as AdminExhibitor
        const venue = pickText(item.venueName, lang)
        const text = [venue, item.boothNo].filter(Boolean).join(' · ')
        return text || '—'
      },
    },
    {
      title: t('exhibitor.entities.boundAccount'),
      key: 'boundAccount',
      width: 150,
      render: (row) => {
        const account = (row as unknown as AdminExhibitor).boundUserAccount
        return account
          ? account
          : h(NTag, { size: 'small', type: 'default', bordered: false }, () =>
              t('exhibitor.entities.unbound'),
            )
      },
    },
    {
      title: t('exhibitor.entities.auditStatus'),
      key: 'auditStatus',
      width: 96,
      render: (row) => {
        const status = (row as unknown as AdminExhibitor).auditStatus
        return h(NTag, { size: 'small', type: auditTagType(status), bordered: false }, () =>
          t(`exhibitor.auditOptions.${status}`),
        )
      },
    },
    {
      title: t('exhibitor.entities.publish'),
      key: 'publish',
      width: 80,
      render: (row) => {
        const item = row as unknown as AdminExhibitor
        return editable
          ? h(NSwitch, {
              value: item.publishStatus,
              size: 'small',
              'onUpdate:value': (v: boolean) => togglePublish(item.id, v),
            })
          : h(
              NTag,
              { size: 'small', type: item.publishStatus ? 'success' : 'default', bordered: false },
              () => (item.publishStatus ? t('exhibitor.entities.on') : t('exhibitor.entities.off')),
            )
      },
    },
    {
      title: t('exhibitor.entities.recommended'),
      key: 'recommended',
      width: 80,
      render: (row) => {
        const item = row as unknown as AdminExhibitor
        return editable
          ? h(NSwitch, {
              value: item.recommended,
              size: 'small',
              'onUpdate:value': (v: boolean) => toggleRecommended(item.id, v),
            })
          : h(
              NTag,
              { size: 'small', type: item.recommended ? 'info' : 'default', bordered: false },
              () => (item.recommended ? t('exhibitor.entities.on') : t('exhibitor.entities.off')),
            )
      },
    },
    {
      title: t('exhibitor.entities.frontVisible'),
      key: 'frontVisible',
      width: 96,
      render: (row) => {
        const visible = isFrontVisible(row as unknown as AdminExhibitor)
        return h(
          NTag,
          { size: 'small', type: visible ? 'success' : 'warning', bordered: false },
          () => (visible ? t('exhibitor.entities.visible') : t('exhibitor.entities.hidden')),
        )
      },
    },
    {
      title: t('exhibitor.entities.sortOrder'),
      key: 'sortOrder',
      width: 72,
      render: (row) => (row as unknown as AdminExhibitor).sortOrder,
    },
    {
      title: t('exhibitor.entities.actions'),
      key: 'actions',
      width: 140,
      render: (row) => {
        const item = row as unknown as AdminExhibitor
        return h(NSpace, { size: 4 }, () => [
          h(NButton, { size: 'small', disabled: !editable, onClick: () => openEdit(item.id) }, () =>
            t('common.edit'),
          ),
          h(
            NButton,
            {
              size: 'small',
              type: 'error',
              quaternary: true,
              disabled: !editable,
              onClick: () => removeItem(item.id),
            },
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
    <div v-else class="exhibitor-entities">
      <FilterBar @search="onSearch" @reset="onReset">
        <NInput
          v-model:value="filterDraft.keyword"
          clearable
          :placeholder="t('exhibitor.filter.keywordPlaceholder')"
          class="exhibitor-entities__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.category"
          :options="categoryOptions"
          class="exhibitor-entities__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.auditStatus"
          :options="auditOptions"
          class="exhibitor-entities__filter-select"
        />
        <NSelect
          v-model:value="filterDraft.publishStatus"
          :options="publishOptions"
          class="exhibitor-entities__filter-select"
        />
        <template #actions>
          <NButton :disabled="!canEdit()" @click="openAdd">{{ t('common.add') }}</NButton>
          <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
            {{ t('common.save') }}
          </NButton>
        </template>
      </FilterBar>

      <p class="exhibitor-entities__hint">{{ t('exhibitor.entities.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="640"
        :title="editingId === null ? t('exhibitor.entities.addTitle') : t('exhibitor.entities.editTitle')"
        @submit="onDrawerSubmit"
      >
        <NSpace vertical :size="16">
          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.logo') }}</label>
            <ImageUpload v-model="draft.logo" />
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.name') }}</label>
            <BilingualInput v-model="draft.name" />
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.intro') }}</label>
            <BilingualInput v-model="draft.intro" type="textarea" />
          </div>

          <div class="exhibitor-entities__grid">
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.category') }}</label>
              <NSelect
                :value="draft.category"
                :options="categoryFormOptions"
                @update:value="(v: ExhibitorCategory) => setCategory(v)"
              />
            </div>
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.auditStatus') }}</label>
              <NSelect
                :value="draft.auditStatus"
                :options="auditFormOptions"
                @update:value="(v: ExhibitorAuditStatus) => setAuditStatus(v)"
              />
            </div>
          </div>

          <div class="exhibitor-entities__grid">
            <div class="exhibitor-entities__field exhibitor-entities__field--inline">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.publish') }}</label>
              <NSwitch v-model:value="draft.publishStatus" />
            </div>
            <div class="exhibitor-entities__field exhibitor-entities__field--inline">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.recommended') }}</label>
              <NSwitch v-model:value="draft.recommended" />
            </div>
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.sortOrder') }}</label>
              <NInputNumber
                :value="draft.sortOrder"
                :min="0"
                @update:value="(v: number | null) => setSortOrder(v)"
              />
            </div>
          </div>

          <div class="exhibitor-entities__grid">
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.venueName') }}</label>
              <BilingualInput v-model="draft.venueName" />
            </div>
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.boothNo') }}</label>
              <NInput v-model:value="draft.boothNo" :placeholder="t('exhibitor.entities.boothPlaceholder')" />
            </div>
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.navNote') }}</label>
            <BilingualInput v-model="draft.navNote" />
          </div>

          <div class="exhibitor-entities__grid">
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.website') }}</label>
              <NInput v-model:value="draft.website" placeholder="https://" />
            </div>
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.video') }}</label>
              <NInput v-model:value="draft.video" placeholder="https://" />
            </div>
          </div>

          <div class="exhibitor-entities__grid">
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.contactName') }}</label>
              <BilingualInput v-model="draft.contactName" />
            </div>
            <div class="exhibitor-entities__field">
              <label class="exhibitor-entities__label">{{ t('exhibitor.entities.contactPhone') }}</label>
              <NInput v-model:value="draft.contactPhone" />
            </div>
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.qrs') }}</label>
            <NSpace vertical :size="12">
              <div v-for="(q, i) in draft.qrs" :key="i" class="exhibitor-entities__qr">
                <div class="exhibitor-entities__qr-label">
                  <BilingualInput
                    :model-value="q.label"
                    @update:model-value="(v: LangText) => updateQrLabel(i, v)"
                  />
                </div>
                <ImageUpload
                  :model-value="q.image"
                  @update:model-value="(v: string) => updateQrImage(i, v)"
                />
                <NButton size="small" quaternary type="error" @click="removeQr(i)">
                  {{ t('common.delete') }}
                </NButton>
              </div>
              <NButton size="small" dashed @click="addQr">{{ t('exhibitor.entities.addQr') }}</NButton>
            </NSpace>
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.benefits') }}</label>
            <NSpace vertical :size="8">
              <div v-for="(b, i) in draft.benefits" :key="i" class="exhibitor-entities__benefit">
                <BilingualInput
                  :model-value="b"
                  @update:model-value="(v: LangText) => updateBenefit(i, v)"
                />
                <NButton size="small" quaternary type="error" @click="removeBenefit(i)">
                  {{ t('common.delete') }}
                </NButton>
              </div>
              <NButton size="small" dashed @click="addBenefit">
                {{ t('exhibitor.entities.addBenefit') }}
              </NButton>
            </NSpace>
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.setupGuideDoc') }}</label>
            <BilingualInput
              v-model="draft.setupGuideDoc"
              zh-placeholder="https://… (中文文档链接)"
              en-placeholder="https://… (EN doc link)"
            />
          </div>

          <div class="exhibitor-entities__field">
            <label class="exhibitor-entities__label">{{ t('exhibitor.entities.boundAccount') }}</label>
            <NInput
              v-model:value="draft.boundUserAccount"
              :placeholder="t('exhibitor.entities.boundPlaceholder')"
            />
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.exhibitor-entities {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.exhibitor-entities__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.exhibitor-entities__filter-input {
  width: 220px;
}

.exhibitor-entities__filter-select {
  width: 150px;
}

.exhibitor-entities__logo {
  width: 40px;
  height: 40px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--divider);
  overflow: hidden;
}

.exhibitor-entities__logo--empty {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--bg-subtle);
  color: var(--text-tertiary);
  font-size: 16px;
  font-weight: 600;
}

.exhibitor-entities__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.exhibitor-entities__field--inline {
  flex-direction: column;
}

.exhibitor-entities__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.exhibitor-entities__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
}

.exhibitor-entities__qr {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
}

.exhibitor-entities__qr-label {
  flex: 1;
}

.exhibitor-entities__benefit {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
}

.exhibitor-entities__benefit > :first-child {
  flex: 1;
}
</style>
