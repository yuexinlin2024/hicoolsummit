<!--
  HICOOL 2026 · HomeSponsors —— 首页「荣誉赞助」模块（US-028）

  原型基线：E:\AI\summit_html_codex\index_招募.html（「荣誉赞助」段 .sponsor-list / .sponsor-logo）。
  1:1 还原视觉：居中分区标题（无副标题）+ 扁平 Logo 墙（每行 1 个的全宽浅灰圆角框，竖向堆叠）。
  数据驱动（SponsorsData）：logos 过滤 visible 显示开关 + 按 sortOrder 升序渲染（§4.3，不可变排序）；
  Logo 为空时以 name 文字占位（对应原始 PRD §4.2.8）；Logo 缩放比例按运行端取 scale.mobile/mp/pc（见 pickLogoScale）。
  无可见 Logo 则整模块不渲染。

  仅引 token，单位 rpx：浅灰 Logo 框底色 / 边框无对应全局 token，集中具名于本组件 style（非散落裸值）。
  Logo 走原生 <image mode="aspectFit">（透明 PNG logo 不用 AppImage，避免灰底透出，见 Codebase Patterns）。
-->
<template>
  <view v-if="logos.length" class="sponsors">
    <view class="sponsors__header">
      <text class="sponsors__title">{{ title }}</text>
    </view>

    <view class="sponsors__list">
      <view v-for="sp in logos" :key="sp.id" class="sponsors__item">
        <image
          v-if="sp.logo"
          class="sponsors__logo"
          :src="sp.logo"
          mode="aspectFit"
          :style="logoStyle"
        />
        <text v-else class="sponsors__name">{{ sp.name }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import { pickLogoScale } from '@/utils/logoScale'
import type { Lang, SponsorsData } from '@/types'

interface Props {
  data: SponsorsData
  lang: Lang
}

interface LogoView {
  id: string
  logo: string
  name: string
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.sponsors'))

/** 当前端窗口宽度（一次性读取，用于选取 PC / 移动 Logo 比例）。 */
const windowWidth = uni.getSystemInfoSync().windowWidth

/** 可见 Logo：过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）。 */
const logos = computed<LogoView[]>(() =>
  props.data.logos
    .filter((sp) => sp.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((sp) => ({ id: sp.id, logo: sp.logo || '', name: pickText(sp.name, props.lang) })),
)

/** 多端 Logo 缩放（移动 / 小程序 / PC 独立比例）。 */
const logoStyle = computed<Record<string, string>>(() => {
  const scale = pickLogoScale(props.data.scale, windowWidth)
  return { transform: `scale(${scale})` }
})
</script>

<style lang="scss" scoped>
/* 浅灰 Logo 框底色与边框：取自原型 .sponsor-logo，无对应全局 token，集中具名于此（非散落裸值）。 */
$logo-box-bg: #f3f4f6;
$logo-box-border: #e5e7eb;

.sponsors {
  padding: $space-5 $page-padding;

  &__header {
    margin-bottom: $space-4;
    text-align: center;
  }

  &__title {
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  &__list {
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }

  &__item {
    width: 100%;
    height: rpx(64);
    border-radius: $radius-md;
    background: $logo-box-bg;
    border: $border-width solid $logo-box-border;
    box-shadow: $elev-1;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
  }

  /* 原生 image aspectFit：固定框内高度 + 缩放变换，透明区透出框底 */
  &__logo {
    width: 60%;
    height: rpx(40);
    transform-origin: center;
  }

  &__name {
    @include text($fs-body, $lh-body, $fw-semibold, $color-text-secondary);
  }
}
</style>
