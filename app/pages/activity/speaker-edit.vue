<!--
  HICOOL 2026 · 新增/编辑嘉宾页（移动，US-078）

  原型基线：E:\AI\summit_html_codex\speaker-edit.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏（自 嘉宾列表 US-078 navigateTo 进入 → AppNavBar 默认 showBack）；标题随模式切「新增嘉宾 / 编辑嘉宾」。
    原型 .sub-header（取消｜新增嘉宾｜保存）仅有样式【未在 body 渲染】→ 不渲染（同 US-077 btn-cancel 仅 CSS 未渲染口径）。
  - 头像上传：渐变圆 + 占位「+」/ 已传图 + 右下「+」按钮 + 「上传头像」链接（uni.chooseImage 端适配；真实上传走 US-100）。
  - 基本信息卡：姓名* / 单位* / 职务* / 手机 / 邮箱（label 左 + 内联无边框输入 + 逐行发丝线，1:1 原型 .form-card/.form-row）。
  - 演讲信息卡：演讲主题 / 嘉宾简介（textarea，maxlength 200 + 字数统计）。
  - 排序权重卡：排序权重（数字输入）+ 提示「数字越小越靠前」。
  - 底部固定操作栏：仅一枚「保存」（原型 body 仅渲染 btn-save）。

  业务行为（以 PRD/AC 为准）：
  - 新增：getEditableSpeaker 不调用（空表单直渲），createSpeaker(activityId, input)；编辑：getEditableSpeaker(id) 回填，updateSpeaker(id, input)。
  - 校验（1:1 原型 saveSpeaker）：姓名/单位/职务必填；另补防御性「邮箱有值须格式正确」。原型 showToast 校验改为
    页面内 InlineError + 行底红边 + @input 清错（严禁原生弹窗，同 US-018/036/063/077）；提交结果（成功/网络错误）才走轻量 Toast。
  - 单语输入 → 落库 LangText：姓名/单位/职务/演讲主题/简介仅单输入框（原型如此），入参用 string，服务端/mock 包装 {zh,en}（同 US-063/077）。
  - 保存成功后 setTimeout(navigateBack, 800)（1:1 原型 800ms 后返回列表；agent-browser 直开页无栈→navigateBack 不跳属正常）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { createSpeaker, getEditableSpeaker, updateSpeaker } from '@/services/activity'
import { ApiError } from '@/utils/request'
import { isValidEmail } from '@/utils/validate'
import type { SpeakerEditInput } from '@/types'

const { t } = useI18n()

const mode = ref<'new' | 'edit'>('new')
const editId = ref('')
const activityId = ref('')
const loading = ref(false)
const loadError = ref(false)
const submitting = ref(false)

const BIO_MAX = 200

/** 头像渐变（原型 .avatar-circle 固定渐变；无全局 token → 组件内具名常量，沿用 quickNav 取舍）。 */
const AVATAR_GRADIENT = 'linear-gradient(135deg,#4f46e5,#7c3aed)'

/** 表单字段（单语输入，提交时由服务端/mock 包装多语言）。排序权重以字符串承载，提交解析。 */
const form = reactive({
  avatar: '',
  name: '',
  company: '',
  title: '',
  phone: '',
  email: '',
  topic: '',
  bio: '',
  weight: '',
})

// 字段内联错误（必填 + 邮箱格式）。
const errors = reactive({ name: '', company: '', title: '', email: '' })

const navTitle = computed(() =>
  mode.value === 'edit' ? t('speakerEdit.navTitleEdit') : t('speakerEdit.navTitleNew'),
)
const bioCount = computed(() => form.bio.length)

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

/** 编辑回填（仅 edit 模式）。 */
async function load(id: string): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    const s = await getEditableSpeaker(id)
    form.avatar = s.avatar || ''
    form.name = s.name.zh || ''
    form.company = s.company.zh || ''
    form.title = s.title.zh || ''
    form.phone = s.phone || ''
    form.email = s.email || ''
    form.topic = s.topic?.zh || ''
    form.bio = s.bio?.zh || ''
    form.weight = String(s.sortWeight ?? '')
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

