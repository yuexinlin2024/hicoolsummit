<!--
  HICOOL 2026 · 活动报名表单页（US-036）

  原型基线：E:\AI\summit_html_codex\activity-register.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「活动报名」（非 tab 页，自活动详情进入，保留返回箭头；
    原型右侧无功能的 更多·分享 装饰图标不渲染——同「不臆造无功能控件」口径，与 US-020/035 一致）；
  - 活动信息卡：渐变图标方块 + 活动名 + 「日期 时间 · 地点」（数据驱动，按 ?id= 加载活动信息）；
  - 表单卡片（label 在上、输入在下，逐项发丝线分隔）：姓名* / 手机号* / 身份* / 单位 / 职务 / 邮箱；
  - 协议勾选行：自定义勾选框（默认勾选）+《活动报名须知》《隐私协议》链接；
  - 底部固定「提交报名」渐变按钮。

  业务行为（以 PRD/AC 为准）：
  - AC#2 报名前校验购票：submitSignup → needPurchase=true 提示并跳购票页（US-037 未建则降级提示）；
    success 提示「报名成功！已加入到您的日程」并返回（不强跳成功页，业务规则：register-success.html 仅备用）。
  - AC#3 表单错误一律【页面内 InlineError 提示】，禁用原生弹窗（原型的 showToast 校验改为内联，
    与登录/注册页一致）；提交结果（成功/需购票/网络错误）才走轻量 Toast（瞬时反馈，非表单错误）。

  【有意取舍·已决策】
  ① 身份选择【集合】走 §5.1.2 标准 8 项（getIdentityTags + 既有 IdentitySheet），而非原型 select 的
     「嘉宾/大机构/创业者/媒体/大学」——与资料页 US-020 同口径（身份集合看 PRD、布局交互看原型，
     见 Codebase Patterns）。视觉沿用原型 select 的「带下拉箭头的边框框」形态。
  ② 单位字段【非必填】：AC#1 字段清单「姓名*、手机号*、身份*、单位、职务、邮箱、协议确认*」中
     单位无 * 标记（原型 submitForm 误将其作必填校验）——required 属业务行为，以 AC 为准。
  ③ 手机号沿用原型【脱敏预填】（138****8000），故只做非空校验、不做格式正则（脱敏值含 * 无法过正则；
     真实后端整合时由账号资料回填真值或要求重填，属 mock 外范围）。
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { getActivityDetail, submitSignup } from '@/services/activity'
import { getIdentityTags, getProfile } from '@/services/user'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatTabDay } from '@/utils/scheduleDate'
import type { IdentityTag, IdentityTagCode, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const loading = ref(true)
const loadError = ref(false)
const submitting = ref(false)

// 当前报名的活动 id（onLoad 注入），用于提交。
const activityId = ref('act_1')

// 活动信息卡：活动名 + 「日期 时间 · 地点」。
const activityName = ref('')
const activityMeta = ref('')

// 表单字段（由账号资料预填，可编辑）。
const form = reactive({
  name: '',
  phone: '',
  identity: 'entrepreneur' as IdentityTagCode,
  company: '',
  title: '',
  email: '',
})

// 字段内联错误（仅必填项：姓名 / 手机号 / 身份 / 协议）。
const errors = reactive({
  name: '',
  phone: '',
  identity: '',
  agreement: '',
})

// 协议勾选（默认勾选，与原型一致）。
const agreed = ref(true)

// 身份选择面板。
const identityTags = ref<IdentityTag[]>([])
const sheetVisible = ref(false)
const otherText = ref('')

const identityOptions = computed(() =>
  identityTags.value.map((tag) => ({ value: tag.code, label: pickText(tag.label, lang.value) })),
)
const identityLabel = computed(() => {
  const found = identityTags.value.find((tag) => tag.code === form.identity)
  return found ? pickText(found.label, lang.value) : ''
})

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

/** 加载账号资料（预填）+ 身份字典 + 活动信息（卡片）。 */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    const [profile, tags, detail] = await Promise.all([
      getProfile(),
      getIdentityTags(),
      getActivityDetail(activityId.value),
    ])
    identityTags.value = tags
    form.name = profile.name || ''
    form.phone = profile.mobile || ''
    form.identity = profile.identityTags?.[0] || 'entrepreneur'
    form.company = profile.company || ''
    form.title = profile.title || ''
    form.email = profile.email || ''
    activityName.value = pickText(detail.title, lang.value)
    activityMeta.value = `${formatTabDay(detail.date, lang.value)} ${detail.startTime}-${detail.endTime} · ${pickText(detail.location, lang.value)}`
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
  errors.identity = ''
}

