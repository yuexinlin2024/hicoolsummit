<!--
  HICOOL 2026 · 成为合作伙伴（赞助商）申请页（US-067）

  原型基线：E:\AI\summit_html_codex\sponsor.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「成为合作伙伴」（非 tab 页，自合作入口页 US-065 navigateTo 进入，保留返回箭头）；
    原型右侧「更多/信息」装饰图标无功能、底部 4 项假底栏 → 均不渲染（同登录/详情口径）。
  - 表单字段（全部必填）：机构名称* / 联系人* / 手机号* / 邮箱* / 职位* / 合作方式*（500 字计数）。
  - 底部固定操作栏：取消（ghost）/ 提交（品牌渐变）。

  业务行为（以 PRD/AC 为准）：
  - AC#3 提交带 application_type='sponsor'，经统一合作接口 submitCooperation 提交（US-064），
    业务字段挂 contentPayload；成功后轻提示并返回。复用 useCooperationApply。
  - AC#2 必填项前端校验 + 字段下方 InlineError；手机号 11 位、邮箱格式；【严禁原生弹窗】
    （原型 showToast 校验改内联）；提交结果（成功/网络错误）才走轻量 Toast。
  - 纯表单页豁免三态；表单不预填（1:1 原型 placeholder，不臆造预填）。
-->
<script setup lang="ts">
import { reactive } from 'vue'
import { useCooperationApply } from '@/composables/useCooperationApply'
import { isValidEmail, isValidPhone } from '@/utils/validate'

const { t, submitting, toast, apply, cancel } = useCooperationApply()

const COOP_MAX = 500

// 表单字段（1:1 原型字段，空值带 placeholder）。
const form = reactive({
  orgName: '',
  name: '',
  phone: '',
  email: '',
  position: '',
  cooperation: '',
})

// 字段内联错误（全部必填）。
const errors = reactive({
  orgName: '',
  name: '',
  phone: '',
  email: '',
  position: '',
  cooperation: '',
})

// 手机号仅保留数字、限 11 位（1:1 原型）。
function onPhoneInput(): void {
  form.phone = form.phone.replace(/\D/g, '').slice(0, 11)
  if (form.phone) errors.phone = ''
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
  errors.cooperation = form.cooperation.trim() ? '' : t('cooperationSponsor.cooperationRequired')
  return (
    !errors.orgName &&
    !errors.name &&
    !errors.phone &&
    !errors.email &&
    !errors.position &&
    !errors.cooperation
  )
}

function onSubmit(): void {
  if (!validate()) return
  apply('sponsor', {
    orgName: form.orgName.trim(),
    name: form.name.trim(),
    phone: form.phone.trim(),
    email: form.email.trim(),
    position: form.position.trim(),
    cooperation: form.cooperation.trim(),
  })
}
</script>

<template>
  <view class="coop">
    <AppNavBar :title="t('cooperationSponsor.navTitle')" />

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

      <!-- 合作方式*（500 字计数） -->
      <view class="form-group">
        <view class="form-label">
          <text class="form-label__text">{{ t('cooperationSponsor.cooperation') }}</text>
          <text class="form-label__req">*</text>
        </view>
        <textarea
          v-model="form.cooperation"
          class="form-textarea"
          :class="{ 'is-error': errors.cooperation }"
          :maxlength="COOP_MAX"
          :placeholder="t('cooperationSponsor.cooperationPlaceholder')"
          placeholder-class="form-input__ph"
          @input="errors.cooperation = ''"
        />
        <text class="textarea-counter">{{ form.cooperation.length }} / {{ COOP_MAX }}</text>
        <InlineError :message="errors.cooperation" />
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
</style>
