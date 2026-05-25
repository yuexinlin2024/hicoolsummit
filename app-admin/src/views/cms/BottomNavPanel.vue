<script setup lang="ts">
/**
 * 底部导航面板（US-085）：固定 4 项（首页 / 日程 / 展商 / 我的，无中间悬浮门票入口）。
 * 仅可编辑双语标签 / 图标 / 显隐（日程 Tab 支持后台开关），不可增删改 key。保存整表覆盖刷新 version。
 */
import { ref } from 'vue'
import { NButton, NCard, NInput, NSpace, NSwitch } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { BilingualInput, ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getBottomNav, saveBottomNav } from '@/api/cms'
import type { BottomNavItem, LangText } from '@/types'

const emit = defineEmits<{ (e: 'saved', version: string): void }>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const items = ref<BottomNavItem[]>([])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getBottomNav()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

function setLabel(index: number, label: LangText): void {
  items.value = items.value.map((item, i) => (i === index ? { ...item, label } : item))
}
function setIcon(index: number, icon: string): void {
  items.value = items.value.map((item, i) => (i === index ? { ...item, icon } : item))
}
function setVisible(index: number, visible: boolean): void {
  items.value = items.value.map((item, i) => (i === index ? { ...item, visible } : item))
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const result = await saveBottomNav(items.value)
    naive.message?.success(t('cms.saved'))
    emit('saved', result.version)
  } catch {
    // 错误已由请求层统一提示
  } finally {
    submitting.value = false
  }
}

void load()
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="5">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="panel">
      <p class="panel__hint">{{ t('cms.bottomNav.hint') }}</p>
      <NCard
        v-for="(item, index) in items"
        :key="item.key"
        :title="t(`cms.bottomNav.key.${item.key}`)"
        size="small"
      >
        <div class="panel__field">
          <label class="panel__label">{{ t('cms.bottomNav.label') }}</label>
          <BilingualInput
            :model-value="item.label"
            :disabled="!canEdit()"
            @update:model-value="(v: LangText) => setLabel(index, v)"
          />
        </div>
        <div class="panel__field">
          <label class="panel__label">{{ t('cms.bottomNav.icon') }}</label>
          <NInput
            :value="item.icon"
            :placeholder="t('cms.bottomNav.iconPlaceholder')"
            :disabled="!canEdit()"
            @update:value="(v: string) => setIcon(index, v)"
          />
        </div>
        <div class="panel__field">
          <label class="panel__label">{{ t('cms.bottomNav.visible') }}</label>
          <NSwitch
            :value="item.visible"
            :disabled="!canEdit()"
            @update:value="(v: boolean) => setVisible(index, v)"
          />
        </div>
      </NCard>

      <NSpace>
        <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
          {{ t('common.save') }}
        </NButton>
      </NSpace>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.panel {
  max-width: 640px;
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.panel__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.panel__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}

.panel__label {
  font-size: 13px;
  color: var(--text-secondary);
}
</style>
