<!--
  HICOOL 2026 · ErrorState —— 错误态（草案 v0.1）
  实现 docs/design-system-spec.md §5：接口失败显示可重试错误态，不静默吞掉。
  与 EmptyState(mode="error") 等价的独立组件，语义更清晰；复用 AppButton 做「重试」。
  用法：
    <ErrorState v-if="loadError" @retry="reload" />
-->
<template>
  <view class="error-state">
    <text class="error-state__icon">{{ icon }}</text>
    <text class="error-state__text">{{ text }}</text>
    <text v-if="desc" class="error-state__desc">{{ desc }}</text>
    <view class="error-state__action">
      <AppButton type="secondary" size="sm" @click="$emit('retry')">{{ retryText }}</AppButton>
    </view>
  </view>
</template>

<script setup lang="ts">
import AppButton from './AppButton.vue'

interface Props {
  text?: string
  desc?: string
  icon?: string
  retryText?: string
}

withDefaults(defineProps<Props>(), {
  text: '加载失败',
  desc: '',
  icon: '⚠️',
  retryText: '重试',
})

defineEmits<{ (e: 'retry'): void }>()
</script>

<style lang="scss" scoped>
.error-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: $space-12 $space-6;
  text-align: center;

  &__icon {
    font-size: rpx(48);
    line-height: 1;
    margin-bottom: $space-4;
    opacity: 0.9;
  }

  &__text {
    @include text($fs-body, $lh-body, $fw-medium, $color-text-secondary);
  }

  &__desc {
    margin-top: $space-2;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__action {
    margin-top: $space-5;
  }
}
</style>
