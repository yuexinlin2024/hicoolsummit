<!--
  HICOOL 2026 · HomeHighlights —— 首页「峰会亮点」模块（US-026）

  原型基线：E:\AI\summit_html_codex\index_招募.html（.section「峰会亮点」+ .value-grid / .value-card）。
  1:1 还原视觉：居中分区标题 + 副标题 + 2 列图文卡片网格；每张卡片为大图背景 +
  自上而下的暗色蒙版（保证文字可读）+ 卡内顶部的标题/简介。
  数据驱动（HighlightsData）：卡片由 CMS 配置，过滤 visible 显示开关 + 按 sortOrder 升序渲染
  （§4.3「按 sort_order 与显示开关渲染」，不可变排序）；
  无图项回退品牌渐变底、无简介项仅显标题（US-115 边界态：可选字段缺失的优雅降级）。
  无可见卡片则整模块不渲染。

  仅引 token，单位 rpx：卡片暗色蒙版与图上文字阴影为图片可读性所需、无对应全局 token，
  集中定义于本组件 style 的具名 SCSS 变量（非散落裸值，沿用 HomeQuickNav 贴片配色的取舍口径）。
-->
<template>
  <view v-if="items.length" class="highlights">
    <view class="highlights__header">
      <text class="highlights__title">{{ title }}</text>
      <text class="highlights__sub">{{ sub }}</text>
    </view>

    <view class="highlights__grid">
      <view
        v-for="it in items"
        :key="it.id"
        class="highlights__card"
        :class="{ 'highlights__card--no-image': !it.image }"
        :style="cardStyle(it)"
      >
        <!-- 暗色蒙版：仅有图时叠加，保证白字可读（无图时品牌渐变底已足够对比） -->
        <view v-if="it.image" class="highlights__overlay" />
        <view class="highlights__body">
          <text class="highlights__card-title">{{ it.title }}</text>
          <text v-if="it.desc" class="highlights__card-desc">{{ it.desc }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import type { HighlightsData, Lang } from '@/types'

interface Props {
  data: HighlightsData
  lang: Lang
}

interface HighlightView {
  id: string
  title: string
  desc: string
  image: string
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.highlights'))
const sub = computed(() => t('home.sectionSubs.highlights'))

/** 可见卡片：过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）。 */
const items = computed<HighlightView[]>(() =>
  props.data.items
    .filter((it) => it.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((it) => ({
      id: it.id,
      title: pickText(it.title, props.lang),
      desc: pickText(it.desc, props.lang),
      image: it.image || '',
    })),
)

/** 有图卡片用图片作背景；无图卡片走 --no-image 的品牌渐变底（见 style）。 */
function cardStyle(it: HighlightView): Record<string, string> {
  if (!it.image) return {}
  return {
    backgroundImage: `url(${it.image})`,
    backgroundSize: 'cover',
    backgroundPosition: 'center top',
  }
}
</script>

<style lang="scss" scoped>
/* 图片可读性所需的暗色蒙版与文字阴影：无对应全局 token，集中具名于此（非散落裸值）。 */
$hl-overlay: linear-gradient(
  180deg,
  rgba(15, 23, 42, 0.32) 0%,
  rgba(30, 41, 59, 0.38) 36%,
  rgba(15, 23, 42, 0.58) 100%
);
$hl-text-shadow: 0 1px 3px rgba(0, 0, 0, 0.28);

.highlights {
  padding: $space-5 $page-padding;

  &__header {
    margin-bottom: $space-4;
    text-align: center;
  }

  &__title {
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  &__sub {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-secondary);
  }

  &__grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: $space-3;
  }

  &__card {
    position: relative;
    overflow: hidden;
    min-height: rpx(214);
    border-radius: $radius-lg;
    box-shadow: $elev-2;
    background-color: $color-bg-page;
    background-repeat: no-repeat;

    /* 无图回退：品牌渐变底（卡片仍显完整、白字可读） */
    &--no-image {
      background: $gradient-brand;
    }
  }

  &__overlay {
    position: absolute;
    inset: 0;
    background: $hl-overlay;
    pointer-events: none;
  }

  &__body {
    position: relative;
    z-index: 1;
    padding: $space-4 $space-3;
    display: flex;
    flex-direction: column;
  }

  &__card-title {
    @include text($fs-body, $lh-h3, $fw-bold, $color-text-inverse);
    margin-bottom: $space-2;
    text-shadow: $hl-text-shadow;
  }

  &__card-desc {
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-inverse);
    text-shadow: $hl-text-shadow;
  }
}
</style>
