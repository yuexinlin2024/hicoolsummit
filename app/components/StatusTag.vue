<!--
  HICOOL 2026 · StatusTag —— 状态标签（草案 v0.1）
  实现 docs/design-system-spec.md §3：语义变体；色 = 语义色 12% 底 + 实色字。样式只引 token，无裸值。
  用法：
    <StatusTag type="success" text="报名中" />
    <StatusTag type="error" dot text="已结束" />
-->
<template>
  <text
    class="status-tag"
    :class="[`status-tag--${type}`, { 'status-tag--has-dot': dot }]"
  >
    <text v-if="dot" class="status-tag__dot" />
    <slot>{{ text }}</slot>
  </text>
</template>

<script setup lang="ts">
interface Props {
  type?: 'default' | 'brand' | 'success' | 'warning' | 'error' | 'info'
  text?: string
  /** 前置小圆点（如「直播中」） */
  dot?: boolean
}

withDefaults(defineProps<Props>(), {
  type: 'default',
  text: '',
  dot: false,
})
</script>

<style lang="scss" scoped>
.status-tag {
  display: inline-flex;
  align-items: center;
  gap: $space-1;
  padding: rpx(2) $space-2;
  border-radius: $radius-sm;
  @include text($fs-caption, 1.5, $fw-medium);

  &__dot {
    width: rpx(6);
    height: rpx(6);
    border-radius: $radius-pill;
    background: currentColor;
  }

  &--default {
    color: $color-text-secondary;
    background: $color-bg-page;
  }
  &--brand {
    color: $color-brand-primary;
    background: rgba($color-brand-primary, 0.12);
  }
  &--success {
    color: $color-success;
    background: rgba($color-success, 0.12);
  }
  &--warning {
    color: $color-warning;
    background: rgba($color-warning, 0.12);
  }
  &--error {
    color: $color-error;
    background: rgba($color-error, 0.12);
  }
  &--info {
    color: $color-info;
    background: rgba($color-info, 0.12);
  }
}
</style>
