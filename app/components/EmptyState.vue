<!--
  HICOOL 2026 · EmptyState —— 空态 / 错误态（参考范本）草案 v0.1
  实现 docs/design-system-spec.md §5：列表无数据有空态；接口失败显可重试错误态（mode="error"）。
  样式只引 uni.scss 的 token，无裸值；复用 AppButton 做「重试」。

  用法：
    <EmptyState v-if="!list.length" text="暂无报名观众" />
    <EmptyState v-if="loadError" mode="error" text="加载失败" @retry="reload" />
    <EmptyState text="还没有日程" desc="去首页看看精彩活动" actionText="去逛逛" @action="goHome" />
-->
<template>
  <view class="empty-state">
    <text class="empty-state__icon">{{ icon || defaultIcon }}</text>
    <text class="empty-state__text">{{ text }}</text>
    <text v-if="desc" class="empty-state__desc">{{ desc }}</text>

    <view v-if="mode === 'error'" class="empty-state__action">
      <AppButton type="secondary" size="sm" @click="$emit('retry')">重试</AppButton>
    </view>
    <view v-else-if="actionText" class="empty-state__action">
      <AppButton type="primary" size="sm" @click="$emit('action')">{{ actionText }}</AppButton>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import AppButton from './AppButton.vue'

interface Props {
  mode?: 'empty' | 'error'
  text?: string
  desc?: string
  /** 自定义图标（emoji 或字形）；不传则按 mode 取默认 */
  icon?: string
  /** 空态可选的主操作按钮文案（error 模式固定为「重试」） */
  actionText?: string
}

const props = withDefaults(defineProps<Props>(), {
  mode: 'empty',
  text: '暂无数据',
  desc: '',
  icon: '',
  actionText: '',
})

defineEmits<{ (e: 'retry'): void; (e: 'action'): void }>()

const defaultIcon = computed(() => (props.mode === 'error' ? '⚠️' : '📭'))
</script>

<style lang="scss" scoped>
.empty-state {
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
