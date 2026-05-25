<!--
  HICOOL 2026 · Icon —— 统一图标组件（参考范本）草案 v0.1
  方案：app/ 用「自建 iconfont 子集」承载单色 UI 图标（四端含微信小程序均稳；微信小程序不支持 <svg>）。
  图标语言统一采用 Remix Icon（ri），与 app-admin/ 同源（admin 走 unplugin-icons + @iconify-json/ri）。

  核心约定：
   - 走【语义名】(back/search/filter/scan...)，不绑死字形 → 换源只改下方 NAME_MAP，不动页面。
   - color/size 用 token 控制，currentColor 友好（默认继承父级文字色）。
   - 多色/插画 & CMS 上传的快捷入口图标不走本组件，用 <image>/<AppImage>。

  字体准备（详见 docs/icon-system.md）：
   - 从 Remix 源 + 原型自定义 SVG 生成【按需子集】iconfont，输出 iconfont.css（定义 .ri-xxx）并在 App.vue 全局引入。
   - NAME_MAP 把语义名映射到具体 iconfont class。
-->
<template>
  <text
    class="app-icon"
    :class="iconClass"
    :style="{ fontSize: sizeRpx, color: color || '' }"
    aria-hidden="true"
  />
</template>

<script setup lang="ts">
import { computed } from 'vue'

/** 语义名 → iconfont class 映射（换图标源只改这里）。按需补充。 */
const NAME_MAP: Record<string, string> = {
  // 导航 / 通用
  back: 'ri-arrow-left-s-line',
  close: 'ri-close-line',
  more: 'ri-more-2-fill',
  search: 'ri-search-line',
  filter: 'ri-filter-3-line',
  arrowRight: 'ri-arrow-right-s-line',
  arrowDown: 'ri-arrow-down-s-line',
  check: 'ri-check-line',
  image: 'ri-image-line',
  // 底部 Tab
  home: 'ri-home-5-line',
  homeActive: 'ri-home-5-fill',
  schedule: 'ri-calendar-line',
  scheduleActive: 'ri-calendar-fill',
  exhibitor: 'ri-store-2-line',
  exhibitorActive: 'ri-store-2-fill',
  mine: 'ri-user-line',
  mineActive: 'ri-user-fill',
  // 业务高频
  share: 'ri-share-line',
  download: 'ri-download-2-line',
  scan: 'ri-qr-scan-2-line',
  location: 'ri-map-pin-line',
  live: 'ri-live-line',
  play: 'ri-play-circle-line',
  mail: 'ri-mail-line',
  message: 'ri-chat-3-line',
  exchange: 'ri-arrow-left-right-line',
  notification: 'ri-notification-3-line',
  ticket: 'ri-coupon-3-line',
  star: 'ri-star-line',
  starFilled: 'ri-star-fill',
  wechat: 'ri-wechat-line',
  google: 'ri-google-line',
  // 首页快捷入口（US-025；CMS 配置语义名 → ri 字形）
  calendar: 'ri-calendar-line',
  shop: 'ri-store-2-line',
  map: 'ri-map-2-line',
  gift: 'ri-gift-line',
  users: 'ri-group-line',
  cooperation: 'ri-add-circle-line',
  // AI 助手浮球与会话页（US-029）
  robot: 'ri-robot-2-line',
  checkCircle: 'ri-checkbox-circle-line',
  send: 'ri-send-plane-fill',
  // 购票页 / 备用成功页（US-037）
  info: 'ri-information-line',
  clock: 'ri-time-line',
  // 观众邀请（US-046）
  add: 'ri-add-line',
  link: 'ri-links-line',
  // 峰会合作入口（US-065；CMS 配置语义名 → ri 字形，对齐 cooperation.html 原型图标）
  briefcase: 'ri-briefcase-line',
  target: 'ri-focus-3-line',
  layoutGrid: 'ri-layout-grid-line',
  megaphone: 'ri-megaphone-line',
  fileText: 'ri-file-text-line',
  // 我的页（US-071）
  translate: 'ri-translate-2',
  apps: 'ri-apps-2-line',
  award: 'ri-award-line',
  edit: 'ri-edit-line',
  // 活动管理首页（US-076）
  eye: 'ri-eye-line',
  list: 'ri-list-check-2',
  // 议程编辑页（US-079）：上传 BP
  upload: 'ri-upload-2-line',
}

interface Props {
  /** 语义名（见 NAME_MAP）；也允许直接传 ri-xxx 字形名 */
  name: string
  /** 字号(px，内部转 rpx)；默认继承文字大小不传即可由 fontSize 控制 */
  size?: number
  /** 颜色；不传则 currentColor（继承父级 color） */
  color?: string
}

const props = withDefaults(defineProps<Props>(), {
  size: 0,
  color: '',
})

const iconClass = computed(() => NAME_MAP[props.name] || props.name)
const sizeRpx = computed(() => (props.size ? `${props.size * 2}rpx` : ''))
</script>

<style lang="scss" scoped>
.app-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
  font-style: normal;
  /* 默认继承父级文字色（currentColor），尺寸默认随字号；具体由 style 覆盖 */
}
</style>
