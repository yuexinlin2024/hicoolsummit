<!--
  HICOOL 2026 · QRCodePanel —— 二维码面板（草案 v0.1）
  实现 docs/design-system-spec.md §3：二维码 + 放大 + 保存（门票/邀请/签到复用）。
  约定：二维码图像由调用方生成后经 :image 传入（dataURL 或图片路径）；本组件负责展示/放大/保存交互。
        实际二维码生成在票务/邀请 story 接入生成能力，本组件保持表现层无依赖。
  用法：
    <QRCodePanel :image="qrImg" :value="ticketNo" caption="入场二维码" />
-->
<template>
  <view class="qr-panel">
    <view class="qr-panel__frame" hover-class="qr-panel__frame--press" :hover-stay-time="80" @tap="enlarge = true">
      <AppImage v-if="image" :src="image" ratio="1/1" mode="aspectFit" radius="md" />
      <view v-else class="qr-panel__placeholder">
        <text class="qr-panel__placeholder-text">二维码生成中…</text>
      </view>
    </view>

    <text v-if="caption" class="qr-panel__caption">{{ caption }}</text>
    <text v-if="value" class="qr-panel__value">{{ value }}</text>

    <view class="qr-panel__actions">
      <AppButton type="ghost" size="sm" @click="enlarge = true">放大</AppButton>
      <AppButton type="secondary" size="sm" :disabled="!image" @click="onSave">保存图片</AppButton>
    </view>

    <Modal v-model:visible="enlarge" :mask-closable="true">
      <view class="qr-panel__enlarge">
        <AppImage v-if="image" :src="image" ratio="1/1" mode="aspectFit" radius="md" />
      </view>
    </Modal>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import AppImage from './AppImage.vue'
import AppButton from './AppButton.vue'
import Modal from './Modal.vue'

interface Props {
  /** 二维码图像（dataURL 或图片路径） */
  image?: string
  /** 二维码所编码的原始内容（票号/邀请链接等，仅展示用） */
  value?: string
  caption?: string
}

const props = withDefaults(defineProps<Props>(), {
  image: '',
  value: '',
  caption: '',
})

const emit = defineEmits<{ (e: 'save'): void }>()

const enlarge = ref(false)

function onSave() {
  if (!props.image) return
  emit('save')
  // 端能力适配：小程序/App 可保存到相册；H5 不支持时静默忽略。
  uni.saveImageToPhotosAlbum({
    filePath: props.image,
    success: () => uni.showToast({ title: '已保存', icon: 'success' }),
    fail: () => {
      /* H5 或无权限时忽略，由调用方按端处理 */
    },
  })
}
</script>

<style lang="scss" scoped>
.qr-panel {
  display: flex;
  flex-direction: column;
  align-items: center;

  &__frame {
    width: rpx(200);
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-surface;
    box-shadow: $elev-1;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }
  }

  &__placeholder {
    width: 100%;
    aspect-ratio: 1 / 1;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: $radius-md;
    background: $color-bg-page;
  }

  &__placeholder-text {
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__caption {
    margin-top: $space-3;
    @include text($fs-body, $lh-body, $fw-medium, $color-text-title);
  }

  &__value {
    margin-top: $space-1;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-secondary);
  }

  &__actions {
    margin-top: $space-4;
    display: flex;
    gap: $space-3;
  }

  &__enlarge {
    width: rpx(240);
  }
}
</style>
