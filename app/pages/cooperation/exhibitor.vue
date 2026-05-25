<!--
  HICOOL 2026 · 成为峰会展商申请页（US-066）

  原型基线：E:\AI\summit_html_codex\exhibitor.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「成为峰会展商」（非 tab 页，自合作入口页 US-065 navigateTo 进入，
    保留返回箭头）；原型右侧的「更多/信息」装饰图标无功能 → 不渲染（沿用「不臆造无功能控件」口径）；
    原型底部 4 项假底栏不渲染（非 tab 页，同登录/详情口径）。
  - 双 Tab（申请成为展商 / 展商权益）复用 .ptabs（underline，与 activity-detail/exhibitor 一致）；
    切到「展商权益」时隐藏底部操作栏（1:1 原型 formActions.hidden）。
  - 展商权益面板：副标题 + 5 条权益项（标准展位 / 品牌露出 / 观众对接 / 媒体报道 / 活动名额）。
  - 申请表单：联系人* / 手机号* / 邮箱 / 公司名称* / 职位 / 意向展位面积*（单选）/
    业务方向（下拉 → ActionSheet）/ 留言（500 字计数）。
  - 底部固定操作栏：取消（ghost）/ 提交（品牌渐变）。

  业务行为（以 PRD/AC 为准）：
  - AC#3 提交带 application_type='become_exhibitor'，经统一合作接口 submitCooperation 提交
    （US-064；与后台展商审核 US-089/107 约定同一申请来源），其余字段挂 contentPayload。
    成功后轻提示并返回上一页（不强跳，业务规则）。翻 VITE_USE_MOCK=false 即接真后端。
  - AC#2 必填项（联系人 / 手机号 / 公司名称 / 意向展位面积）前端校验 + 字段下方 InlineError；
    手机号校验 11 位数字（/^1\d{10}$/）。【严禁原生弹窗】——原型 showToast 校验改为内联，
    与登录/注册/活动报名页一致；提交结果（成功/网络错误）才走轻量 Toast（瞬时反馈，非表单错误）。

  【有意取舍·已决策】
  ① 业务方向【不裸用 <select>】（uni 原生 select 跨端差）——渲染成「带下拉箭头的边框框」+ ActionSheet
     选择（同活动报名 US-036 身份选择 / 邀请 US-046 选择器口径，布局看原型、交互用既有组件）。
  ② 意向展位面积 / 业务方向 选项为静态参考数据，落 app/data/cooperation.ts（非 services/mock，
     同 invite.ts 口径）。
  ③ 纯表单页（无列表/详情首屏数据加载）→ 豁免骨架/空/错三态（同 register-success/gift-verify 静态页
     口径；三态仅约束「列表/详情首屏」）。表单不预填（原型字段为空带 placeholder，1:1 还原；
     成为展商申请为线索表单，提交人未必为登录账号，不臆造预填）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { submitCooperation } from '@/services/cooperation'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import {
  BOOTH_AREA_OPTIONS,
  BIZ_DIRECTION_OPTIONS,
  DEFAULT_BOOTH_AREA,
  bizDirectionLabel,
} from '@/data/cooperation'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const MESSAGE_MAX = 500

// 当前 Tab：表单 / 权益（默认表单，1:1 原型 panelForm.active）。
const activeTab = ref<'form' | 'benefits'>('form')

// 表单字段（1:1 原型字段，空值带 placeholder）。
const form = reactive({
  name: '',
  phone: '',
  email: '',
  company: '',
  position: '',
  boothArea: DEFAULT_BOOTH_AREA,
  bizDirection: '',
  message: '',
})

// 字段内联错误（仅必填项：联系人 / 手机号 / 公司名称 / 意向展位面积）。
const errors = reactive({
  name: '',
  phone: '',
  company: '',
  boothArea: '',
})

const submitting = ref(false)

// 业务方向选择面板（ActionSheet）。
const sheetVisible = ref(false)
const bizOptions = computed(() =>
  BIZ_DIRECTION_OPTIONS.map((o) => ({ value: o.value, label: pickText(o.label, lang.value) })),
)
const bizDirectionText = computed(() =>
  form.bizDirection ? pickText(bizDirectionLabel(form.bizDirection), lang.value) : '',
)

// 展商权益项（静态 UI 文案 + 语义图标，1:1 原型 5 项）。
const benefits = computed(() => [
  { icon: 'layoutGrid', name: t('cooperationExhibitor.benefits.boothName'), desc: t('cooperationExhibitor.benefits.boothDesc') },
  { icon: 'megaphone', name: t('cooperationExhibitor.benefits.brandName'), desc: t('cooperationExhibitor.benefits.brandDesc') },
  { icon: 'users', name: t('cooperationExhibitor.benefits.audienceName'), desc: t('cooperationExhibitor.benefits.audienceDesc') },
  { icon: 'fileText', name: t('cooperationExhibitor.benefits.mediaName'), desc: t('cooperationExhibitor.benefits.mediaDesc') },
  { icon: 'calendar', name: t('cooperationExhibitor.benefits.quotaName'), desc: t('cooperationExhibitor.benefits.quotaDesc') },
])

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

