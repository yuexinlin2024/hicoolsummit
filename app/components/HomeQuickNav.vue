<!--
  HICOOL 2026 · HomeQuickNav —— 首页快捷入口模块（US-025）

  原型基线：E:\AI\summit_html_codex\index_招募.html（.venue-quick-nav 区块）。
  1:1 还原视觉：彩色圆角图标贴片（48×48 / 圆角 12）+ 白色图标 + 下方标签文字。
  数据驱动（QuickNavData）：入口项由 CMS 配置，按 sortOrder 升序、过滤 visible（支持单入口显隐）；
  每行最多 5 个、超出自动换行多行。无可见入口则整模块不渲染。
  招募/冲刺阶段含「我的门票」入口（由 CMS 配置项保证，见 cms.mock）。

  跳转走 navigateToLink 优雅降级（普通页 / tab 页 / 未实现页 Toast）。
  仅引 token（贴片多彩底色取自原型入口配色，集中定义于本组件 style，非散落裸值），单位 rpx，按压态 + 过渡。
-->
<template>
  <view v-if="items.length" class="quicknav">
    <view
      v-for="(it, idx) in items"
      :key="it.id"
      class="quicknav__item"
      hover-class="quicknav__item--active"
      :hover-stay-time="80"
      @tap="onItem(it)"
    >
      <view class="quicknav__icon" :class="tileClass(idx)">
        <Icon :name="it.icon" :size="22" color="#ffffff" />
      </view>
      <text class="quicknav__label">{{ pickText(it.label, lang) }}</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Icon from './Icon.vue'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { Lang, QuickNavData, QuickNavItem } from '@/types'

interface Props {
  data: QuickNavData
  lang: Lang
}

const props = defineProps<Props>()
const { t } = useI18n()

/** 可见入口，按 sortOrder 升序（不可变排序，避免 mutate props）。 */
const items = computed<QuickNavItem[]>(() =>
  props.data.items.filter((it) => it.visible).slice().sort((a, b) => a.sortOrder - b.sortOrder),
)

/** 贴片底色按位置循环 5 色（原型入口多彩配色）。 */
function tileClass(idx: number): string {
  return `quicknav__icon--c${idx % 5}`
}

function onItem(it: QuickNavItem): void {
  navigateToLink(it.link, t('home.comingSoon'))
}
</script>

<style lang="scss" scoped>
/* 快捷入口贴片底色：取自原型 .venue-quick-icon 的多彩入口配色，集中定义于此（非散落裸值）。 */
$qn-c0: linear-gradient(135deg, #3b82f6, #2563eb); // 蓝
$qn-c1: linear-gradient(135deg, #10b981, #059669); // 绿
$qn-c2: linear-gradient(135deg, #f59e0b, #d97706); // 橙
$qn-c3: linear-gradient(135deg, #8b5cf6, #7c3aed); // 紫
$qn-c4: linear-gradient(135deg, #06b6d4, #0891b2); // 青

.quicknav {
  display: flex;
  flex-wrap: wrap;
  padding: $space-5 $page-padding $space-1;

  &__item {
    /* 每行最多 5 个；超出自动换行 */
    width: 20%;
    display: flex;
    flex-direction: column;
    align-items: center;
    margin-bottom: $space-4;
  }

  &__icon {
    width: rpx(48);
    height: rpx(48);
    border-radius: $radius-md;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: $elev-1;
    transition: transform $motion-fast $ease-standard;

    &--c0 { background: $qn-c0; }
    &--c1 { background: $qn-c1; }
    &--c2 { background: $qn-c2; }
    &--c3 { background: $qn-c3; }
    &--c4 { background: $qn-c4; }
  }

  &__label {
    margin-top: $space-2;
    @include text($fs-caption, $lh-caption, $fw-medium, $color-text-secondary);
    text-align: center;
  }

  /* 按压态：贴片缩放（原型 :active scale(0.94)；mp 用 hover-class 更可靠） */
  &__item--active &__icon {
    transform: scale(0.94);
  }
}
</style>
