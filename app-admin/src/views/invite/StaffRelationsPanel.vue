<script setup lang="ts">
/**
 * 内部员工账号关联管理面板（US-095）：维护内部员工与前台账号关联。
 * 字段：员工姓名* / 部门 / 工号（可选）/ 绑定手机号* / 统一 user_id / 状态 / 备注。
 * 手机号为【过渡键】（唯一），最终回写【user_id】（唯一）；关联控制 app 端观众邀请入口显隐与归因。
 * 列表筛选：姓名 / 部门 / 手机号 + 状态；列表用 DataTable（服务端筛选 + 本地分页），新增 / 编辑用 FormDrawer。
 * 保存按 invite.relate 权限闸控；每次保存为【单条】写（空 id 新增 / 非空 id 更新），镜像后端 saveStaffRelation。
 */
import { computed, h, ref } from 'vue'
import {
  NButton,
  NInput,
  NSelect,
  NSpace,
  NSwitch,
  NTag,
  type DataTableColumns,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState, FilterBar, FormDrawer } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getStaffRelations, saveStaffRelation } from '@/api/invite'
import type { AdminStaffRelation, StaffRelationFilter } from '@/types'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('invite.relate')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<AdminStaffRelation[]>([])

const drawerShow = ref(false)
const editingId = ref<string>('')
const draft = ref<AdminStaffRelation>(blankRelation())

// —— 筛选：草稿 + 已应用快照（查询时同步、重置时清空；列表服务端筛选）——
type StatusFilter = '' | '1' | '0'
interface PanelFilter {
  name: string
  department: string
  mobile: string
  status: StatusFilter
}
function emptyFilter(): PanelFilter {
  return { name: '', department: '', mobile: '', status: '' }
}
const filterDraft = ref<PanelFilter>(emptyFilter())

const statusOptions = computed<SelectOption[]>(() => [
  { label: t('invite.filter.allStatus'), value: '' },
  { label: t('invite.staff.statusActive'), value: '1' },
  { label: t('invite.staff.statusDisabled'), value: '0' },
])

function blankRelation(): AdminStaffRelation {
  return {
    id: '',
    staffName: '',
    department: '',
    staffNo: '',
    mobile: '',
    userId: '',
    status: 1,
    remark: '',
    createdAt: '',
    updatedAt: '',
  }
}

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    const filter: Partial<StaffRelationFilter> = {
      name: filterDraft.value.name.trim(),
      department: filterDraft.value.department.trim(),
      mobile: filterDraft.value.mobile.trim(),
      status: filterDraft.value.status,
    }
    items.value = await getStaffRelations(filter)
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function onSearch(): void {
  void load()
}
function onReset(): void {
  filterDraft.value = emptyFilter()
  void load()
}

function openAdd(): void {
  editingId.value = ''
  draft.value = blankRelation()
  drawerShow.value = true
}
function openEdit(row: AdminStaffRelation): void {
  editingId.value = row.id
  draft.value = { ...row }
  drawerShow.value = true
}

function setStatus(value: boolean): void {
  draft.value = { ...draft.value, status: value ? 1 : 0 }
}