// 输入即清错（与登录/注册页一致）。
function onNameInput(): void {
  if (form.name.trim()) errors.name = ''
}
function onPhoneInput(): void {
  if (form.phone.trim()) errors.phone = ''
}
function toggleAgree(): void {
  agreed.value = !agreed.value
  if (agreed.value) errors.agreement = ''
}

/** 校验必填项（姓名 / 手机号 / 身份 / 协议）；身份始终有默认值，仅防御性校验。 */
function validate(): boolean {
  errors.name = form.name.trim() ? '' : t('activityRegister.nameRequired')
  errors.phone = form.phone.trim() ? '' : t('activityRegister.phoneRequired')
  errors.identity = form.identity ? '' : t('activityRegister.identityRequired')
  errors.agreement = agreed.value ? '' : t('activityRegister.agreementRequired')
  return !errors.name && !errors.phone && !errors.identity && !errors.agreement
}

/** 提交报名：校验 → submitSignup → needPurchase 跳购票页 / success 提示并返回。 */
async function onSubmit(): Promise<void> {
  if (submitting.value || loading.value) return
  if (!validate()) return
  submitting.value = true
  try {
    const res = await submitSignup({
      activityId: activityId.value,
      name: form.name.trim(),
      phone: form.phone.trim(),
      identity: form.identity,
      company: form.company.trim(),
      title: form.title.trim(),
      email: form.email.trim(),
    })
    showToast(pickText(res.message, lang.value))
    if (res.needPurchase) {
      setTimeout(() => navigateToLink('/pages/ticket/ticket', t('schedule.comingSoon')), 900)
      return
    }
    if (res.success) {
      // 已购票直接成功并加入我的日程；不强跳成功页，提示后返回上一页（活动详情）。
      setTimeout(() => {
        uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/index/index' }) })
      }, 900)
    }
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

/** 协议链接：隐私协议跳既有页（US-021）；活动报名须知暂无独立页，优雅降级提示。 */
function openPrivacy(): void {
  navigateToLink('/pages/auth/privacy', t('schedule.comingSoon'))
}
function openNotice(): void {
  showToast(t('schedule.comingSoon'))
}

onLoad((query) => {
  if (query && query.id) activityId.value = query.id
})
onMounted(load)
</script>

<template>
  <view class="reg">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；无功能装饰图标不渲染） -->
    <AppNavBar :title="t('activityRegister.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="reg__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('activityRegister.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 正常 -->
    <template v-else>
      <!-- 活动信息卡 -->
      <view class="act-card">
        <view class="act-card__icon">
          <Icon name="calendar" :size="26" :color="'#ffffff'" />
        </view>
        <view class="act-card__info">
          <text class="act-card__name">{{ activityName }}</text>
          <text class="act-card__meta">{{ activityMeta }}</text>
        </view>
      </view>

      <!-- 表单卡片 -->
      <view class="form-card">
        <!-- 姓名* -->
        <view class="form-field">
          <view class="form-label">
            <text class="form-label__text">{{ t('activityRegister.name') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.name"
            class="form-input"
            :class="{ 'is-error': errors.name }"
            type="text"
            :placeholder="t('activityRegister.namePlaceholder')"
            @input="onNameInput"
          />
          <InlineError :message="errors.name" />
        </view>

        <!-- 手机号* -->
        <view class="form-field">
          <view class="form-label">
            <text class="form-label__text">{{ t('activityRegister.phone') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.phone"
            class="form-input"
            :class="{ 'is-error': errors.phone }"
            type="text"
            :placeholder="t('activityRegister.phonePlaceholder')"
            @input="onPhoneInput"
          />
          <InlineError :message="errors.phone" />
        </view>

        <!-- 身份*（选择框 → IdentitySheet） -->
        <view class="form-field">
          <view class="form-label">
            <text class="form-label__text">{{ t('activityRegister.identity') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <view
            class="form-input form-select"
            :class="{ 'is-error': errors.identity }"
            hover-class="form-select--press"
            :hover-stay-time="80"
            @tap="openIdentitySheet"
          >
            <text class="form-select__value">{{ identityLabel }}</text>
            <view class="form-select__arrow">
              <Icon name="arrowDown" :size="16" :color="'#6b7280'" />
            </view>
          </view>
          <InlineError :message="errors.identity" />
        </view>

        <!-- 单位（选填，见文件头有意取舍②） -->
        <view class="form-field">
          <view class="form-label">
            <text class="form-label__text">{{ t('activityRegister.company') }}</text>
          </view>
          <input
            v-model="form.company"
            class="form-input"
            type="text"
            :placeholder="t('activityRegister.companyPlaceholder')"
          />
        </view>

        <!-- 职务（选填） -->
        <view class="form-field">
          <view class="form-label">
            <text class="form-label__text">{{ t('activityRegister.jobTitle') }}</text>
          </view>
          <input
            v-model="form.title"
            class="form-input"
            type="text"
            :placeholder="t('activityRegister.titlePlaceholder')"
          />
        </view>

        <!-- 邮箱（选填） -->
        <view class="form-field">
          <view class="form-label">
            <text class="form-label__text">{{ t('activityRegister.email') }}</text>
          </view>
          <input
            v-model="form.email"
            class="form-input"
            type="text"
            :placeholder="t('activityRegister.emailPlaceholder')"
          />
        </view>
      </view>

      <!-- 协议勾选行 -->
      <view class="agreement">
        <view class="agreement-row">
          <view
            class="checkbox"
            :class="{ 'is-checked': agreed }"
            hover-class="checkbox--press"
            :hover-stay-time="80"
            @tap="toggleAgree"
          >
            <Icon v-if="agreed" name="check" :size="11" :color="'#ffffff'" />
          </view>
          <view class="agreement-text">
            <text class="agreement-text__plain">{{ t('activityRegister.agreementPrefix') }}</text>
            <text class="agreement-text__link" @tap="openNotice">{{
              t('activityRegister.agreementNotice')
            }}</text>
            <text class="agreement-text__plain">{{ t('activityRegister.agreementAnd') }}</text>
            <text class="agreement-text__link" @tap="openPrivacy">{{
              t('activityRegister.agreementPrivacy')
            }}</text>
          </view>
        </view>
        <view class="agreement-error">
          <InlineError :message="errors.agreement" />
        </view>
      </view>
    </template>

    <!-- 底部固定提交按钮 -->
    <view class="reg-bar">
      <AppButton
        type="primary"
        size="lg"
        block
        gradient
        :loading="submitting"
        :disabled="loading || loadError"
        @click="onSubmit"
      >
        {{ t('activityRegister.submit') }}
      </AppButton>
    </view>

    <!-- 身份选择面板 -->
    <IdentitySheet
      v-model:visible="sheetVisible"
      :model-value="form.identity"
      v-model:other-text="otherText"
      :options="identityOptions"
      :title="t('activityRegister.identitySheetTitle')"
      :other-placeholder="t('activityRegister.identityOtherPlaceholder')"
      @update:model-value="onIdentityChange"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.reg {
  min-height: 100vh;
  background: $color-surface;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-4 $space-4 0;
  }
}

/* ───────────── 活动信息卡 ───────────── */
.act-card {
  display: flex;
  align-items: center;
  gap: $space-3;
  margin: $space-4 $space-4 0;
  padding: $space-3;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
  border: $border-width solid $color-divider;

  &__icon {
    flex-shrink: 0;
    width: rpx(52);
    height: rpx(52);
    border-radius: $radius-md;
    background: $gradient-brand;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__info {
    flex: 1;
    min-width: 0;
  }

  &__name {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-body, $lh-h3, $fw-bold, $color-text-title);
    @include ellipsis-lines(2);
  }

  &__meta {
    display: block;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 表单卡片 ───────────── */
.form-card {
  margin: $space-4 $space-4 0;
  padding: 0 $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
  border: $border-width solid $color-divider;
  overflow: hidden;
}

.form-field {
  padding: $space-3 0;
  border-bottom: $border-width solid $color-divider;

  &:last-child {
    border-bottom: none;
  }
}

.form-label {
  display: flex;
  align-items: center;
  gap: rpx(3);
  margin-bottom: $space-2;

  &__text {
    @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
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
  background: $color-bg-subtle;
  @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard, background $motion-fast $ease-standard;

  &:focus {
    border-color: $color-brand-primary;
    background: $color-surface;
  }

  &.is-error {
    border-color: $color-error;
  }
}

/* 身份选择：原型 select 形态（边框框 + 右侧下拉箭头），点按打开 IdentitySheet */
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

/* ───────────── 协议勾选行 ───────────── */
.agreement {
  margin: $space-3 $space-4 0;
}

.agreement-row {
  display: flex;
  align-items: flex-start;
  gap: $space-2;
}

.checkbox {
  flex-shrink: 0;
  width: rpx(18);
  height: rpx(18);
  margin-top: rpx(2);
  border-radius: $radius-sm;
  border: rpx(2) solid $color-divider;
  background: $color-surface;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background $motion-fast $ease-standard, border-color $motion-fast $ease-standard,
    transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.9);
  }

  &.is-checked {
    border-color: $color-brand-primary;
    background: $color-brand-primary;
  }
}

.agreement-text {
  flex: 1;
  @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);

  &__plain {
    color: $color-text-secondary;
  }

  &__link {
    color: $color-brand-primary;
  }
}

.agreement-error {
  margin-left: calc(#{rpx(18)} + #{$space-2});
}

/* ───────────── 底部固定提交按钮 ───────────── */
.reg-bar {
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
