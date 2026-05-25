<!--
  HICOOL 2026 · 交流意向提交页 / 商务连接（US-054）

  原型基线：E:\AI\summit_html_codex\chat-detail.html（逐区块/控件/状态/文案 1:1 还原）。
  ⚠【非聊天页】这是「交流意向」表单（AC#4：不出现 IM/在线状态/已读未读等语义），对方无需在线即可提交。
  - 顶部品牌渐变标题栏「交流意向」+ 返回（AppNavBar brand；原型右侧 .nav-actions 仅占位无功能 →
    复用 AppNavBar 自带右侧占位居中标题，不渲染装饰图标，同 US-052/053 口径）；非 tab 页不渲染假底栏。
  - 目标对象卡（target-card）：头像 + 「姓名 · 职务」+「公司 · 嘉宾」副行（数据驱动，按 ?targetUserId= / ?to= 加载名片）。
  - 说明条（target-tip）：协助转达/非实时聊天提示（静态 UI 文案 → i18n）。
  - 表单卡（label 在上、bordered 输入在下，组间间距分隔，1:1 原型 .form-card）：
    姓名* / 公司* / 职务 / 邮箱* / 手机号 / 交流目的(select) / 留言内容*（textarea）+ 提交说明 note。
  - 底部固定「提交交流意向」渐变按钮。

  业务行为（以 PRD/AC 为准）：
  - AC#3 提交成功 → Toast「已提交，我们会协助转达」（进后台处理池 submitIntention），稍后返回上一页。
  - 表单错误一律【页面内 InlineError 提示】+ 输入框红边 + 输入清错，禁用原生弹窗（原型仅点击即 toast、无校验，
    本期按全局表单规范补必填校验，与登录/注册/报名页一致）；提交结果（成功/网络错误）才走轻量 Toast。

  【有意取舍·已决策】
  ① 交流目的【选项集合】1:1 原型 select 的 4 项（合作交流/问题请教/约见沟通/其他），落 app/data/intention.ts；
     原型用原生 <select>，本期改用既有 ActionSheet（uni 原生 select 跨端差，同 US-036 身份选择口径）。
  ② IntentionParams.type 由交流目的派生（purposeToType）——原型无独立「类型」选择器，不臆造 UI；
     purpose 落选中稳定值、type 取 cooperation/other（见 data/intention.ts 注释）。
  ③ 表单字段【不预填】（1:1 原型为空 placeholder）；目标对象信息按 query 拉名片展示，不收集对方信息。
  ④ 必填项（*）：姓名 / 公司 / 邮箱 / 留言内容（同原型 .required 标记）；职务/手机号/交流目的非必填。

  状态顺序：加载骨架 / 接口失败可重试 / 正常表单（目标对象缺失则不渲染目标卡，表单仍可用）。
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { getCard, submitIntention } from '@/services/social'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import {
  DEFAULT_PURPOSE,
  PURPOSE_OPTIONS,
  purposeLabel,
  purposeToType,
  type IntentionPurpose,
} from '@/data/intention'
import type { AudienceCard, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const loading = ref(true)
const loadError = ref(false)
const submitting = ref(false)

// 目标对象（交流意向投递对象）：onLoad 注入 targetUserId / to；空则不渲染目标卡。
const targetUserId = ref('')
const target = ref<AudienceCard | null>(null)

// 表单字段（1:1 原型为空 placeholder，不预填）。
const form = reactive({
  name: '',
  company: '',
  title: '',
  email: '',
  mobile: '',
  purpose: DEFAULT_PURPOSE as IntentionPurpose,
  message: '',
})

// 字段内联错误（仅必填项：姓名 / 公司 / 邮箱 / 留言内容）。
const errors = reactive({
  name: '',
  company: '',
  email: '',
  message: '',
})

// 交流目的选择面板。
const purposeSheetVisible = ref(false)
const purposeOptions = computed(() =>
  PURPOSE_OPTIONS.map((o) => ({ value: o.value, label: pickText(o.label, lang.value) })),
)
const purposeText = computed(() => pickText(purposeLabel(form.purpose), lang.value))

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

/** 目标对象姓名行：「姓名 · 职务」。 */
const targetName = computed(() => {
  const c = target.value
  if (!c) return ''
  const title = pickText(c.title, lang.value)
  return title ? `${c.name} · ${title}` : c.name
})
/** 目标对象副行：「公司 · 嘉宾」（嘉宾徽标仅 isGuest 时追加）。 */
const targetRole = computed(() => {
  const c = target.value
  if (!c) return ''
  return [pickText(c.company, lang.value), c.isGuest ? t('chatDetail.guestRole') : '']
    .filter(Boolean)
    .join(' · ')
})

/** 加载目标对象名片（按 targetUserId）。 */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    if (targetUserId.value) {
      target.value = await getCard(targetUserId.value)
    }
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

function openPurposeSheet(): void {
  purposeSheetVisible.value = true
}
function onPurposeSelect(opt: { value: string | number }): void {
  form.purpose = opt.value as IntentionPurpose
}

// 输入即清错（与登录/注册/报名页一致）。
function onNameInput(): void {
  if (form.name.trim()) errors.name = ''
}
function onCompanyInput(): void {
  if (form.company.trim()) errors.company = ''
}
function onEmailInput(): void {
  if (form.email.trim()) errors.email = ''
}
function onMessageInput(): void {
  if (form.message.trim()) errors.message = ''
}

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/** 校验必填项（姓名 / 公司 / 邮箱含格式 / 留言内容）。 */
function validate(): boolean {
  errors.name = form.name.trim() ? '' : t('chatDetail.nameRequired')
  errors.company = form.company.trim() ? '' : t('chatDetail.companyRequired')
  const email = form.email.trim()
  if (!email) errors.email = t('chatDetail.emailRequired')
  else if (!EMAIL_RE.test(email)) errors.email = t('chatDetail.emailInvalid')
  else errors.email = ''
  errors.message = form.message.trim() ? '' : t('chatDetail.messageRequired')
  return !errors.name && !errors.company && !errors.email && !errors.message
}

/** 提交交流意向：校验 → submitIntention（进后台处理池）→ 成功提示并返回。 */
async function onSubmit(): Promise<void> {
  if (submitting.value || loading.value) return
  if (!validate()) return
  submitting.value = true
  try {
    const res = await submitIntention({
      targetUserId: targetUserId.value,
      type: purposeToType(form.purpose),
      name: form.name.trim(),
      company: form.company.trim(),
      title: form.title.trim(),
      email: form.email.trim(),
      mobile: form.mobile.trim(),
      message: form.message.trim(),
      purpose: form.purpose,
    })
    if (res.success) {
      showToast(t('chatDetail.submitSuccess'))
      setTimeout(() => {
        uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/index/index' }) })
      }, 1200)
    }
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

onLoad((query) => {
  // 上游页面参数名不一：卡片页用 targetUserId、活动详情用 to，二者都兼容。
  targetUserId.value = query?.targetUserId || query?.to || ''
})
onMounted(load)
</script>

<template>
  <view class="ci">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；无功能装饰图标不渲染） -->
    <AppNavBar :title="t('chatDetail.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="ci__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="4" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('chatDetail.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 正常 -->
    <template v-else>
      <!-- 目标对象卡 -->
      <view v-if="target" class="target-card">
        <view class="target-card__avatar">
          <Avatar :src="target.avatar" :name="target.name" :size="44" />
        </view>
        <view class="target-card__info">
          <text class="target-card__name">{{ targetName }}</text>
          <text v-if="targetRole" class="target-card__role">{{ targetRole }}</text>
        </view>
      </view>

      <!-- 说明条 -->
      <view class="ci__tip">{{ t('chatDetail.tip') }}</view>

      <!-- 表单卡 -->
      <view class="form-card">
        <!-- 姓名* -->
        <view class="form-group">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.name') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.name"
            class="form-input"
            :class="{ 'is-error': errors.name }"
            type="text"
            :placeholder="t('chatDetail.namePlaceholder')"
            @input="onNameInput"
          />
          <InlineError :message="errors.name" />
        </view>

        <!-- 公司* -->
        <view class="form-group">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.company') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.company"
            class="form-input"
            :class="{ 'is-error': errors.company }"
            type="text"
            :placeholder="t('chatDetail.companyPlaceholder')"
            @input="onCompanyInput"
          />
          <InlineError :message="errors.company" />
        </view>

        <!-- 职务（选填） -->
        <view class="form-group">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.jobTitle') }}</text>
          </view>
          <input
            v-model="form.title"
            class="form-input"
            type="text"
            :placeholder="t('chatDetail.titlePlaceholder')"
          />
        </view>

        <!-- 邮箱* -->
        <view class="form-group">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.email') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.email"
            class="form-input"
            :class="{ 'is-error': errors.email }"
            type="text"
            :placeholder="t('chatDetail.emailPlaceholder')"
            @input="onEmailInput"
          />
          <InlineError :message="errors.email" />
        </view>

        <!-- 手机号（选填） -->
        <view class="form-group">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.phone') }}</text>
          </view>
          <input
            v-model="form.mobile"
            class="form-input"
            type="number"
            :placeholder="t('chatDetail.phonePlaceholder')"
          />
        </view>

        <!-- 交流目的（选填，select → ActionSheet） -->
        <view class="form-group">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.purpose') }}</text>
          </view>
          <view
            class="form-input form-select"
            hover-class="form-select--press"
            :hover-stay-time="80"
            @tap="openPurposeSheet"
          >
            <text class="form-select__value">{{ purposeText }}</text>
            <view class="form-select__arrow">
              <Icon name="arrowDown" :size="16" :color="'#6b7280'" />
            </view>
          </view>
        </view>

        <!-- 留言内容* + 提交说明 -->
        <view class="form-group form-group--last">
          <view class="form-label">
            <text class="form-label__text">{{ t('chatDetail.message') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <textarea
            v-model="form.message"
            class="form-textarea"
            :class="{ 'is-error': errors.message }"
            :placeholder="t('chatDetail.messagePlaceholder')"
            :maxlength="-1"
            @input="onMessageInput"
          />
          <InlineError :message="errors.message" />
          <text class="form-note">{{ t('chatDetail.messageNote') }}</text>
        </view>
      </view>
    </template>

    <!-- 底部固定提交按钮 -->
    <view class="ci-bar">
      <AppButton
        type="primary"
        size="lg"
        block
        gradient
        :loading="submitting"
        :disabled="loading || loadError"
        @click="onSubmit"
      >
        {{ t('chatDetail.submit') }}
      </AppButton>
    </view>

    <!-- 交流目的选择面板 -->
    <ActionSheet
      v-model:visible="purposeSheetVisible"
      :options="purposeOptions"
      :title="t('chatDetail.purposeSheetTitle')"
      @select="onPurposeSelect"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.ci {
  min-height: 100vh;
  background: $color-bg-page;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-4 $space-4 0;
  }

  /* ───────────── 说明条 ───────────── */
  &__tip {
    margin: $space-3 $space-4 0;
    padding: $space-3 $space-4;
    border-radius: $radius-md;
    background: $color-surface;
    box-shadow: $elev-1;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 目标对象卡 ───────────── */
.target-card {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 $space-4;
  background: $color-surface;
  border-bottom: $hairline;

  &__avatar {
    flex-shrink: 0;
    display: inline-flex;
  }

  &__info {
    flex: 1;
    min-width: 0;
  }

  &__name {
    display: block;
    margin-bottom: rpx(2);
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
    @include ellipsis;
  }

  &__role {
    display: block;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
    @include ellipsis;
  }
}

/* ───────────── 表单卡 ───────────── */
.form-card {
  margin: $space-3 $space-4 0;
  padding: $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
}

.form-group {
  margin-bottom: $space-4;

  &--last {
    margin-bottom: 0;
  }
}

.form-label {
  display: flex;
  align-items: center;
  gap: rpx(3);
  margin-bottom: $space-2;

  &__text {
    @include text($fs-caption, 1, $fw-semibold, $color-text-title);
  }

  &__req {
    @include text($fs-caption, 1, $fw-regular, $color-error);
  }
}

.form-input {
  width: 100%;
  box-sizing: border-box;
  height: rpx(44);
  padding: 0 $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard;

  &:focus {
    border-color: $color-brand-primary;
  }

  &.is-error {
    border-color: $color-error;
  }
}

/* 留言内容多行输入 */
.form-textarea {
  width: 100%;
  box-sizing: border-box;
  min-height: rpx(120);
  padding: $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  @include text($fs-body, 1.7, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard;

  &.is-error {
    border-color: $color-error;
  }
}

/* 交流目的：原型 select 形态（边框框 + 右侧下拉箭头），点按打开 ActionSheet */
.form-select {
  display: flex;
  align-items: center;
  justify-content: space-between;

  &--press {
    background: $color-bg-page;
  }

  &__value {
    flex: 1;
    min-width: 0;
    @include text($fs-body, 1, $fw-regular, $color-text-title);
    @include ellipsis;
  }

  &__arrow {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    margin-left: $space-2;
  }
}

.form-note {
  display: block;
  margin-top: $space-2;
  @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
}

/* ───────────── 底部固定提交按钮 ───────────── */
.ci-bar {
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
