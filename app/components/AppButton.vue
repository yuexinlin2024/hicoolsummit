<!--
  HICOOL 2026 · AppButton —— 基础按钮组件（参考范本）草案 v0.1
  实现 docs/design-system-spec.md §3：变体 primary/secondary/ghost/text；尺寸 lg48/md44/sm36；
  态 default/active(按压 scale.98)/disabled(降透明)/loading(spinner+禁点)。

  说明：
   - 用 <view> 而非原生 <button> 以获得四端一致的样式控制；
     按压反馈用 uni-app 的 hover-class（小程序上比 :active 更可靠）。
   - 若需要小程序「分享 / 获取手机号」等能力，请改用原生 <button :open-type>，本组件不承载 open-type。
   - 样式只引 uni.scss 的 token，无裸值。
-->
<template>
  <view
    class="app-btn"
    :class="[
      `app-btn--${type}`,
      `app-btn--${size}`,
      { 'is-block': block, 'is-disabled': disabled, 'is-loading': loading, 'is-gradient': gradient },
    ]"
    :hover-class="interactive ? 'app-btn--active' : ''"
    :hover-stay-time="80"
    @tap="onTap"
  >
    <view v-if="loading" class="app-btn__spinner" />
    <text class="app-btn__label"><slot /></text>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  type?: 'primary' | 'secondary' | 'ghost' | 'text'
  size?: 'lg' | 'md' | 'sm'
  disabled?: boolean
  loading?: boolean
  block?: boolean
  /** primary 变体使用品牌渐变背景（原型主 CTA 多为渐变，opt-in，默认纯色） */
  gradient?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  type: 'primary',
  size: 'md',
  disabled: false,
  loading: false,
  block: false,
  gradient: false,
})

const emit = defineEmits<{ (e: 'click', ev: unknown): void }>()

const interactive = computed(() => !props.disabled && !props.loading)

function onTap(ev: unknown) {
  if (!interactive.value) return
  emit('click', ev)
}
</script>

<style lang="scss" scoped>
.app-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: $space-2;
  border-radius: $radius-btn;
  font-family: $font-family-base;
  font-weight: $fw-semibold;
  transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard,
    background-color $motion-fast $ease-standard;

  /* 按压态（hover-class 触发，四端一致） */
  &--active {
    transform: scale(0.98);
    opacity: 0.9;
  }

  /* ── 尺寸 ── */
  &--lg {
    height: rpx(48);
    padding: 0 $space-6;
    @include text($fs-h3, 1, $fw-semibold);
  }
  &--md {
    height: rpx(44);
    padding: 0 $space-5;
    @include text($fs-body, 1, $fw-semibold);
  }
  &--sm {
    height: rpx(36);
    padding: 0 $space-4;
    @include text($fs-body, 1, $fw-semibold);
  }

  /* ── 变体 ── */
  &--primary {
    background: $color-brand-primary;
    color: $color-text-inverse;

    /* opt-in 品牌渐变（原型主 CTA） */
    &.is-gradient {
      background: $gradient-brand;
    }
  }
  &--secondary {
    background: $color-surface;
    color: $color-brand-primary;
    border: $border-width solid $color-brand-primary;
  }
  &--ghost {
    background: transparent;
    color: $color-text-title;
    border: $border-width solid $color-divider;
  }
  &--text {
    background: transparent;
    color: $color-brand-primary;
    padding-left: 0;
    padding-right: 0;
  }

  /* ── 状态 ── */
  &.is-block {
    display: flex;
    width: 100%;
  }
  &.is-disabled {
    opacity: 0.5;
  }
  &.is-loading {
    opacity: 0.85;
  }

  &__label {
    line-height: 1;
  }

  /* loading 旋转指示器（仅用 transform，四端不掉帧） */
  &__spinner {
    width: rpx(16);
    height: rpx(16);
    border: 2px solid currentColor;
    border-top-color: transparent;
    border-radius: $radius-pill;
    animation: app-btn-spin 0.7s linear infinite;
  }
}

@keyframes app-btn-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