// ── 头像上传（uni.chooseImage 端适配；真实上传走 US-100，此处先回填临时路径）──
function onChooseAvatar(): void {
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: (res) => {
      const paths = (res.tempFilePaths as string[]) || []
      if (paths.length) form.avatar = paths[0]
    },
    fail: () => {
      /* 用户取消不提示 */
    },
  })
}

// ── 输入清错 / 数值过滤 ──
function onNameInput(): void {
  if (form.name.trim()) errors.name = ''
}
function onCompanyInput(): void {
  if (form.company.trim()) errors.company = ''
}
function onTitleInput(): void {
  if (form.title.trim()) errors.title = ''
}
function onEmailInput(): void {
  errors.email = ''
}
/** 手机号仅留数字、限 11 位（同 cooperation 表单口径；选填不校验格式）。 */
function onPhoneInput(): void {
  form.phone = form.phone.replace(/\D/g, '').slice(0, 11)
}
/** 排序权重仅留数字。 */
function onWeightInput(): void {
  form.weight = form.weight.replace(/\D/g, '').slice(0, 5)
}

/** 校验：姓名/单位/职务必填（1:1 原型）+ 邮箱有值须格式正确（防御性）。 */
function validate(): boolean {
  errors.name = form.name.trim() ? '' : t('speakerEdit.nameRequired')
  errors.company = form.company.trim() ? '' : t('speakerEdit.companyRequired')
  errors.title = form.title.trim() ? '' : t('speakerEdit.titleRequired')
  errors.email = !form.email.trim() || isValidEmail(form.email) ? '' : t('speakerEdit.emailInvalid')
  return !errors.name && !errors.company && !errors.title && !errors.email
}

/** 提交：校验 → 新增/编辑 → 成功提示后返回列表。 */
async function onSubmit(): Promise<void> {
  if (submitting.value || loading.value) return
  if (!validate()) return
  submitting.value = true
  try {
    const input: SpeakerEditInput = {
      avatar: form.avatar || undefined,
      name: form.name.trim(),
      company: form.company.trim(),
      title: form.title.trim(),
      phone: form.phone.trim() || undefined,
      email: form.email.trim() || undefined,
      topic: form.topic.trim() || undefined,
      bio: form.bio.trim() || undefined,
      sortWeight: form.weight ? Number(form.weight) : 0,
    }
    if (mode.value === 'edit') {
      await updateSpeaker(editId.value, input)
    } else {
      await createSpeaker(activityId.value, input)
    }
    showToast(t('speakerEdit.saved'))
    setTimeout(goBack, 800)
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

/** 返回嘉宾列表（navigateBack 兜底 redirectTo）。 */
function goBack(): void {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/activity/speaker-list' }),
  })
}

onLoad((query) => {
  if (query?.activityId) activityId.value = query.activityId
  if (query?.id) {
    mode.value = 'edit'
    editId.value = query.id
    load(query.id)
  }
})
</script>

