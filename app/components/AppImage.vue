<!--
  HICOOL 2026 · AppImage —— 图片组件（参考范本）草案 v0.1
  实现 docs/design-system-spec.md §6 + §5：锁 aspect-ratio + 懒加载 + 占位底 + 加载完 fade-in，
  防布局抖动（CLS）；加载失败显默认占位。样式只引 uni.scss 的 token，无裸值。

  uni-app 要点：
   - 用原生 <image> 的 lazy-load（小程序/App 生效）；mode 默认 aspectFill（=CSS object-fit:cover）。
   - 比例靠外层 wrapper 的 aspect-ratio 撑开，图片绝对定位铺满 → 加载前后高度不变，杜绝 CLS。

  用法：
    <AppImage :src="cover" ratio="16/9" />
    <AppImage :src="logo" ratio="1/1" mode="aspectFit" radius="md" />
-->
<template>
  <view
    class="app-image"
    :class="[`app-image--${radius}`]"
    :style="{ aspectRatio: ratio }"
  >
    <!-- 占位底（始终在底层，图片淡入覆盖其上） -->
    <view v-if="!loaded || failed" class="app-image__placeholder" />

    <image
      v-if="src && !failed"
      class="app-image__img"
      :class="{ 'is-loaded': loaded }"
      :src="src"
      :mode="mode"
      :lazy-load="lazy"
      @load="onLoad"
      @error="onError"
    />

    <!-- 失败兜底图标 -->
    <view v-if="failed" class="app-image__fallback">
      <text class="app-image__fallback-icon">🖼</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'

interface Props {
  src?: string
  /** CSS aspect-ratio，如 '16/9' '4/3' '1/1' */
  ratio?: string
  /** uni-app image mode；默认 aspectFill ≈ object-fit: cover */
  mode?: string
  lazy?: boolean
  /** 圆角档：none/sm/md/lg/pill */
  radius?: 'none' | 'sm' | 'md' | 'lg' | 'pill'
}

withDefaults(defineProps<Props>(), {
  src: '',
  ratio: '16/9',
  mode: 'aspectFill',
  lazy: true,
  radius: 'none',
})

const loaded = ref(false)
const failed = ref(false)

function onLoad() {
  loaded.value = true
}
function onError() {
  failed.value = true
}
</script>

<style lang="scss" scoped>
.app-image {
  position: relative;
  display: block;
  width: 100%;
  overflow: hidden;
  background: $color-bg-page;

  &--sm {
    border-radius: $radius-sm;
  }
  &--md {
    border-radius: $radius-md;
  }
  &--lg {
    border-radius: $radius-lg;
  }
  &--pill {
    border-radius: $radius-pill;
  }

  &__placeholder {
    position: absolute;
    inset: 0;
    background: $color-bg-page;
  }

  &__img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    transition: opacity $motion-base $ease-enter;

    &.is-loaded {
      opacity: 1;
    }
  }

  &__fallback {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: $color-bg-subtle;
  }

  &__fallback-icon {
    @include text($fs-h1, 1, $fw-regular, $color-text-tertiary);
  }
}
</style>
