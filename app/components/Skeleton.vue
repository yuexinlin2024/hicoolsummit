<!--
  HICOOL 2026 · Skeleton —— 骨架屏（参考范本）草案 v0.1
  实现 docs/design-system-spec.md §5：列表/详情首屏用骨架屏代替转圈 loading，防止白屏与布局跳动。
  样式只引 uni.scss 的 token，无裸值；微光动画仅用 transform/opacity 之外的 background-position（轻量）。

  用法：
    <Skeleton v-if="loading" :rows="3" avatar />          列表项骨架
    <Skeleton v-if="loading" variant="card" :count="4" /> 卡片网格骨架
-->
<template>
  <view class="skeleton">
    <!-- 卡片型：重复 count 个块 -->
    <template v-if="variant === 'card'">
      <view v-for="i in count" :key="i" class="skeleton__card">
        <view class="skeleton__block skeleton__cover" />
        <view class="skeleton__line" style="width: 70%" />
        <view class="skeleton__line" style="width: 45%" />
      </view>
    </template>

    <!-- 列表型：头像 + 多行文字 -->
    <template v-else>
      <view v-for="i in count" :key="i" class="skeleton__row">
        <view v-if="avatar" class="skeleton__block skeleton__avatar" />
        <view class="skeleton__lines">
          <view
            v-for="r in rows"
            :key="r"
            class="skeleton__line"
            :style="{ width: r === rows ? '50%' : '90%' }"
          />
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
interface Props {
  variant?: 'list' | 'card'
  /** 重复条目数 */
  count?: number
  /** 列表型每条文字行数 */
  rows?: number
  /** 列表型是否带头像 */
  avatar?: boolean
}

withDefaults(defineProps<Props>(), {
  variant: 'list',
  count: 3,
  rows: 2,
  avatar: false,
})
</script>

<style lang="scss" scoped>
.skeleton {
  width: 100%;

  &__row {
    display: flex;
    align-items: flex-start;
    gap: $space-3;
    padding: $space-3 0;
  }

  &__card {
    margin-bottom: $space-4;
  }

  &__lines {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: $space-2;
    min-width: 0;
  }

  &__avatar {
    width: rpx(44);
    height: rpx(44);
    border-radius: $radius-pill;
    flex-shrink: 0;
  }

  &__cover {
    width: 100%;
    height: rpx(120);
    border-radius: $radius-md;
    margin-bottom: $space-3;
  }

  &__line {
    height: rpx(14);
    border-radius: $radius-sm;
  }

  /* 微光占位底：浅灰渐变扫光 */
  &__block,
  &__line {
    background: linear-gradient(
      90deg,
      $color-bg-page 25%,
      $color-bg-subtle 37%,
      $color-bg-page 63%
    );
    background-size: 400% 100%;
    animation: skeleton-shimmer 1.4s ease infinite;
  }
}

@keyframes skeleton-shimmer {
  0% {
    background-position: 100% 50%;
  }
  100% {
    background-position: 0 50%;
  }
}
</style>
