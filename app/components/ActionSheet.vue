<!--
  HICOOL 2026 · ActionSheet —— 底部动作面板 / BottomSheet（草案 v0.1）
  实现 docs/design-system-spec.md §3：elev-2 + 底部上滑动效；遮罩关闭。
  受控组件：v-model:visible；options 列表点选回传 value。身份选择等场景复用。
  用法：
    <ActionSheet v-model:visible="show" :options="identityOptions" title="选择身份" @select="onPick" />
-->
<template>
  <view class="action-sheet" :class="{ 'is-visible': visible }">
    <view class="action-sheet__mask" @tap="close" />
    <view class="action-sheet__panel">
      <text v-if="title" class="action-sheet__title">{{ title }}</text>
      <view class="action-sheet__list">
        <view
          v-for="(opt, i) in options"
          :key="i"
          class="action-sheet__item"
          :class="{ 'is-danger': opt.danger }"
          hover-class="action-sheet__item--active"
          :hover-stay-time="80"
          @tap="onSelect(opt)"
        >
          <text class="action-sheet__item-text">{{ opt.label }}</text>
        </view>
      </view>
      <view
        class="action-sheet__cancel"
        hover-class="action-sheet__item--active"
        :hover-stay-time="80"
        @tap="close"
      >
        <text class="action-sheet__cancel-text">{{ cancelText }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
export interface ActionSheetOption {
  label: string
  value: string | number
  danger?: boolean
}

interface Props {
  visible?: boolean
  options?: ActionSheetOption[]
  title?: string
  cancelText?: string
}

const props = withDefaults(defineProps<Props>(), {
  visible: false,
  options: () => [],
  title: '',
  cancelText: '取消',
})

const emit = defineEmits<{
  (e: 'update:visible', value: boolean): void
  (e: 'select', option: ActionSheetOption): void
  (e: 'cancel'): void
}>()

function close() {
  emit('cancel')
  emit('update:visible', false)
}

function onSelect(opt: ActionSheetOption) {
  emit('select', opt)
  emit('update:visible', false)
}
</script>

<style lang="scss" scoped>
.action-sheet {
  position: fixed;
  inset: 0;
  z-index: $z-modal;
  visibility: hidden;
  pointer-events: none;

  &.is-visible {
    visibility: visible;
    pointer-events: auto;

    .action-sheet__mask {
      opacity: 1;
    }
    .action-sheet__panel {
      transform: translateY(0);
    }
  }

  &__mask {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.45);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  &__panel {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    width: 100%;
    max-width: $page-max-width;
    margin: 0 auto;
    padding: $space-2 $space-4 calc(env(safe-area-inset-bottom) + #{$space-4});
    border-radius: $radius-lg $radius-lg 0 0;
    background: $color-surface;
    box-shadow: $elev-2;
    transform: translateY(100%);
    transition: transform $motion-base $ease-enter;
  }

  &__title {
    display: block;
    padding: $space-3 0;
    text-align: center;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__item {
    height: rpx(52);
    display: flex;
    align-items: center;
    justify-content: center;
    border-top: $hairline;

    &--active {
      background: $color-bg-subtle;
    }

    &.is-danger .action-sheet__item-text {
      color: $color-error;
    }
  }

  &__item-text {
    @include text($fs-h3, 1, $fw-regular, $color-text-title);
  }

  &__cancel {
    margin-top: $space-2;
    height: rpx(52);
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: $radius-md;
    background: $color-bg-subtle;
  }

  &__cancel-text {
    @include text($fs-h3, 1, $fw-medium, $color-text-secondary);
  }
}
</style>
