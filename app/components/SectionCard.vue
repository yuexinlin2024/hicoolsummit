<!--
  HICOOL 2026 · SectionCard —— 内容区块卡片（参考范本）草案 v0.1
  实现 docs/design-system-spec.md §3：白底 + radius-md + elev-1 + padding-16，可带标题/副标题/右侧动作槽。
  样式只引 uni.scss 的 token，无裸值。

  用法：
    <SectionCard title="峰会亮点" subtitle="4 大核心亮点">
      <template #extra><AppButton type="text" size="sm">更多</AppButton></template>
      ...内容...
    </SectionCard>
-->
<template>
  <view class="section-card">
    <view
      v-if="title || subtitle || $slots.header || $slots.extra"
      class="section-card__header"
    >
      <view class="section-card__titles">
        <text v-if="title" class="section-card__title">{{ title }}</text>
        <text v-if="subtitle" class="section-card__subtitle">{{ subtitle }}</text>
        <slot name="header" />
      </view>
      <view v-if="$slots.extra" class="section-card__extra">
        <slot name="extra" />
      </view>
    </view>

    <view class="section-card__body">
      <slot />
    </view>
  </view>
</template>

<script setup lang="ts">
interface Props {
  title?: string
  subtitle?: string
}

withDefaults(defineProps<Props>(), {
  title: '',
  subtitle: '',
})
</script>

<style lang="scss" scoped>
.section-card {
  @include card; // 白底 + radius-md + elev-1
  padding: $space-4;

  &__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: $space-3;
    margin-bottom: $space-3;
  }

  &__titles {
    display: flex;
    flex-direction: column;
    gap: $space-1;
    min-width: 0; // 配合子元素省略
  }

  &__title {
    @include text($fs-h3, $lh-h3, $fw-semibold);
    @include ellipsis;
  }

  &__subtitle {
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-secondary);
  }

  &__extra {
    flex-shrink: 0;
  }

  &__body {
    // 内容由调用方决定布局
  }
}
</style>
