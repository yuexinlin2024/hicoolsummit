<!--
  HICOOL 2026 · Toast —— 轻提示（草案 v0.1）
  实现 docs/design-system-spec.md §1.4/§3：elev-2 + 进退场动效（仅 opacity/transform，四端不掉帧）。
  受控组件：v-model:visible 控制显隐，duration 后自动关闭。不依赖 <transition>（小程序不支持）。
  用法：
    <Toast v-model:visible="toast.show" :message="toast.msg" />
-->
<template>
  <view class="toast" :class="{ 'is-visible': visible }">
    <view class="toast__inner">
      <text class="toast__text">{{ message }}</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { watch } from 'vue'

interface Props {
  visible?: boolean
  message?: string
  /** 自动关闭毫秒；<=0 不自动关闭 */
  duration?: number
}

const props = withDefaults(defineProps<Props>(), {
  visible: false,
  message: '',
  duration: 2000,
})

const emit = defineEmits<{ (e: 'update:visible', value: boolean): void }>()

let timer: ReturnType<typeof setTimeout> | null = null

watch(
  () => props.visible,
  (v) => {
    if (timer) {
      clearTimeout(timer)
      timer = null
    }
    if (v && props.duration > 0) {
      timer = setTimeout(() => emit('update:visible', false), props.duration)
    }
  },
)
</script>

<style lang="scss" scoped>
.toast {
  position: fixed;
  top: 40%;
  left: 50%;
  z-index: $z-toast;
  transform: translate(-50%, -50%) scale(0.96);
  opacity: 0;
  pointer-events: none;
  transition: opacity $motion-base $ease-standard, transform $motion-base $ease-standard;

  &.is-visible {
    opacity: 1;
    transform: translate(-50%, -50%) scale(1);
  }

  &__inner {
    max-width: rpx(280);
    padding: $space-3 $space-4;
    border-radius: $radius-md;
    background: rgba(17, 24, 39, 0.9);
    box-shadow: $elev-2;
  }

  &__text {
    @include text($fs-body, $lh-body, $fw-regular, $color-text-inverse);
    text-align: center;
  }
}
</style>