<template>
  <view class="spe">
    <AppNavBar :title="navTitle" />

    <!-- 编辑回填加载骨架 -->
    <view v-if="loading" class="spe__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="5" />
    </view>

    <!-- 编辑回填失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('speakerEdit.loadError')"
      :retry-text="t('common.retry')"
      @retry="load(editId)"
    />

    <template v-else>
      <!-- 头像上传（原型 .avatar-section） -->
      <view class="avatar-section">
        <view class="avatar-wrap">
          <view class="avatar-circle" :style="{ background: AVATAR_GRADIENT }">
            <image
              v-if="form.avatar"
              class="avatar-circle__img"
              :src="form.avatar"
              mode="aspectFill"
              :lazy-load="true"
            />
            <text v-else class="avatar-circle__ph">+</text>
          </view>
          <view
            class="avatar-add"
            hover-class="avatar-add--press"
            :hover-stay-time="80"
            @tap="onChooseAvatar"
          >
            <Icon name="add" :size="12" color="#ffffff" />
          </view>
        </view>
        <text
          class="avatar-link"
          hover-class="avatar-link--press"
          :hover-stay-time="80"
          @tap="onChooseAvatar"
        >
          {{ t('speakerEdit.uploadAvatar') }}
        </text>
      </view>

      <!-- 基本信息卡 -->
      <view class="form-card">
        <view class="form-row" :class="{ 'is-error': errors.name }">
          <text class="form-label">{{ t('speakerEdit.name') }}<text class="form-label__req">*</text></text>
          <view class="form-row__main">
            <input
              v-model="form.name"
              class="form-input"
              type="text"
              :maxlength="30"
              :placeholder="t('speakerEdit.namePlaceholder')"
              placeholder-class="form-input__ph"
              @input="onNameInput"
            />
            <InlineError :message="errors.name" />
          </view>
        </view>

        <view class="form-row" :class="{ 'is-error': errors.company }">
          <text class="form-label">{{ t('speakerEdit.company') }}<text class="form-label__req">*</text></text>
          <view class="form-row__main">
            <input
              v-model="form.company"
              class="form-input"
              type="text"
              :maxlength="40"
              :placeholder="t('speakerEdit.companyPlaceholder')"
              placeholder-class="form-input__ph"
              @input="onCompanyInput"
            />
            <InlineError :message="errors.company" />
          </view>
        </view>

        <view class="form-row" :class="{ 'is-error': errors.title }">
          <text class="form-label">{{ t('speakerEdit.title') }}<text class="form-label__req">*</text></text>
          <view class="form-row__main">
            <input
              v-model="form.title"
              class="form-input"
              type="text"
              :maxlength="30"
              :placeholder="t('speakerEdit.titlePlaceholder')"
              placeholder-class="form-input__ph"
              @input="onTitleInput"
            />
            <InlineError :message="errors.title" />
          </view>
        </view>

        <view class="form-row">
          <text class="form-label">{{ t('speakerEdit.phone') }}</text>
          <input
            v-model="form.phone"
            class="form-input"
            type="number"
            :placeholder="t('speakerEdit.phonePlaceholder')"
            placeholder-class="form-input__ph"
            @input="onPhoneInput"
          />
        </view>

        <view class="form-row" :class="{ 'is-error': errors.email }">
          <text class="form-label">{{ t('speakerEdit.email') }}</text>
          <view class="form-row__main">
            <input
              v-model="form.email"
              class="form-input"
              type="text"
              :maxlength="60"
              :placeholder="t('speakerEdit.emailPlaceholder')"
              placeholder-class="form-input__ph"
              @input="onEmailInput"
            />
            <InlineError :message="errors.email" />
          </view>
        </view>
      </view>

      <!-- 演讲信息卡 -->
      <view class="form-card">
        <view class="form-row">
          <text class="form-label">{{ t('speakerEdit.topic') }}</text>
          <input
            v-model="form.topic"
            class="form-input"
            type="text"
            :maxlength="60"
            :placeholder="t('speakerEdit.topicPlaceholder')"
            placeholder-class="form-input__ph"
          />
        </view>
        <view class="form-row form-row--top">
          <text class="form-label">{{ t('speakerEdit.bio') }}</text>
          <textarea
            v-model="form.bio"
            class="form-textarea"
            :maxlength="BIO_MAX"
            :placeholder="t('speakerEdit.bioPlaceholder')"
            placeholder-class="form-input__ph"
          />
          <text class="char-count">{{ bioCount }}/{{ BIO_MAX }}</text>
        </view>
      </view>

      <!-- 排序权重卡 -->
      <view class="form-card">
        <view class="form-row">
          <text class="form-label">{{ t('speakerEdit.weight') }}</text>
          <input
            v-model="form.weight"
            class="form-input form-input--weight"
            type="number"
            :placeholder="t('speakerEdit.weightPlaceholder')"
            placeholder-class="form-input__ph"
            @input="onWeightInput"
          />
        </view>
        <text class="form-hint">{{ t('speakerEdit.weightHint') }}</text>
      </view>
    </template>

    <!-- 底部固定操作栏：仅「保存」（原型 body 仅渲染 btn-save） -->
    <view class="spe-bar">
      <AppButton
        type="primary"
        size="lg"
        block
        gradient
        :loading="submitting"
        :disabled="loading || loadError"
        @click="onSubmit"
      >
        {{ t('speakerEdit.save') }}
      </AppButton>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.spe {
  min-height: 100vh;
  background: $color-bg-page;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-4 $space-4 0;
  }
}

