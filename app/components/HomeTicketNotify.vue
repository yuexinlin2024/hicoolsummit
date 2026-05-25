<!--
  HICOOL 2026 · HomeTicketNotify —— 首页领票通知横幅（US-116）

  原型基线：E:\AI\summit_html_codex\index_招募.html 的 .ticket-notify
  （固定底部、深蓝渐变卡、🎫 图标 + 标题 + 正文、右上角关闭 ×、点击一键跳转、上滑入场动效）。

  CMS 驱动（TicketNotifyData，§4.2.11）：
   - 显隐：由模块 visible + 阶段 overrides 控制（HomeModuleHost 仅在可见时分发；
           §3.2.3 招募/冲刺期展示，宣传期由 overrides.promotion.visible=false 隐藏）。
   - 标题/正文：data.title / data.text（pickText 按当前语言取值，缺失回退中文）。
   - 图标：data.icon（语义名 → Icon NAME_MAP；缺省回退 'ticket'）。
   - 跳转：data.link（点击横幅 navigateToLink 优雅降级）。
   - 背景：data.background（CSS 颜色/渐变；缺省回退原型深蓝渐变）。

  交互：点关闭 × → 本会话内不再展示（dismissed ref）；点横幅 → 按 link 跳转
        （关闭按钮 @tap.stop 阻断冒泡，不触发跳转）。
  【有意偏离原型·已决策】原型 .ticket-notify 有 3s 自动隐藏（静态 mock 的演示性收起），
        本期按 AC#3「用户可手动关闭，本次会话内不再展示」实现【手动关闭、不自动隐藏】——
        CMS 驱动的可操作通知不应自行消失（业务行为以 PRD/AC 为准，布局/元素 1:1 沿用原型）。

  悬浮模块：position:fixed 悬于原生 tabBar + AI 浮球之上，走 index.vue 的 home__overlays 槽
        （不进流式内容、无分隔条）。仅引 token；动效只用 transform/opacity（上滑入场，四端一致）。
        无独立三态（数据随首页 config 已加载，同 assistantFab 浮球）。
-->
<template>
  <view
    v-if="!dismissed"
    class="ticket-notify"
    hover-class="ticket-notify--active"
    :hover-stay-time="60"
    :style="{ background: data.background || FALLBACK_BG }"
    @tap="onTap"
  >
    <view class="ticket-notify__icon">
      <Icon :name="data.icon || 'ticket'" :size="18" color="#ffffff" />
    </view>

    <view class="ticket-notify__content">
      <view class="ticket-notify__title">{{ title }}</view>
      <view class="ticket-notify__desc">{{ desc }}</view>
    </view>

    <view
      class="ticket-notify__close"
      hover-class="ticket-notify__close--active"
      :hover-stay-time="60"
      @tap.stop="onClose"
    >
      <Icon name="close" :size="16" color="#ffffff" />
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Icon from './Icon.vue'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { Lang, TicketNotifyData } from '@/types'

interface Props {
  data: TicketNotifyData
  /** 当前语言，用于 pickText 取多语言文本。 */
  lang: Lang
}

const props = defineProps<Props>()
const { t } = useI18n()

/** 原型 .ticket-notify 深蓝渐变兜底（非全局 token，集中具名于组件，沿用 quickNav/impact 取舍口径）。 */
const FALLBACK_BG = 'linear-gradient(135deg, #1e3a5f 0%, #1e40af 100%)'

// 本会话内是否已被用户关闭（AC#3：关闭后本次会话不再展示）。
const dismissed = ref(false)

const title = computed(() => pickText(props.data.title, props.lang))
const desc = computed(() => pickText(props.data.text, props.lang))

function onTap(): void {
  navigateToLink(props.data.link, t('home.comingSoon'))
}

function onClose(): void {
  dismissed.value = true
}
</script>

<style lang="scss" scoped>
.ticket-notify {
  position: fixed;
  left: 50%;
  /* 悬于原生 tabBar + AI 浮球之上：安全区 + tabBar 高 + 浮球高 + 间距。
     原型 bottom:100px 含网页假底栏间距，移动端无假底栏 → 按 tabBar 之上重新定位，
     并抬到 AI 浮球(rpx(52))之上以免与浮球重叠（沿用浮球处置口径，有意偏离原型相对层叠）。 */
  bottom: calc(
    env(safe-area-inset-bottom) + #{$tabbar-height} + #{rpx(52)} + #{$space-12} + #{$space-3}
  );
  width: calc(100% - #{$space-8});
  max-width: rpx(362);
  display: flex;
  align-items: flex-start;
  gap: $space-3;
  padding: $space-3 $space-4;
  border-radius: $radius-md;
  box-shadow: $elev-2;
  color: $color-text-inverse;
  z-index: $z-header; /* 浮于页面内容之上；低于弹层($z-modal)/Toast($z-toast) */
  /* 居中：left:50% + translateX(-50%)；入场动效保留该位移（见 keyframes）。 */
  transform: translateX(-50%) translateY(0);
  opacity: 1;
  animation: notifySlideUp $motion-slow $ease-enter;

  /* 按压态：整卡可点（原型 cursor:pointer）。用 opacity 而非 scale，避免与 translateX(-50%) 居中位移冲突。 */
  &--active {
    opacity: 0.92;
  }
}

/* 上滑入场：仅 transform + opacity（保留 translateX(-50%) 居中，四端一致不掉帧）。 */
@keyframes notifySlideUp {
  from {
    transform: translateX(-50%) translateY(#{rpx(40)});
    opacity: 0;
  }
  to {
    transform: translateX(-50%) translateY(0);
    opacity: 1;
  }
}

.ticket-notify__icon {
  flex-shrink: 0;
  margin-top: rpx(1);
  line-height: 1;
}

.ticket-notify__content {
  flex: 1;
  min-width: 0;
  /* 给右上角关闭按钮留出空间 */
  padding-right: $space-4;
}

.ticket-notify__title {
  @include text($fs-body, $lh-h3, $fw-bold, $color-text-inverse);
  margin-bottom: rpx(3);
}

.ticket-notify__desc {
  @include text($fs-caption, $lh-caption, $fw-regular, $color-text-inverse);
  /* 原型 desc 为 rgba(255,255,255,0.85)：白字 + 0.85 透明度，避免硬写 rgba。 */
  opacity: 0.85;
}

.ticket-notify__close {
  position: absolute;
  top: $space-2;
  right: $space-2;
  padding: $space-1;
  line-height: 1;
  opacity: 0.6;
  transition: opacity $motion-fast $ease-standard;

  /* 按压态：变亮（原型 .ticket-notify-close:active → 纯白）。 */
  &--active {
    opacity: 1;
  }
}
</style>
