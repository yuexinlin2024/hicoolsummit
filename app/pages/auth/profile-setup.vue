<!--
  HICOOL 2026 · 完善资料页 —— US-020
  1:1 还原 E:\AI\summit_html_codex\profile-setup.html。
  头像上传（uni.chooseImage 端适配）；身份选择走 IdentitySheet（创业者/投资机构/政府/大企业/媒体/高校/观众/其他，
  仅作展示标签不决定权限）；姓名/公司/职务输入；底部「保存」+「跳过」，均进首页（AC：允许跳过进首页）。
  数据：getProfile 读取 + getIdentityTags 字典 + updateProfile 提交（VITE_USE_MOCK 下命中 mock，翻 false 接真后端）。
  说明：原型顶栏右侧两枚装饰图标（三点/信息圈）无任何功能，按既有 AppNavBar 形态与「不臆造无功能控件」口径不渲染（同假底栏处置）。
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getIdentityTags, getProfile, updateProfile } from '@/services/user'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { IdentityTag, IdentityTagCode, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const loading = ref(true)
const loadError = ref(false)
const saving = ref(false)

const form = reactive({
  avatar: '',
  identity: 'entrepreneur' as IdentityTagCode,
  name: '',
  company: '',
  title: '',
})
const otherText = ref('')

const identityTags = ref<IdentityTag[]>([])
const sheetVisible = ref(false)

const identityOptions = computed(() =>
  identityTags.value.map((tag) => ({ value: tag.code, label: pickText(tag.label, lang.value) })),
)
const identityLabel = computed(() => {
  const found = identityTags.value.find((tag) => tag.code === form.identity)
  return found ? pickText(found.label, lang.value) : ''
})

const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    const [profile, tags] = await Promise.all([getProfile(), getIdentityTags()])
    identityTags.value = tags
    form.avatar = profile.avatar || ''
    form.name = profile.name || ''
    form.company = profile.company || ''
    form.title = profile.title || ''
    form.identity = profile.identityTags?.[0] || 'entrepreneur'
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

function openIdentitySheet(): void {
  sheetVisible.value = true
}
function onIdentityChange(value: string): void {
  form.identity = value as IdentityTagCode
}

/** 头像上传：选图后本地预览；真实上传走 US-100，此处先回填临时路径。 */
function onChooseAvatar(): void {
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: (res) => {
      const paths = (res.tempFilePaths as string[]) || []
      if (paths.length) form.avatar = paths[0]
    },
    fail: () => {
      /* 用户取消选择不提示 */
    },
  })
}

async function onSave(): Promise<void> {
  if (saving.value || loading.value) return
  saving.value = true
  try {
    await updateProfile({
      avatar: form.avatar,
      name: form.name.trim(),
      company: form.company.trim(),
      title: form.title.trim(),
      identityTags: [form.identity],
    })
    goHome()
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    saving.value = false
  }
}

function onSkip(): void {
  goHome()
}

/** 保存/跳过均进首页（switchTab 会清掉 auth 等非 tab 页栈）。 */
function goHome(): void {
  uni.switchTab({ url: '/pages/index/index' })
}

onMounted(load)
</script>

