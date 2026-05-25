<script setup lang="ts">
/**
 * 联系能力统一配置面板（US-093 AC#3）。
 * 选择用户后回填其联系能力配置，统一配置：是否公开邮箱 / 允许留言 / 允许展示名片 / 身份标签 /
 * 所属主体 / 关联活动展商；保存按 user_id upsert 写入名片（hc_audience_card）。
 * 只读派生字段（允许交换联系方式 / 名片状态 / 可见范围）仅展示，不在此处编辑。
 * 写权限 = social.save；完成后 emit saved 刷新页头版本。
 */
import { computed, ref } from 'vue'
import {
  NButton,
  NDescriptions,
  NDescriptionsItem,
  NEmpty,
  NInput,
  NSelect,
  NSpace,
  NSwitch,
  NTag,
  type SelectOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import {
  getContactConfig,
  getSocialCardUsers,
  getSocialExhibitorOptions,
  saveContactConfig,
} from '@/api/social'
import type {
  ContactCapabilityConfig,
  ContactConfigSaveParams,
  SocialCardUser,
  SocialExhibitorOption,
} from '@/types'
import { IDENTITY_TAG_CODES } from './socialDict'

const emit = defineEmits<{
  (e: 'saved'): void
}>()

const { t, te } = useI18n()
const authStore = useAuthStore()
const canSave = (): boolean => authStore.canAction('social.save')

/** 名片状态 / 可见范围码 → 友好标签（未登记码回退原始值，避免裸 key）。 */
function cardStatusLabel(code: string): string {
  const key = `social.cardStatusOptions.${code}`
  return te(key) ? t(key) : code || '—'
}
function scopeLabel(code: string): string {
  const key = `social.scopeOptions.${code}`
  return te(key) ? t(key) : code || '—'
}

const usersLoading = ref(true)
const usersError = ref(false)
const users = ref<SocialCardUser[]>([])
const exhibitors = ref<SocialExhibitorOption[]>([])

const selectedUserId = ref('')
const configLoading = ref(false)
const saving = ref(false)
const config = ref<ContactCapabilityConfig | null>(null)
const form = ref<ContactConfigSaveParams>(emptyForm())

function emptyForm(): ContactConfigSaveParams {
  return {
    publicEmail: '',
    allowMessage: false,
    publishStatus: false,
    identityTags: [],
    affiliatedEntity: '',
    relatedExhibitorId: '',
  }
}

const userOptions = computed<SelectOption[]>(() =>
  users.value.map((u) => ({
    label: `${u.name}（#${u.userId}${u.roleLabel ? ' · ' + t(`social.roleLabel.${u.roleLabel}`) : ''}）`,
    value: u.userId,
  })),
)
const identityTagOptions = computed<SelectOption[]>(() =>
  IDENTITY_TAG_CODES.map((code) => ({ label: t(`social.identityTagOptions.${code}`), value: code })),
)
const exhibitorOptions = computed<SelectOption[]>(() =>
  exhibitors.value.map((e) => ({ label: e.name, value: e.id })),
)

/** 展商 id → 名称（找不到回退 id，空 → 占位）。 */
function exhibitorName(id: string): string {
  if (!id) return '—'
  return exhibitors.value.find((e) => e.id === id)?.name ?? id
}

async function loadOptions(): Promise<void> {
  usersLoading.value = true
  usersError.value = false
  try {
    const [u, ex] = await Promise.all([getSocialCardUsers(), getSocialExhibitorOptions()])
    users.value = u
    exhibitors.value = ex
  } catch {
    usersError.value = true
  } finally {
    usersLoading.value = false
  }
}

async function loadConfig(userId: string): Promise<void> {
  if (!userId) {
    config.value = null
    return
  }
  configLoading.value = true
  config.value = null
  try {
    const data = await getContactConfig(userId)
    config.value = data
    form.value = {
      publicEmail: data.publicEmail,
      allowMessage: data.allowMessage,
      publishStatus: data.publishStatus,
      identityTags: [...data.identityTags],
      affiliatedEntity: data.affiliatedEntity,
      relatedExhibitorId: data.relatedExhibitorId,
    }
  } catch {
    // 错误已由请求层提示；保持空态供重选
  } finally {
    configLoading.value = false
  }
}

function onSelectUser(userId: string): void {
  selectedUserId.value = userId
  void loadConfig(userId)
}

function setRelatedExhibitor(value: string | null): void {
  form.value = { ...form.value, relatedExhibitorId: value ?? '' }
}

async function onSave(): Promise<void> {
  if (!selectedUserId.value) return
  if (!canSave()) {
    naive.message?.error(t('social.contactConfig.noSavePerm'))
    return
  }
  saving.value = true
  try {
    const saved = await saveContactConfig(selectedUserId.value, form.value)
    config.value = saved
    form.value = {
      publicEmail: saved.publicEmail,
      allowMessage: saved.allowMessage,
      publishStatus: saved.publishStatus,
      identityTags: [...saved.identityTags],
      affiliatedEntity: saved.affiliatedEntity,
      relatedExhibitorId: saved.relatedExhibitorId,
    }
    naive.message?.success(t('social.contactConfig.saved'))
    emit('saved')
  } catch {
    // 校验错误已由请求层提示
  } finally {
    saving.value = false
  }
}

// 面板挂载即拉取用户 / 展商选项（NTabs animated 惰性激活下 onMounted 不稳定，setup 阶段直接拉取）。
void loadOptions()
</script>

<template>
  <ContentSkeleton :loading="usersLoading" :rows="6">
    <ErrorState v-if="usersError" @retry="loadOptions" />
    <div v-else class="social-cfg">
      <p class="social-cfg__hint">{{ t('social.contactConfig.hint') }}</p>

      <div class="social-cfg__picker">
        <label class="social-cfg__label">{{ t('social.contactConfig.user') }}</label>
        <NSelect
          :value="selectedUserId || null"
          :options="userOptions"
          filterable
          clearable
          :placeholder="t('social.contactConfig.userPlaceholder')"
          class="social-cfg__user-select"
          @update:value="(v: string | null) => onSelectUser(v ?? '')"
        />
      </div>

      <NEmpty
        v-if="!selectedUserId"
        :description="t('social.contactConfig.pickUserEmpty')"
        class="social-cfg__empty"
      />

      <ContentSkeleton v-else :loading="configLoading" :rows="6">
        <NSpace v-if="config" vertical :size="18">
          <!-- 可编辑：联系能力 -->
          <div class="social-cfg__field">
            <label class="social-cfg__label">{{ t('social.contactConfig.publishStatus') }}</label>
            <NSwitch v-model:value="form.publishStatus" />
            <p class="social-cfg__field-hint">{{ t('social.contactConfig.publishStatusHint') }}</p>
          </div>

          <div class="social-cfg__field">
            <label class="social-cfg__label">{{ t('social.contactConfig.allowMessage') }}</label>
            <NSwitch v-model:value="form.allowMessage" />
            <p class="social-cfg__field-hint">{{ t('social.contactConfig.allowMessageHint') }}</p>
          </div>

          <div class="social-cfg__field">
            <label class="social-cfg__label">{{ t('social.contactConfig.publicEmail') }}</label>
            <NInput
              v-model:value="form.publicEmail"
              clearable
              :placeholder="t('social.contactConfig.publicEmailPlaceholder')"
              class="social-cfg__text"
            />
          </div>

          <div class="social-cfg__field">
            <label class="social-cfg__label">{{ t('social.contactConfig.identityTags') }}</label>
            <NSelect
              v-model:value="form.identityTags"
              :options="identityTagOptions"
              multiple
              :placeholder="t('social.contactConfig.identityTagsPlaceholder')"
            />
          </div>

          <div class="social-cfg__field">
            <label class="social-cfg__label">{{ t('social.contactConfig.affiliatedEntity') }}</label>
            <NInput
              v-model:value="form.affiliatedEntity"
              clearable
              :placeholder="t('social.contactConfig.affiliatedEntityPlaceholder')"
              class="social-cfg__text"
            />
          </div>

          <div class="social-cfg__field">
            <label class="social-cfg__label">{{ t('social.contactConfig.relatedExhibitor') }}</label>
            <NSelect
              :value="form.relatedExhibitorId || null"
              :options="exhibitorOptions"
              filterable
              clearable
              :placeholder="t('social.contactConfig.relatedExhibitorPlaceholder')"
              class="social-cfg__text"
              @update:value="(v: string | null) => setRelatedExhibitor(v)"
            />
          </div>

          <!-- 只读派生：名片状态 -->
          <NDescriptions
            label-placement="left"
            bordered
            :column="1"
            size="small"
            :title="t('social.contactConfig.derivedTitle')"
          >
            <NDescriptionsItem :label="t('social.contactConfig.allowContact')">
              <NTag size="small" :type="config.allowContact ? 'success' : 'default'" :bordered="false">
                {{ config.allowContact ? t('social.contactConfig.on') : t('social.contactConfig.off') }}
              </NTag>
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('social.contactConfig.cardStatus')">
              {{ cardStatusLabel(config.cardStatus) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('social.contactConfig.cardVisibilityScope')">
              {{ scopeLabel(config.cardVisibilityScope) }}
            </NDescriptionsItem>
            <NDescriptionsItem :label="t('social.contactConfig.relatedExhibitor')">
              {{ exhibitorName(config.relatedExhibitorId) }}
            </NDescriptionsItem>
          </NDescriptions>

          <NButton type="primary" :loading="saving" :disabled="!canSave()" @click="onSave">
            {{ t('social.contactConfig.save') }}
          </NButton>
        </NSpace>
      </ContentSkeleton>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.social-cfg {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.social-cfg__hint {
  margin: 0;
  color: var(--text-secondary);
  font-size: 13px;
}

.social-cfg__picker {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  max-width: 420px;
}

.social-cfg__user-select {
  width: 100%;
}

.social-cfg__empty {
  padding: var(--space-6) 0;
}

.social-cfg__field {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  align-items: flex-start;
}

.social-cfg__label {
  font-size: 13px;
  color: var(--text-secondary);
}

.social-cfg__field-hint {
  margin: 0;
  color: var(--text-tertiary);
  font-size: 12px;
  line-height: 1.5;
}

.social-cfg__text {
  max-width: 420px;
}
</style>
