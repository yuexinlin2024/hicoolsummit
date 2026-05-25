<!--
  HICOOL 2026 · Modal —— 居中弹窗（草案 v0.1）
  实现 docs/design-system-spec.md §3：elev-2 + 遮罩 + 进退场动效；遮罩关闭可配。
  受控组件：v-model:visible。标题/正文可用 prop 或默认插槽；底部确认/取消。
  用法：
    <Modal v-model:visible="show" title="提示" content="确认删除？" show-cancel @confirm="onOk" />
-->
<template>
  <view class="modal" :class="{ 'is-visible': visible }">
    <view class="modal__mask" @tap="onMask" />
    <view class="modal__dialog">
      <text v-if="title" class="modal__title">{{ title }}</text>
      <view class="modal__body">
        <slot>
          <text class="modal__content">{{ content }}</text>
        </slot>
      </view>
      <view class="modal__footer">
        <AppButton v-if="showCancel" type="ghost" size="md" block @click="onCancel">
          {{ cancelText }}
        </AppButton>
        <AppButton type="primary" size="md" block @click="$emit('confirm')">
          {{ confirmText }}
        </AppButton>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import AppButton from './AppButton.vue'

interface Props {
  visible?: boolean
  title?: string
  content?: string
  confirmText?: string
  cancelText?: string
  showCancel?: boolean
  maskClosable?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  visible: false,
  title: '',
  content: '',
  confirmText: '确认',
  cancelText: '取消',
  showCancel: false,
  maskClosable: true,
})

const emit = defineEmits<{
  (e: 'update:visible', value: boolean): void
  (e: 'confirm'): void
  (e: 'cancel'): void
}>()

function onCancel() {
  emit('cancel')
  emit('update:visible', false)
}

function onMask() {
  if (props.maskClosable) {
    onCancel()
  }
}
</script>

<style lang="scss" scoped>
.modal {
  position: fixed;
  inset: 0;
  z-index: $z-modal;
  display: flex;
  align-items: center;
  justify-content: center;
  visibility: hidden;
  pointer-events: none;

  &.is-visible {
    visibility: visible;
    pointer-events: auto;

    .modal__mask {
      opacity: 1;
    }
    .modal__dialog {
      opacity: 1;
      transform: scale(1);
    }
  }

  &__mask {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.45);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  &__dialog {
    position: relative;
    width: rpx(300);
    max-width: 84%;
    padding: $space-6 $space-5 $space-5;
    border-radius: $radius-lg;
    background: $color-surface;
    box-shadow: $elev-2;
    opacity: 0;
    transform: scale(0.92);
    transition: opacity $motion-base $ease-standard, transform $motion-base $ease-standard;
  }

  &__title {
    display: block;
    margin-bottom: $space-3;
    text-align: center;
    @include text($fs-h3, $lh-h3, $fw-semibold);
  }

  &__body {
    margin-bottom: $space-5;
  }

  &__content {
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);
    text-align: center;
  }

  &__footer {
    display: flex;
    gap: $space-3;
  }
}
</style>
