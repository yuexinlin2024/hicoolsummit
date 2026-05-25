<!--
  HICOOL 2026 · 发布新产品申请页（US-067）

  原型基线：E:\AI\summit_html_codex\product.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「发布新产品」（非 tab 页，自合作入口页 US-065 navigateTo 进入，保留返回箭头）；
    原型右侧「更多/信息」装饰图标、底部 4 项假底栏 → 均不渲染（同登录/详情口径）。
  - 表单字段（全部必填）：机构名称* / 联系人* / 手机号* / 邮箱* / 职位* /
    活动主题*（100 字计数，矮文本框）/ 活动规模*（横向单选 chips，默认 0-50人）/ 活动描述*（500 字计数）。
  - 底部固定操作栏：取消（ghost）/ 提交（品牌渐变）。

  业务行为（以 PRD/AC 为准）：
  - AC#3 提交带 application_type='product'，经统一合作接口 submitCooperation 提交（US-064），
    业务字段挂 contentPayload；成功后轻提示并返回。复用 useCooperationApply。
  - AC#2 必填项前端校验 + 字段下方 InlineError；手机号 11 位、邮箱格式；【严禁原生弹窗】
    （原型 showToast 校验改内联）；提交结果（成功/网络错误）才走轻量 Toast。
  - 纯表单页豁免三态；表单不预填（1:1 原型 placeholder，不臆造预填）。

  【有意取舍·已决策】活动规模为内联横向单选（1:1 原型 .radio-group-row/.radio-chip 三 chip 等宽），
  选项为静态参考数据落 app/data/cooperation.ts（PRODUCT_SCALE_OPTIONS，非 services/mock，
  同意向展位面积 US-066 口径）。
-->
<script setup lang="ts">
import { reactive } from 'vue'
import { useCooperationApply } from '@/composables/useCooperationApply'
import { isValidEmail, isValidPhone } from '@/utils/validate'
import { PRODUCT_SCALE_OPTIONS, DEFAULT_PRODUCT_SCALE } from '@/data/cooperation'
import { pickText } from '@/utils/lang'

const { t, lang, submitting, toast, apply, cancel } = useCooperationApply()

const THEME_MAX = 100
const DESC_MAX = 500

// 表单字段（1:1 原型字段；活动规模默认选中首项，同原型 .selected）。
const form = reactive({
  orgName: '',
  name: '',
  phone: '',
  email: '',
  position: '',
  theme: '',
  scale: DEFAULT_PRODUCT_SCALE,
  description: '',
})

// 字段内联错误（全部必填；活动规模有默认值理论不空，仍纳入校验以防被清空）。
const errors = reactive({
  orgName: '',
  name: '',
  phone: '',
  email: '',
  position: '',
  theme: '',
  scale: '',
  description: '',
})

// 手机号仅保留数字、限 11 位（1:1 原型）。
function onPhoneInput(): void {
  form.phone = form.phone.replace(/\D/g, '').slice(0, 11)
  if (form.phone) errors.phone = ''
}

function selectScale(value: string): void {
  form.scale = value
  errors.scale = ''
}

/** 校验全部必填项；手机号 11 位、邮箱格式。 */
function validate(): boolean {
  errors.orgName = form.orgName.trim() ? '' : t('cooperationForm.orgNameRequired')
  errors.name = form.name.trim() ? '' : t('cooperationForm.nameRequired')
  if (!form.phone.trim()) errors.phone = t('cooperationForm.phoneRequired')
  else if (!isValidPhone(form.phone)) errors.phone = t('cooperationForm.phoneInvalid')
  else errors.phone = ''
  if (!form.email.trim()) errors.email = t('cooperationForm.emailRequired')
  else if (!isValidEmail(form.email)) errors.email = t('cooperationForm.emailInvalid')
  else errors.email = ''
  errors.position = form.position.trim() ? '' : t('cooperationForm.positionRequired')
  errors.theme = form.theme.trim() ? '' : t('cooperationProduct.themeRequired')
  errors.scale = form.scale ? '' : t('cooperationProduct.scaleRequired')
  errors.description = form.description.trim() ? '' : t('cooperationProduct.descriptionRequired')
  return (
    !errors.orgName &&
    !errors.name &&
    !errors.phone &&
    !errors.email &&
    !errors.position &&
    !errors.theme &&
    !errors.scale &&
    !errors.description
  )
}

function onSubmit(): void {
  if (!validate()) return
  apply('product', {
    orgName: form.orgName.trim(),
    name: form.name.trim(),
    phone: form.phone.trim(),
    email: form.email.trim(),
    position: form.position.trim(),
    theme: form.theme.trim(),
    scale: form.scale,
    description: form.description.trim(),
  })
}
</script>

