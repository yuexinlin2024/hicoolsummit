<script setup lang="ts">
/**
 * 阶段配置面板（US-084 AC1）：运营阶段（宣传 / 招募 / 冲刺）+ 生效时间 + 备注。
 * 保存刷新 version 并上抛父级。含 loading / 错误态；编辑能力按 cms.save 权限闸控。
 */
import { computed, ref } from 'vue'
import {
  NButton,
  NDatePicker,
  NForm,
  NFormItem,
  NInput,
  NRadioButton,
  NRadioGroup,
  NSpace,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getStageConfig, saveStageConfig } from '@/api/cms'
import type { OperatingStage, StageConfig } from '@/types'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const canEdit = (): boolean => authStore.canAction('cms.save')

const loading = ref(true)
const error = ref(false)
const submitting = ref(false)
const model = ref<StageConfig>({ stage: 'recruitment', effectiveAt: '', remark: '' })

const stageOptions: OperatingStage[] = ['promotion', 'recruitment', 'sprint']

/** NDatePicker formatted-value 需 string|null：空串会触发解析崩溃，故空值映射为 null。 */
const effectiveAt = computed<string | null>({
  get: () => model.value.effectiveAt || null,
  set: (value) => {
    model.value = { ...model.value, effectiveAt: value ?? '' }
  },
})

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    model.value = await getStageConfig()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

async function onSave(): Promise<void> {
  submitting.value = true
  try {
    const result = await saveStageConfig(model.value)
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
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="3">
    <ErrorState v-if="error" @retry="load" />
    <NForm v-else label-placement="top" class="stage-panel">
      <NFormItem :label="t('cms.stage.current')">
        <NRadioGroup v-model:value="model.stage" :disabled="!canEdit()">
          <NRadioButton v-for="s in stageOptions" :key="s" :value="s">
            {{ t(`cms.stage.${s}`) }}
          </NRadioButton>
        </NRadioGroup>
      </NFormItem>

      <NFormItem :label="t('cms.stage.effectiveAt')">
        <NDatePicker
          v-model:formatted-value="effectiveAt"
          type="datetime"
          value-format="yyyy-MM-dd HH:mm:ss"
          :placeholder="t('cms.stage.effectiveAtPlaceholder')"
          :disabled="!canEdit()"
          clearable
        />
      </NFormItem>

      <NFormItem :label="t('cms.stage.remark')">
        <NInput
          v-model:value="model.remark"
          type="textarea"
          :rows="3"
          :placeholder="t('cms.stage.remarkPlaceholder')"
          :disabled="!canEdit()"
        />
      </NFormItem>

      <NSpace>
        <NButton type="primary" :loading="submitting" :disabled="!canEdit()" @click="onSave">
          {{ t('common.save') }}
        </NButton>
      </NSpace>
    </NForm>
  </ContentSkeleton>
</template>

<style scoped>
.stage-panel {
  max-width: 560px;
}
</style>
