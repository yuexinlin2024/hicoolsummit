<!--
  HICOOL 2026 · Avatar —— 头像（草案 v0.1）
  实现 docs/design-system-spec.md §3：圆形；空值用姓名首字母占位。样式只引 token，无裸值。
  用法：
    <Avatar :src="user.avatar" :name="user.name" :size="48" />
-->
<template>
  <view class="avatar" :style="boxStyle">
    <image v-if="src" class="avatar__img" :src="src" mode="aspectFill" :lazy-load="true" />
    <text v-else class="avatar__initial">{{ initial }}</text>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  src?: string
  /** 无头像时取首字母占位 */
  name?: string
  /** 直径(px，内部转 rpx) */
  size?: number
}

const props = withDefaults(defineProps<Props>(), {
  src: '',
  name: '',
  size: 44,
})

const initial = computed(() => {
  const n = (props.name || '').trim()
  return n ? n.charAt(0).toUpperCase() : '?'
})

const boxStyle = computed(() => {
  const d = `${props.size * 2}rpx`
  return { width: d, height: d }
})
</script>

<style lang="scss" scoped>
.avatar {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: $radius-pill;
  background: $color-bg-page;
  flex-shrink: 0;

  &__img {
    width: 100%;
    height: 100%;
  }

  &__initial {
    @include text($fs-h3, 1, $fw-semibold, $color-text-tertiary);
  }
}
</style>
