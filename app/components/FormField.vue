<!--
  HICOOL 2026 · FormField —— 表单字段容器（草案 v0.1）
  实现 docs/design-system-spec.md §3：label + 输入槽 + 下方 InlineError（页面内提示）。
  输入控件由调用方放入默认插槽（input/textarea/picker 等），本组件只负责标签/必填星/错误位。
  用法：
    <FormField label="手机号" required :error="errors.mobile">
      <input v-model="form.mobile" class="..." />
    </FormField>
-->
<template>
  <view class="form-field" :class="{ 'is-error': !!error }">
    <view v-if="label || $slots.label" class="form-field__label">
      <slot name="label">
        <text class="form-field__label-text">{{ label }}</text>
      </slot>
      <text v-if="required" class="form-field__required">*</text>
    </view>

    <view class="form-field__control">
      <slot />
    </view>

    <InlineError :message="error" />
  </view>
</template>

<script setup lang="ts">
import InlineError from './InlineError.vue'

interface Props {
  label?: string
  required?: boolean
  error?: string
}

withDefaults(defineProps<Props>(), {
  label: '',
  required: false,
  error: '',
})
</script>

<style lang="scss" scoped>
.form-field {
  margin-bottom: $space-4;

  &__label {
    display: flex;
    align-items: center;
    gap: rpx(2);
    margin-bottom: $space-2;
  }

  &__label-text {
    @include text($fs-body, $lh-body, $fw-medium, $color-text-title);
  }

  &__required {
    @include text($fs-body, $lh-body, $fw-medium, $color-error);
  }

  &__control {
    width: 100%;
  }
}
</style>