<template>
  <view class="coop">
    <AppNavBar :title="t('cooperationProduct.navTitle')" />

    <view class="coop__body">
      <!-- 机构名称* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationForm.orgName') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.orgName"
          class="form-input"
          :class="{ 'is-error': errors.orgName }"
          type="text"
          :maxlength="50"
          :placeholder="t('cooperationForm.orgNamePlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.orgName = ''"
        />
        <InlineError :message="errors.orgName" />
      </view>

      <!-- 联系人* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationForm.name') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.name"
          class="form-input"
          :class="{ 'is-error': errors.name }"
          type="text"
          :maxlength="20"
          :placeholder="t('cooperationForm.namePlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.name = ''"
        />
        <InlineError :message="errors.name" />
      </view>

      <!-- 手机号* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationForm.phone') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.phone"
          class="form-input"
          :class="{ 'is-error': errors.phone }"
          type="number"
          :maxlength="11"
          :placeholder="t('cooperationForm.phonePlaceholder')"
          placeholder-class="form-input__ph"
          @input="onPhoneInput"
        />
        <InlineError :message="errors.phone" />
      </view>

      <!-- 邮箱* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationForm.email') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.email"
          class="form-input"
          :class="{ 'is-error': errors.email }"
          type="text"
          :maxlength="60"
          :placeholder="t('cooperationForm.emailPlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.email = ''"
        />
        <InlineError :message="errors.email" />
      </view>

      <!-- 职位* -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationForm.position') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <input
          v-model="form.position"
          class="form-input"
          :class="{ 'is-error': errors.position }"
          type="text"
          :maxlength="30"
          :placeholder="t('cooperationForm.positionPlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.position = ''"
        />
        <InlineError :message="errors.position" />
      </view>

      <!-- 活动主题*（100 字计数，矮文本框） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationProduct.theme') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <textarea
          v-model="form.theme"
          class="form-textarea form-textarea--sm"
          :class="{ 'is-error': errors.theme }"
          :maxlength="THEME_MAX"
          :placeholder="t('cooperationProduct.themePlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.theme = ''"
        />
        <text class="textarea-counter">{{ form.theme.length }} / {{ THEME_MAX }}</text>
        <InlineError :message="errors.theme" />
      </view>

      <!-- 活动规模*（横向单选 chips） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationProduct.scale') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <view class="scale-row">
          <view
            v-for="opt in PRODUCT_SCALE_OPTIONS"
            :key="opt.value"
            class="scale-chip"
            :class="{ 'is-selected': form.scale === opt.value }"
            hover-class="scale-chip--press"
            :hover-stay-time="80"
            @tap="selectScale(opt.value)"
          >
            <text class="scale-chip__text">{{ pickText(opt.label, lang) }}</text>
          </view>
        </view>
        <InlineError :message="errors.scale" />
      </view>

      <!-- 活动描述*（500 字计数） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationProduct.description') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <textarea
          v-model="form.description"
          class="form-textarea"
          :class="{ 'is-error': errors.description }"
          :maxlength="DESC_MAX"
          :placeholder="t('cooperationProduct.descriptionPlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.description = ''"
        />
        <text class="textarea-counter">{{ form.description.length }} / {{ DESC_MAX }}</text>
        <InlineError :message="errors.description" />
      </view>
    </view>

    <!-- 底部固定操作栏 -->
    <view class="coop-bar">
      <view class="coop-bar__btn">
        <AppButton type="ghost" size="lg" block @click="cancel">
          {{ t('cooperationForm.cancel') }}
        </AppButton>
      </view>
      <view class="coop-bar__btn">
        <AppButton type="primary" size="lg" block gradient :loading="submitting" @click="onSubmit">
          {{ t('cooperationForm.submit') }}
        </AppButton>
      </view>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
@import './coop-apply-form.scss';

/* 活动规模横向单选（1:1 原型 .radio-group-row / .radio-chip 三 chip 等宽 flex:1） */
.scale-row {
  display: flex;
  gap: $space-3;
}

.scale-chip {
  flex: 1;
  height: rpx(40);
  display: flex;
  align-items: center;
  justify-content: center;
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
    background: rgba($color-brand-primary, 0.06);

    .scale-chip__text {
      color: $color-brand-primary;
      font-weight: $fw-semibold;
    }
  }

  &__text {
    @include text($fs-body, 1, $fw-medium, $color-text-secondary);
  }
}
</style>