<template>
  <view class="setup">
    <AppNavBar :title="t('profile.navTitle')" />

    <view class="setup__intro">
      <text class="setup__intro-title">{{ t('profile.introTitle') }}</text>
      <text class="setup__intro-desc">{{ t('profile.introDesc') }}</text>
    </view>

    <!-- 加载骨架 -->
    <view v-if="loading" class="setup__card">
      <Skeleton :rows="2" :count="5" avatar />
    </view>

    <!-- 加载失败可重试 -->
    <ErrorState v-else-if="loadError" :text="t('profile.loadFailed')" @retry="load" />

    <!-- 资料卡片 -->
    <view v-else class="setup__card">
      <!-- 头像行 -->
      <view
        class="setup-row"
        hover-class="setup-row--active"
        :hover-stay-time="80"
        @tap="onChooseAvatar"
      >
        <text class="setup-row__label">{{ t('profile.avatar') }}</text>
        <view class="setup-row__right">
          <Avatar v-if="form.avatar" :src="form.avatar" :name="form.name" :size="36" />
          <view v-else class="setup-row__avatar-ph">
            <Icon name="image" :size="26" color="#9ca3af" />
          </view>
          <Icon name="arrowRight" :size="16" color="#d1d5db" />
        </view>
      </view>

      <!-- 身份行 -->
      <view
        class="setup-row"
        hover-class="setup-row--active"
        :hover-stay-time="80"
        @tap="openIdentitySheet"
      >
        <text class="setup-row__label">{{ t('profile.identity') }}</text>
        <view class="setup-row__right">
          <text class="setup-row__value">{{ identityLabel }}</text>
          <Icon name="arrowRight" :size="16" color="#d1d5db" />
        </view>
      </view>

      <!-- 姓名行 -->
      <view class="setup-row">
        <text class="setup-row__label">{{ t('profile.name') }}</text>
        <view class="setup-row__right setup-row__right--fill">
          <input
            v-model="form.name"
            class="setup-row__input"
            type="text"
            :placeholder="t('profile.namePlaceholder')"
          />
        </view>
      </view>

      <!-- 公司行 -->
      <view class="setup-row">
        <text class="setup-row__label">{{ t('profile.company') }}</text>
        <view class="setup-row__right setup-row__right--fill">
          <input
            v-model="form.company"
            class="setup-row__input"
            type="text"
            :placeholder="t('profile.companyPlaceholder')"
          />
        </view>
      </view>

      <!-- 职务行 -->
      <view class="setup-row">
        <text class="setup-row__label">{{ t('profile.title') }}</text>
        <view class="setup-row__right setup-row__right--fill">
          <input
            v-model="form.title"
            class="setup-row__input"
            type="text"
            :placeholder="t('profile.titlePlaceholder')"
          />
        </view>
      </view>
    </view>

    <!-- 底部按钮区（固定） -->
    <view class="setup-bar">
      <view class="setup-bar__item">
        <AppButton
          type="primary"
          size="lg"
          block
          gradient
          :loading="saving"
          :disabled="loading || loadError"
          @click="onSave"
        >
          {{ t('profile.save') }}
        </AppButton>
      </view>
      <view class="setup-bar__item">
        <AppButton type="ghost" size="lg" block @click="onSkip">
          {{ t('profile.skip') }}
        </AppButton>
      </view>
    </view>

    <!-- 身份选择面板 -->
    <IdentitySheet
      v-model:visible="sheetVisible"
      :model-value="form.identity"
      v-model:other-text="otherText"
      :options="identityOptions"
      :title="t('profile.identitySheetTitle')"
      :other-placeholder="t('profile.identityOtherPlaceholder')"
      @update:model-value="onIdentityChange"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.setup {
  min-height: 100vh;
  background: $color-surface;
  // 给固定底栏留出空间（按钮 48 + 上下内边距 + 安全区）
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(120)});

  &__intro {
    padding: $space-5 $space-4 $space-2;
  }

  &__intro-title {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-h2, $lh-h2, $fw-bold, $color-text-title);
  }

  &__intro-desc {
    display: block;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);
  }

  &__card {
    margin: $space-3 $space-4;
    border: $border-width solid $color-divider;
    border-radius: $radius-md;
    overflow: hidden;
    background: $color-surface;
    box-shadow: $elev-1;
  }
}

.setup-row {
  display: flex;
  align-items: center;
  min-height: rpx(56);
  padding: $space-3 $space-4;
  border-bottom: $border-width solid $color-divider;
  background: $color-surface;

  &:last-child {
    border-bottom: none;
  }

  &--active {
    background: $color-bg-subtle;
  }

  &__label {
    flex-shrink: 0;
    @include text($fs-h3, $lh-h3, $fw-semibold, $color-text-title);
    white-space: nowrap;
  }

  &__right {
    display: flex;
    align-items: center;
    gap: $space-2;
    margin-left: auto;

    &--fill {
      flex: 1;
      min-width: 0;
      margin-left: $space-4;
      justify-content: flex-end;
    }
  }

  &__value {
    @include text($fs-h3, $lh-h3, $fw-regular, $color-text-secondary);
  }

  &__avatar-ph {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__input {
    width: 100%;
    text-align: right;
    @include text($fs-h3, $lh-h3, $fw-regular, $color-text-title);
  }
}

.setup-bar {
  position: fixed;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: $z-sticky;
  display: flex;
  gap: $space-3;
  width: 100%;
  max-width: $page-max-width;
  padding: $space-3 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-3});
  background: $color-surface;
  border-top: $hairline;
  box-sizing: border-box;

  &__item {
    flex: 1;
  }
}
</style>
