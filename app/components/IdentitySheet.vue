<!--
  HICOOL 2026 · IdentitySheet —— 身份选择底部面板（US-020）
  1:1 还原 profile-setup.html 的身份 Bottom Sheet：选项列表 + 当前项高亮 + 选「其他」时展开自定义输入。
  受控组件：v-model:visible（显隐）、v-model（选中 value）、v-model:otherText（「其他」自定义文案）。
  仅作展示标签不决定权限。资料页 / 资料编辑页（US-072）共用。
  小程序不支持 <transition> → 用 v-show + .is-visible 的 CSS 过渡（仅 opacity/transform）。样式只引 token。
-->
<template>
  <view class="id-sheet" :class="{ 'is-visible': visible }">
    <view class="id-sheet__mask" @tap="close" />
    <view class="id-sheet__panel">
      <view class="id-sheet__drag" />
      <text v-if="title" class="id-sheet__title">{{ title }}</text>
      <scroll-view class="id-sheet__list" :scroll-y="true">
        <view
          v-for="opt in options"
          :key="opt.value"
          class="id-sheet__option"
          :class="{ 'is-selected': opt.value === modelValue }"
          hover-class="id-sheet__option--active"
          :hover-stay-time="80"
          @tap="onSelect(opt.value)"
        >
          <text class="id-sheet__option-text">{{ opt.label }}</text>
        </view>
      </scroll-view>
      <input
        v-if="modelValue === otherValue"
        v-model="otherModel"
        class="id-sheet__other"
        :placeholder="otherPlaceholder"
        confirm-type="done"
      />
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'

export interface IdentitySheetOption {
  value: string
  label: string
}

interface Props {
  visible?: boolean
  /** 当前选中 value（v-model） */
  modelValue?: string
  options?: IdentitySheetOption[]
  title?: string
  /** 选中此 value 时展开自定义输入框 */
  otherValue?: string
  /** 自定义说明文案（v-model:otherText） */
  otherText?: string
  otherPlaceholder?: string
}

const props = withDefaults(defineProps<Props>(), {
  visible: false,
  modelValue: '',
  options: () => [],
  title: '',
  otherValue: 'other',
  otherText: '',
  otherPlaceholder: '',
})

const emit = defineEmits<{
  (e: 'update:visible', value: boolean): void
  (e: 'update:modelValue', value: string): void
  (e: 'update:otherText', value: string): void
  (e: 'select', value: string): void
}>()

const otherModel = computed<string>({
  get: () => props.otherText,
  set: (v: string) => emit('update:otherText', v),
})

function close(): void {
  emit('update:visible', false)
}

function onSelect(value: string): void {
  emit('update:modelValue', value)
  emit('select', value)
  // 选「其他」保持面板打开以便填写自定义说明；其余选项立即关闭（与原型一致）。
  if (value !== props.otherValue) emit('update:visible', false)
}
</script>

<style lang="scss" scoped>
.id-sheet {
  position: fixed;
  inset: 0;
  z-index: $z-modal;
  visibility: hidden;
  pointer-events: none;

  &.is-visible {
    visibility: visible;
    pointer-events: auto;

    .id-sheet__mask {
      opacity: 1;
    }
    .id-sheet__panel {
      transform: translateY(0);
    }
  }

  &__mask {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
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
    padding: $space-2 0 calc(env(safe-area-inset-bottom) + #{$space-5});
    border-radius: $radius-lg $radius-lg 0 0;
    background: $color-surface;
    box-shadow: $elev-2;
    transform: translateY(100%);
    transition: transform $motion-base $ease-enter;
  }

  &__drag {
    width: rpx(36);
    height: rpx(4);
    margin: $space-2 auto $space-3;
    border-radius: $radius-pill;
    background: $color-divider;
  }

  &__title {
    display: block;
    padding: 0 $space-4 $space-2;
    text-align: center;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__list {
    max-height: rpx(560);
  }

  &__option {
    display: flex;
    align-items: center;
    justify-content: center;
    height: rpx(52);
    border-bottom: $hairline;

    &:last-child {
      border-bottom: none;
    }

    &--active {
      background: $color-bg-subtle;
    }

    &.is-selected .id-sheet__option-text {
      color: $color-brand-primary;
      font-weight: $fw-semibold;
    }
  }

  &__option-text {
    @include text($fs-h3, 1, $fw-regular, $color-text-title);
  }

  &__other {
    display: block;
    height: rpx(44);
    margin: $space-3 $space-4 0;
    padding: 0 $space-3;
    border: $border-width solid $color-divider;
    border-radius: $radius-sm;
    background: $color-bg-subtle;
    @include text($fs-body, 1, $fw-regular, $color-text-title);
  }
}
</style>