// 输入即清错（与登录/注册/活动报名页一致）。
function onNameInput(): void {
  if (form.name.trim()) errors.name = ''
}
function onPhoneInput(): void {
  // 仅保留数字、限 11 位（1:1 原型 phone.replace(/\D/g,'').slice(0,11)）。
  form.phone = form.phone.replace(/\D/g, '').slice(0, 11)
  if (form.phone) errors.phone = ''
}
function onCompanyInput(): void {
  if (form.company.trim()) errors.company = ''
}

function selectBooth(value: string): void {
  form.boothArea = value
  errors.boothArea = ''
}

function openBizSheet(): void {
  sheetVisible.value = true
}
function onBizSelect(opt: { value: string | number }): void {
  form.bizDirection = String(opt.value)
}

/** 校验必填项（联系人 / 手机号 / 公司名称 / 意向展位面积）；手机号校验 11 位数字。 */
function validate(): boolean {
  errors.name = form.name.trim() ? '' : t('cooperationExhibitor.nameRequired')
  if (!form.phone.trim()) errors.phone = t('cooperationExhibitor.phoneRequired')
  else if (!/^1\d{10}$/.test(form.phone)) errors.phone = t('cooperationExhibitor.phoneInvalid')
  else errors.phone = ''
  errors.company = form.company.trim() ? '' : t('cooperationExhibitor.companyRequired')
  errors.boothArea = form.boothArea ? '' : t('cooperationExhibitor.boothRequired')
  return !errors.name && !errors.phone && !errors.company && !errors.boothArea
}

