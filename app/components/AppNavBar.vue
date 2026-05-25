<!--
  HICOOL 2026 · AppNavBar —— 自定义顶部导航
  用于非 tabBar 页面（登录/注册/资料等）：返回箭头 + 居中标题 + iOS 状态栏安全区占位。
  使用前提：该页 pages.json style 设 navigationStyle:"custom"。
  变体（variant）：
   - "brand"（默认）：品牌渐变背景 + 白色返回/标题（登录/注册/资料等品牌头）。
   - "plain"：白底 + 底部发丝线 + 深色返回/标题（列表/选择类页，如国家选择）。
  showBack：tabBar 根页（日程/展商/我的）无上一页，传 :show-back="false" 隐藏返回箭头（左侧留占位保持标题居中）。
  #right 插槽：右侧动作区（默认空、最小宽与左侧对齐保持标题居中），用于放右侧操作图标（如我的门票页 保存图片/分享）。
  返回行为内置：navigateBack 兜底到首页 tab（无上一页时）。样式只引 token，无裸值。
-->
<template>
  <view class="navbar" :class="`navbar--${variant}`">
    <view class="navbar__status" :style="{ height: statusBarHeight }" />
    <view class="navbar__bar">
      <view
        v-if="showBack"
        class="navbar__back"
        hover-class="navbar__back--active"
        :hover-stay-time="80"
        @tap="onBack"
      >
        <Icon name="back" :size="22" :color="backColor" />
      </view>
      <view v-else class="navbar__placeholder" />
      <text class="navbar__title">{{ title }}</text>
      <view class="navbar__right">
        <slot name="right" />
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import Icon from './Icon.vue'

interface Props {
  title?: string
  /** brand=品牌渐变白字（默认）；plain=白底深字 + 底部发丝线 */
  variant?: 'brand' | 'plain'
  /** 是否显示返回箭头；tabBar 根页传 false（无上一页） */
  showBack?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  title: '',
  variant: 'brand',
  showBack: true,
})

const backColor = computed(() => (props.variant === 'plain' ? '#111827' : '#ffffff'))

const statusBarHeight = ref('0px')
try {
  const info = uni.getSystemInfoSync()
  statusBarHeight.value = `${info.statusBarHeight || 0}px`
} catch {
  /* H5 / 读取失败时无状态栏，按 0 处理 */
}

function onBack(): void {
  uni.navigateBack({
    delta: 1,
    fail: () => {
      uni.switchTab({ url: '/pages/index/index' })
    },
  })
}
</script>

<style lang="scss" scoped>
.navbar {
  background: $gradient-brand;

  &--plain {
    background: $color-surface;
    border-bottom: $hairline;

    .navbar__title {
      color: $color-text-title;
    }
  }

  &__bar {
    display: flex;
    align-items: center;
    height: $nav-height;
    padding: 0 $space-4;
  }

  &__back {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    width: $tap-min;
    height: $tap-min;
    flex-shrink: 0;
    transition: opacity $motion-fast $ease-standard;

    &--active {
      opacity: 0.6;
    }
  }

  &__title {
    flex: 1;
    text-align: center;
    @include text($fs-h3, 1, $fw-bold, $color-text-inverse);
  }

  &__placeholder {
    width: $tap-min;
    flex-shrink: 0;
  }

  /* 右侧动作槽（默认空，最小宽与左侧返回区对齐以保持标题居中）。
     传 #right 插槽可放右侧操作图标（如我的门票页的 保存图片 / 分享）。 */
  &__right {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    min-width: $tap-min;
    flex-shrink: 0;
  }
}
</style>
