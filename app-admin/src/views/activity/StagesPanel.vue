<script setup lang="ts">
/**
 * 分舞台管理面板（US-086 AC1）：新增 / 编辑 / 排序（上移下移）/ 启停（显隐）/ 双语名称 / 运营备注。
 * 列表 + 抽屉表单复用通用 ModuleListEditor（US-085），本面板只负责加载与整表保存：
 * 保存时 sortOrder 按列表顺序归一并刷新 version。编辑按 activity.save 闸控。
 */
import { computed, ref } from 'vue'
import { NButton, NSpace } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getStages, saveStages } from '@/api/activity'
import ModuleListEditor from '@/views/cms/ModuleListEditor.vue'
import type { ListFieldDef, ListItem } from '@/views/cms/listEditor'
import { itemsToStages, stagesToItems } from './activityDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('activity.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<ListItem[]>([])

const fields = computed<ListFieldDef[]>(() => [
  { key: 'name', label: t('activity.stages.name'), type: 'lang', required: true, inColumn: true },
  {
    key: 'remark',
    label: t('activity.stages.remark'),
    type: 'text',
    textarea: true,
    inColumn: true,
    placeholder: t('activity.stages.remarkPlaceholder'),
  },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = stagesToItems(await getStages())
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const normalized = itemsToStages(items.value)
    const result = await saveStages(normalized)
    items.value = stagesToItems(normalized)
    naive.message?.success(t('activity.saved'))
    emit('saved', result.version)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="stages-panel">
      <NSpace justify="space-between" align="center" class="stages-panel__bar">
        <span class="stages-panel__hint">{{ t('activity.stages.hint') }}</span>
        <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
          {{ t('common.save') }}
        </NButton>
      </NSpace>

      <ModuleListEditor
        v-model="items"
        :fields="fields"
        :can-edit="canEdit()"
        id-prefix="stage"
        :add-title="t('activity.stages.addTitle')"
        :edit-title="t('activity.stages.editTitle')"
        :delete-confirm="t('activity.stages.deleteConfirm')"
      />
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.stages-panel {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.stages-panel__bar {
  width: 100%;
}

.stages-panel__hint {
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