/** 提交申请：校验 → submitCooperation（application_type=become_exhibitor）→ 成功提示并返回。 */
async function onSubmit(): Promise<void> {
  if (submitting.value) return
  if (!validate()) {
    // 校验失败若停在权益 Tab（理论不会）切回表单，确保错误可见。
    activeTab.value = 'form'
    return
  }
  submitting.value = true
  try {
    const res = await submitCooperation({
      applicationType: 'become_exhibitor',
      contentPayload: {
        name: form.name.trim(),
        phone: form.phone.trim(),
        email: form.email.trim(),
        company: form.company.trim(),
        position: form.position.trim(),
        boothArea: form.boothArea,
        bizDirection: form.bizDirection,
        message: form.message.trim(),
      },
    })
    if (res.success) {
      showToast(pickText(res.message, lang.value))
      setTimeout(() => {
        uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/index/index' }) })
      }, 900)
    } else {
      showToast(pickText(res.message, lang.value))
    }
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

function onCancel(): void {
  uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/index/index' }) })
}
</script>

<template>
  <view class="exa">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；无功能装饰图标不渲染） -->
    <AppNavBar :title="t('cooperationExhibitor.navTitle')" />

    <!-- 双 Tab（申请 / 权益），underline 复用 .ptabs -->
    <view class="ptabs">
      <view
        class="ptabs__tab"
        :class="{ 'is-active': activeTab === 'form' }"
        hover-class="ptabs__tab--press"
        :hover-stay-time="80"
        @tap="activeTab = 'form'"
      >
        <text class="ptabs__label">{{ t('cooperationExhibitor.tabForm') }}</text>
      </view>
      <view
        class="ptabs__tab"
        :class="{ 'is-active': activeTab === 'benefits' }"
        hover-class="ptabs__tab--press"
        :hover-stay-time="80"
        @tap="activeTab = 'benefits'"
      >
        <text class="ptabs__label">{{ t('cooperationExhibitor.tabBenefits') }}</text>
      </view>
    </view>

    <!-- 展商权益面板 -->
    <view v-show="activeTab === 'benefits'" class="panel">
      <text class="benefits__subtitle">{{ t('cooperationExhibitor.benefitsSubtitle') }}</text>
      <view class="benefit-list">
        <view v-for="(b, i) in benefits" :key="i" class="benefit-item">
          <view class="benefit-item__icon">
            <Icon :name="b.icon" :size="18" />
          </view>
          <view class="benefit-item__text">
            <text class="benefit-item__name">{{ b.name }}</text>
            <text class="benefit-item__desc">{{ b.desc }}</text>
          </view>
        </view>
      </view>
    </view>

    <!-- 申请表单面板 -->
    <view v-show="activeTab === 'form'" class="panel">
      <!-- 联系人* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.name') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.name"
          class="form-input"
          :class="{ 'is-error': errors.name }"
          type="text"
          :maxlength="20"
          :placeholder="t('cooperationExhibitor.namePlaceholder')"
          placeholder-class="form-input__ph"
          @input="onNameInput"
        />
        <InlineError :message="errors.name" />
      </view>

      <!-- 手机号* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.phone') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.phone"
          class="form-input"
          :class="{ 'is-error': errors.phone }"
          type="number"
          :maxlength="11"
          :placeholder="t('cooperationExhibitor.phonePlaceholder')"
          placeholder-class="form-input__ph"
          @input="onPhoneInput"
        />
        <InlineError :message="errors.phone" />
      </view>

      <!-- 邮箱（选填） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.email') }}</text>
        </view>
        <input
          v-model="form.email"
          class="form-input"
          type="text"
          :maxlength="60"
          :placeholder="t('cooperationExhibitor.emailPlaceholder')"
          placeholder-class="form-input__ph"
        />
      </view>

      <!-- 公司名称* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.company') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.company"
          class="form-input"
          :class="{ 'is-error': errors.company }"
          type="text"
          :maxlength="50"
          :placeholder="t('cooperationExhibitor.companyPlaceholder')"
          placeholder-class="form-input__ph"
          @input="onCompanyInput"
        />
        <InlineError :message="errors.company" />
      </view>

      <!-- 职位（选填） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.position') }}</text>
        </view>
        <input
          v-model="form.position"
          class="form-input"
          type="text"
          :maxlength="30"
          :placeholder="t('cooperationExhibitor.positionPlaceholder')"
          placeholder-class="form-input__ph"
        />
      </view>

      <!-- 意向展位面积*（单选） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.boothArea') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <view class="radio-group">
          <view
            v-for="opt in BOOTH_AREA_OPTIONS"
            :key="opt.value"
            class="radio-option"
            :class="{ 'is-selected': form.boothArea === opt.value }"
            hover-class="radio-option--press"
            :hover-stay-time="80"
            @tap="selectBooth(opt.value)"
          >
            <view class="radio-dot"><view class="radio-dot__inner" /></view>
            <text class="radio-text">{{ pickText(opt.label, lang) }}</text>
          </view>
        </view>
        <InlineError :message="errors.boothArea" />
      </view>

      <!-- 业务方向（选填，下拉 → ActionSheet） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.bizDirection') }}</text>
        </view>
        <view
          class="form-input form-select"
          hover-class="form-select--press"
          :hover-stay-time="80"
          @tap="openBizSheet"
        >
          <text class="form-select__value" :class="{ 'is-placeholder': !form.bizDirection }">
            {{ bizDirectionText || t('cooperationExhibitor.bizDirectionPlaceholder') }}
          </text>
          <view class="form-select__arrow">
            <Icon name="arrowDown" :size="16" :color="'#6b7280'" />
          </view>
        </view>
      </view>

      <!-- 留言（选填，500 字计数） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationExhibitor.message') }}</text>
        </view>
        <textarea
          v-model="form.message"
          class="form-textarea"
          :maxlength="MESSAGE_MAX"
          :placeholder="t('cooperationExhibitor.messagePlaceholder')"
          placeholder-class="form-input__ph"
        />
        <text class="textarea-counter">{{ form.message.length }} / {{ MESSAGE_MAX }}</text>
      </view>
    </view>

    <!-- 底部固定操作栏（权益 Tab 隐藏，1:1 原型 formActions.hidden） -->
    <view v-show="activeTab === 'form'" class="exa-bar">
      <view class="exa-bar__btn">
        <AppButton type="ghost" size="lg" block @click="onCancel">
          {{ t('cooperationExhibitor.cancel') }}
        </AppButton>
      </view>
      <view class="exa-bar__btn">
        <AppButton type="primary" size="lg" block gradient :loading="submitting" @click="onSubmit">
          {{ t('cooperationExhibitor.submit') }}
        </AppButton>
      </view>
    </view>

    <!-- 业务方向选择面板 -->
    <ActionSheet
      v-model:visible="sheetVisible"
      :options="bizOptions"
      :title="t('cooperationExhibitor.bizDirectionSheetTitle')"
      @select="onBizSelect"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.exa {
  min-height: 100vh;
  background: $color-surface;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});
}