/* ───────── 头像上传（原型 .avatar-section） ───────── */
.avatar-section {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: $space-6 $space-4 $space-5;
  background: $color-surface;
  margin-bottom: $space-3;
}

.avatar-wrap {
  position: relative;
  width: rpx(80);
  height: rpx(80);
  margin-bottom: $space-2;
}

.avatar-circle {
  width: rpx(80);
  height: rpx(80);
  border-radius: 50%;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;

  &__img {
    width: 100%;
    height: 100%;
  }

  &__ph {
    @include text($fs-display, 1, $fw-regular, rgba(255, 255, 255, 0.6));
  }
}

.avatar-add {
  position: absolute;
  right: 0;
  bottom: 0;
  width: rpx(24);
  height: rpx(24);
  border-radius: 50%;
  background: $color-brand-primary;
  border: rpx(2) solid $color-surface;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.8;
  }
}

.avatar-link {
  @include text($fs-caption, 1.4, $fw-regular, $color-brand-primary);
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.6;
  }
}

/* ───────── 表单卡片（原型 .form-card / .form-row：label 左 + 内联无边框输入 + 逐行发丝线） ───────── */
.form-card {
  margin: 0 $space-4 $space-3;
  border-radius: $radius-md;
  background: $color-surface;
  overflow: hidden;
}

.form-row {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-4;
  border-bottom: $hairline;
  transition: border-color $motion-fast $ease-standard;

  &:last-child {
    border-bottom: none;
  }

  /* 简介行：label 与多行输入顶对齐 */
  &--top {
    align-items: flex-start;
  }

  /* 错误：行底发丝线转红（borderless 内联输入的「红边」表达，同 InlineError 双指示） */
  &.is-error {
    border-bottom-color: $color-error;
  }

  /* 含错误信息的字段：输入与 InlineError 竖排 */
  &__main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: rpx(4);
  }
}

.form-label {
  flex-shrink: 0;
  min-width: rpx(64);
  @include text($fs-body, 1.5, $fw-medium, $color-text-title);

  &__req {
    margin-left: rpx(2);
    color: $color-error;
  }
}

.form-input {
  flex: 1;
  width: 100%;
  border: none;
  background: none;
  padding: 0;
  @include text($fs-body, 1.5, $fw-regular, $color-text-title);

  &__ph {
    color: $color-text-tertiary;
  }

  /* 排序权重：窄输入 */
  &--weight {
    flex: none;
    max-width: rpx(100);
  }
}

.form-textarea {
  flex: 1;
  width: 100%;
  min-height: rpx(72);
  border: none;
  background: none;
  padding: 0;
  @include text($fs-body, 1.6, $fw-regular, $color-text-title);
}

.char-count {
  align-self: flex-end;
  flex-shrink: 0;
  @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
}

/* 排序权重提示（原型 .form-hint） */
.form-hint {
  display: block;
  padding: 0 $space-4 $space-3;
  @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
}

/* ───────── 底部固定操作栏（原型 .bottom-bar：仅保存） ───────── */
.spe-bar {
  position: fixed;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: $z-sticky;
  width: 100%;
  max-width: $page-max-width;
  padding: $space-3 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-3});
  background: $color-surface;
  border-top: $hairline;
  box-sizing: border-box;
}
</style>