async function onDrawerSubmit(): Promise<void> {
  if (!canEdit()) {
    naive.message?.error(t('invite.staff.noPerm'))
    return
  }
  submitting.value = true
  try {
    const result = await saveStaffRelation({
      id: editingId.value,
      staffName: draft.value.staffName,
      department: draft.value.department,
      staffNo: draft.value.staffNo,
      mobile: draft.value.mobile,
      userId: draft.value.userId,
      status: draft.value.status,
      remark: draft.value.remark,
    })
    naive.message?.success(t('invite.staff.saved'))
    drawerShow.value = false
    emit('saved', '')
    await load()
    // result.id 已落库；mock 版本号由 onSaved → loadMeta 异步刷新
    void result
  } catch {
    // 校验 / 唯一性冲突错误已由请求层经 ApiError 提示，抽屉保持打开供修正
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const editable = canEdit()
  return [
    {
      title: t('invite.staff.staffName'),
      key: 'staffName',
      minWidth: 120,
      render: (row) => (row as unknown as AdminStaffRelation).staffName || '—',
    },
    {
      title: t('invite.staff.department'),
      key: 'department',
      width: 130,
      render: (row) => (row as unknown as AdminStaffRelation).department || '—',
    },
    {
      title: t('invite.staff.staffNo'),
      key: 'staffNo',
      width: 110,
      render: (row) => (row as unknown as AdminStaffRelation).staffNo || '—',
    },
    {
      title: t('invite.staff.mobile'),
      key: 'mobile',
      width: 140,
      render: (row) => (row as unknown as AdminStaffRelation).mobile || '—',
    },
    {
      title: t('invite.staff.userId'),
      key: 'userId',
      width: 130,
      render: (row) => {
        const userId = (row as unknown as AdminStaffRelation).userId
        return userId
          ? userId
          : h(NTag, { size: 'small', type: 'default', bordered: false }, () =>
              t('invite.staff.notLinked'),
            )
      },
    },
    {
      title: t('invite.staff.status'),
      key: 'status',
      width: 88,
      render: (row) => {
        const active = (row as unknown as AdminStaffRelation).status === 1
        return h(
          NTag,
          { size: 'small', type: active ? 'success' : 'warning', bordered: false },
          () => (active ? t('invite.staff.statusActive') : t('invite.staff.statusDisabled')),
        )
      },
    },
    {
      title: t('invite.staff.remark'),
      key: 'remark',
      minWidth: 160,
      ellipsis: { tooltip: true },
      render: (row) => (row as unknown as AdminStaffRelation).remark || '—',
    },
    {
      title: t('invite.staff.updatedAt'),
      key: 'updatedAt',
      width: 160,
      render: (row) => (row as unknown as AdminStaffRelation).updatedAt || '—',
    },
    {
      title: t('invite.staff.actions'),
      key: 'actions',
      width: 88,
      render: (row) => {
        const item = row as unknown as AdminStaffRelation
        return h(
          NButton,
          { size: 'small', disabled: !editable, onClick: () => openEdit(item) },
          () => t('common.edit'),
        )
      },
    },
  ]
})
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="staff-relations">
      <FilterBar @search="onSearch" @reset="onReset">
        <NInput
          v-model:value="filterDraft.name"
          clearable
          :placeholder="t('invite.staff.namePlaceholder')"
          class="staff-relations__filter-input"
        />
        <NInput
          v-model:value="filterDraft.department"
          clearable
          :placeholder="t('invite.staff.departmentPlaceholder')"
          class="staff-relations__filter-input"
        />
        <NInput
          v-model:value="filterDraft.mobile"
          clearable
          :placeholder="t('invite.staff.mobilePlaceholder')"
          class="staff-relations__filter-input"
        />
        <NSelect
          v-model:value="filterDraft.status"
          :options="statusOptions"
          class="staff-relations__filter-select"
        />
        <template #actions>
          <NButton type="primary" :disabled="!canEdit()" @click="openAdd">
            {{ t('invite.staff.add') }}
          </NButton>
        </template>
      </FilterBar>

      <p class="staff-relations__hint">{{ t('invite.staff.hint') }}</p>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />

      <FormDrawer
        v-model:show="drawerShow"
        :width="520"
        :submitting="submitting"
        :title="editingId === '' ? t('invite.staff.addTitle') : t('invite.staff.editTitle')"
        @submit="onDrawerSubmit"
      >
        <NSpace vertical :size="16">
          <div class="staff-relations__field">
            <label class="staff-relations__label">
              {{ t('invite.staff.staffName') }}<span class="staff-relations__required">*</span>
            </label>
            <NInput
              v-model:value="draft.staffName"
              :placeholder="t('invite.staff.staffNamePlaceholder')"
            />
          </div>

          <div class="staff-relations__grid">
            <div class="staff-relations__field">
              <label class="staff-relations__label">{{ t('invite.staff.department') }}</label>
              <NInput
                v-model:value="draft.department"
                :placeholder="t('invite.staff.departmentPlaceholder')"
              />
            </div>
            <div class="staff-relations__field">
              <label class="staff-relations__label">{{ t('invite.staff.staffNo') }}</label>
              <NInput
                v-model:value="draft.staffNo"
                :placeholder="t('invite.staff.staffNoPlaceholder')"
              />
            </div>
          </div>

          <div class="staff-relations__field">
            <label class="staff-relations__label">
              {{ t('invite.staff.mobile') }}<span class="staff-relations__required">*</span>
            </label>
            <NInput
              v-model:value="draft.mobile"
              :placeholder="t('invite.staff.mobileInputPlaceholder')"
            />
            <span class="staff-relations__tip">{{ t('invite.staff.mobileTip') }}</span>
          </div>

          <div class="staff-relations__field">
            <label class="staff-relations__label">{{ t('invite.staff.userId') }}</label>
            <NInput
              v-model:value="draft.userId"
              :placeholder="t('invite.staff.userIdPlaceholder')"
            />
            <span class="staff-relations__tip">{{ t('invite.staff.userIdTip') }}</span>
          </div>

          <div class="staff-relations__field staff-relations__field--inline">
            <label class="staff-relations__label">{{ t('invite.staff.status') }}</label>
            <NSwitch :value="draft.status === 1" @update:value="(v: boolean) => setStatus(v)" />
            <span class="staff-relations__tip">{{ t('invite.staff.statusTip') }}</span>
          </div>

          <div class="staff-relations__field">
            <label class="staff-relations__label">{{ t('invite.staff.remark') }}</label>
            <NInput
              v-model:value="draft.remark"
              type="textarea"
              :autosize="{ minRows: 2, maxRows: 4 }"
              :maxlength="512"
              show-count
              :placeholder="t('invite.staff.remarkPlaceholder')"
            />
          </div>
        </NSpace>
      </FormDrawer>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.staff-relations {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.staff-relations__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.staff-relations__filter-input {
  width: 180px;
}

.staff-relations__filter-select {
  width: 140px;
}

.staff-relations__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.staff-relations__field--inline {
  flex-direction: column;
}

.staff-relations__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.staff-relations__required {
  margin-left: 2px;
  color: var(--color-error);
}

.staff-relations__tip {
  font-size: 12px;
  color: var(--text-tertiary);
}

.staff-relations__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
}
</style>
