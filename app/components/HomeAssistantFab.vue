<!--
  HICOOL 2026 · HomeAssistantFab —— 首页 AI 助手浮球（US-029）

  原型基线：E:\AI\summit_html_codex\index_招募.html 的 .ai-fab
  （固定右下、品牌渐变圆、白色机器人图标、呼吸阴影脉冲、按压缩放）。

  CMS 驱动（AssistantFabData）：
   - 显隐：由模块 visible 控制（HomeModuleHost 仅在模块可见时分发本组件，故此处无需再判 visible）。
   - 图标：data.icon（语义名 → Icon NAME_MAP；缺省回退 'robot'）。
   - 跳转：data.link（navigateToLink 优雅降级：普通页 / tab 页 / 未实现页 Toast）。

  悬浮于原生 tabBar 之上（bottom = 安全区 + tabbar 高 + 间距），position:fixed 脱离流式内容。
  仅引 token；动效只用 transform/opacity（呼吸用 box-shadow，四端一致不掉帧）。
-->
<template>
  <view
    class="assistant-fab"
    hover-class="assistant-fab--active"
    :hover-stay-time="60"
    @tap="onTap"
  >
    <Icon :name="data.icon || 'robot'" :size="26" color="#ffffff" />
  </view>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import Icon from './Icon.vue'
import { navigateToLink } from '@/utils/nav'
import type { AssistantFabData, Lang } from '@/types'

interface Props {
  data: AssistantFabData
  /** 当前语言（透传保持子模块组件签名一致；本组件暂无多语言文本）。 */
  lang: Lang
}

const props = defineProps<Props>()
const { t } = useI18n()

function onTap(): void {
  navigateToLink(props.data.link, t('home.comingSoon'))
}
</script>

<style lang="scss" scoped>
.assistant-fab {
  position: fixed;
  right: $page-padding;
  /* 悬浮于原生 tabBar 之上：安全区 + tabBar 高 + 间距（原型 bottom:200px 含网页假底栏间距，移动端按 tabBar 之上定位更稳）。 */
  bottom: calc(env(safe-area-inset-bottom) + #{$tabbar-height} + #{$space-12});
  width: rpx(52);
  height: rpx(52);
  border-radius: $radius-pill;
  background: $gradient-brand;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: $z-header; /* 浮于页面内容之上；低于弹层($z-modal)/Toast($z-toast) */
  transition: transform $motion-fast $ease-standard;
  animation: fabPulse 2s $ease-standard infinite;

  /* 按压态：缩放（原型 :active scale(0.92)；mp 用 hover-class 更可靠）。 */
  &--active {
    transform: scale(0.92);
  }
}

/* 呼吸脉冲：仅 box-shadow 变化（不影响布局、四端一致）。 */
@keyframes fabPulse {
  0%,
  100% {
    box-shadow: 0 4px 16px rgba($color-brand-primary, 0.35);
  }
  50% {
    box-shadow: 0 8px 24px rgba($color-brand-primary, 0.55);
  }
}
</style>
