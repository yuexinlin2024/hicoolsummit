<script setup lang="ts">
/**
 * 单图上传：校验类型（PNG/JPG/SVG/WEBP）与大小（≤5MB）→ 上传得 CDN URL → v-model 回填。
 * v-model 绑定图片 URL 字符串；上传成功 emit 新 URL（不可变），可移除清空。
 * 含上传中 loading、预览、移除；样式只引 token（§8.2 无裸值）。
 */
import { ref } from 'vue'
import { NButton, NImage, NSpace, NUpload, type UploadCustomRequestOptions } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { naive } from '@/utils/naive'
import { uploadImage } from '@/api/cms'
import { ALLOWED_IMAGE_TYPES, validateImageFile } from '@/utils/upload'

const props = withDefaults(
  defineProps<{
    modelValue?: string
    disabled?: boolean
  }>(),
  {
    modelValue: '',
    disabled: false,
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void
}>()

const { t } = useI18n()
const uploading = ref(false)

const accept = ALLOWED_IMAGE_TYPES.join(',')

/** 上传前校验：类型 / 大小不合规则拦截并提示。 */
function beforeUpload(data: { file: { file?: File | null } }): boolean {
  const raw = data.file.file
  if (!raw) return false
  const result = validateImageFile(raw)
  if (!result.ok) {
    naive.message?.error(t(result.errorKey ?? 'cms.upload.typeError'))
    return false
  }
  return true
}

/** 自定义上传：调 api 得 CDN URL，回填 v-model。 */
async function customRequest({ file, onFinish, onError }: UploadCustomRequestOptions): Promise<void> {
  const raw = file.file
  if (!raw) {
    onError()
    return
  }
  uploading.value = true
  try {
    const { url } = await uploadImage(raw)
    emit('update:modelValue', url)
    onFinish()
  } catch {
    // 错误已由请求层统一提示
    onError()
  } finally {
    uploading.value = false
  }
}

function remove(): void {
  emit('update:modelValue', '')
}
</script>

<template>
  <div class="image-upload">
    <div v-if="modelValue" class="image-upload__preview">
      <NImage :src="modelValue" object-fit="cover" class="image-upload__img" />
      <NSpace v-if="!disabled" :size="8" class="image-upload__actions">
        <NUpload
          :accept="accept"
          :show-file-list="false"
          :custom-request="customRequest"
          @before-upload="beforeUpload"
        >
          <NButton size="small" :loading="uploading">{{ t('cms.upload.replace') }}</NButton>
        </NUpload>
        <NButton size="small" quaternary type="error" @click="remove">
          {{ t('cms.upload.remove') }}
        </NButton>
      </NSpace>
    </div>

    <NUpload
      v-else
      :accept="accept"
      :show-file-list="false"
      :disabled="disabled"
      :custom-request="customRequest"
      @before-upload="beforeUpload"
    >
      <NButton :loading="uploading" :disabled="disabled">{{ t('cms.upload.button') }}</NButton>
    </NUpload>

    <p class="image-upload__hint">{{ t('cms.upload.hint') }}</p>
  </div>
</template>

<style scoped>
.image-upload {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  width: 100%;
}

.image-upload__preview {
  display: flex;
  align-items: flex-start;
  gap: var(--space-3);
}

.image-upload__img {
  width: 120px;
  height: 80px;
  border-radius: var(--radius-base);
  overflow: hidden;
  border: 1px solid var(--divider);
  background: var(--bg-subtle);
}

.image-upload__actions {
  margin-top: var(--space-1);
}

.image-upload__hint {
  margin: 0;
  font-size: 12px;
  color: var(--text-tertiary);
}
</style>