/* ───────── 顶部双 Tab（underline，复用 activity-detail/exhibitor .ptabs 体例） ───────── */
.ptabs {
  display: flex;
  background: $color-surface;
  border-bottom: $hairline;

  &__tab {
    flex: 1;
    height: rpx(44);
    display: flex;
    align-items: center;
    justify-content: center;
    border-bottom: rpx(3) solid transparent;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }

    &.is-active {
      border-bottom-color: $color-brand-primary;

      .ptabs__label {
        color: $color-brand-primary;
        font-weight: $fw-bold;
      }
    }
  }

  &__label {
    @include text($fs-body, 1, $fw-medium, $color-text-secondary);
  }
}

.panel {
  padding: $space-4 $space-4 0;
}

/* ───────── 展商权益面板 ───────── */
.benefits__subtitle {
  display: block;
  margin-bottom: $space-3;
  text-align: center;
  @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
}

.benefit-list {
  display: flex;
  flex-direction: column;
  gap: $space-3;
}

.benefit-item {
  display: flex;
  align-items: flex-start;
  gap: $space-3;
  padding: rpx(14);
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
  border: $border-width solid $color-divider;

  &__icon {
    flex-shrink: 0;
    width: rpx(36);
    height: rpx(36);
    border-radius: $radius-sm;
    /* 原型权益图标贴片浅紫蓝渐变（一次性装饰，无对应全局 token → 组件内具名常量，沿用 quickNav 取舍） */
    background: linear-gradient(135deg, #ede9fe, #dbeafe);
    color: $color-brand-primary;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__text {
    flex: 1;
    min-width: 0;
  }

  &__name {
    display: block;
    margin-bottom: rpx(2);
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
  }

  &__desc {
    display: block;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }
}

/* ───────── 申请表单 ───────── */
.form-group {
  margin-bottom: $space-5;
}

.form-label {
  display: flex;
  align-items: center;
  gap: rpx(2);
  margin-bottom: $space-2;

  &__text {
    @include text($fs-body, 1, $fw-semibold, $color-text-title);
  }

  &__req {
    @include text($fs-body, 1, $fw-regular, $color-error);
  }
}

.form-input {
  width: 100%;
  box-sizing: border-box;
  height: rpx(46);
  padding: 0 rpx(14);
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard;

  &__ph {
    color: $color-text-tertiary;
  }

  &:focus {
    border-color: $color-brand-primary;
  }

  &.is-error {
    border-color: $color-error;
  }
}

/* 业务方向：原型 select 形态（边框框 + 右侧下拉箭头），点按打开 ActionSheet */
.form-select {
  display: flex;
  align-items: center;
  justify-content: space-between;

  &--press {
    background: $color-bg-subtle;
  }

  &__value {
    flex: 1;
    min-width: 0;
    @include text($fs-body, 1, $fw-regular, $color-text-title);
    @include ellipsis;

    &.is-placeholder {
      color: $color-text-tertiary;
    }
  }

  &__arrow {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    margin-left: $space-2;
  }
}

/* 意向展位面积单选 */
.radio-group {
  display: flex;
  flex-direction: column;
  gap: $space-3;
}

.radio-option {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 rpx(14);
  border: rpx(2) solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  transition: border-color $motion-fast $ease-standard, background $motion-fast $ease-standard,
    transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.98);
  }

  &.is-selected {
    border-color: $color-brand-primary;
    background: rgba($color-brand-primary, 0.04);

    .radio-dot {
      border-color: $color-brand-primary;
    }

    .radio-dot__inner {
      opacity: 1;
    }

    .radio-text {
      color: $color-brand-primary;
      font-weight: $fw-semibold;
    }
  }
}

.radio-dot {
  flex-shrink: 0;
  width: rpx(18);
  height: rpx(18);
  border-radius: $radius-pill;
  border: rpx(2) solid $color-divider;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: border-color $motion-fast $ease-standard;

  &__inner {
    width: rpx(8);
    height: rpx(8);
    border-radius: $radius-pill;
    background: $color-brand-primary;
    opacity: 0;
    transition: opacity $motion-fast $ease-standard;
  }
}

.radio-text {
  @include text($fs-body, 1.4, $fw-medium, $color-text-secondary);
}

/* 留言 */
.form-textarea {
  width: 100%;
  box-sizing: border-box;
  min-height: rpx(100);
  padding: $space-3 rpx(14);
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard;

  &:focus {
    border-color: $color-brand-primary;
  }
}

.textarea-counter {
  display: block;
  margin-top: $space-1;
  text-align: right;
  @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
}

/* ───────── 底部固定操作栏 ───────── */
.exa-bar {
  position: fixed;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: $z-sticky;
  width: 100%;
  max-width: $page-max-width;
  display: flex;
  gap: $space-3;
  padding: $space-3 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-3});
  background: $color-surface;
  border-top: $hairline;
  box-sizing: border-box;

  &__btn {
    flex: 1;
    min-width: 0;
  }
}
</style>
