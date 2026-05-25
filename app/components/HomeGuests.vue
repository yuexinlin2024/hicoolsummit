<!--
  HICOOL 2026 · HomeGuests —— 首页「峰会嘉宾」模块（US-027）

  原型基线：E:\AI\summit_html_codex\index_招募.html（「重磅嘉宾」段 .guest-strip / .guest-card）。
  1:1 还原视觉：居中分区标题 + 副标题 + 9 宫格（3 列；窄屏 2 列）；每张卡片为蓝色渐变底，
  方形头像（1:1）略微出血叠在卡身上方，下方姓名（粗体白字）+ 头衔（公司/职务，白字）。
  数据驱动（GuestsData）：嘉宾由 CMS 配置，过滤 visible 显示开关 + 按 sortOrder 升序渲染
  （§4.3 按排序与显隐渲染，不可变排序）；company / title 可选（缺省则不展示对应行，
  US-115 边界态优雅降级）。无可见嘉宾则整模块不渲染。

  分区标题取业务模块名「峰会嘉宾」（i18n home.sections.guests），与 AC/契约一致；
  原型该段标题为「重磅嘉宾」，按「业务命名看 PRD、布局看原型」取模块名，副标题/布局 1:1 沿用原型。

  头像用原生 <image>（非 AppImage）：原型卡片为头像略出血叠加的定制裁切（绝对定位 + 负 margin），
  AppImage 固定铺满布局无法表达此叠加；卡身蓝色渐变托底（加载中无灰底闪烁、aspect-ratio 锁高防 CLS）。
  仅引 token，单位 rpx：卡片蓝色渐变无对应全局 token，集中具名于本组件 style（非散落裸值）。
-->
<template>
  <view v-if="guests.length" class="guests">
    <view class="guests__header">
      <text class="guests__title">{{ title }}</text>
      <text class="guests__sub">{{ sub }}</text>
    </view>

    <view class="guests__grid">
      <view v-for="g in guests" :key="g.id" class="guests__card">
        <view class="guests__visual">
          <image class="guests__img" :src="g.avatar" mode="aspectFill" lazy-load />
        </view>
        <view class="guests__body">
          <text class="guests__name">{{ g.name }}</text>
          <text v-if="g.company" class="guests__role">{{ g.company }}</text>
          <text v-if="g.title" class="guests__role">{{ g.title }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import type { GuestsData, Lang } from '@/types'

interface Props {
  data: GuestsData
  lang: Lang
}

interface GuestView {
  id: string
  name: string
  company: string
  title: string
  avatar: string
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.guests'))
const sub = computed(() => t('home.sectionSubs.guests'))

/** 可见嘉宾：过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）。 */
const guests = computed<GuestView[]>(() =>
  props.data.items
    .filter((g) => g.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((g) => ({
      id: g.id,
      name: pickText(g.name, props.lang),
      company: pickText(g.company, props.lang),
      title: pickText(g.title, props.lang),
      avatar: g.avatar,
    })),
)
</script>

<style lang="scss" scoped>
/* 嘉宾卡蓝色渐变底：取自原型 .guest-card，无对应全局 token，集中具名于此（非散落裸值）。 */
$guest-card-bg: linear-gradient(180deg, #2233dd 0%, #1827c8 100%);
$guest-card-shadow: 0 14px 28px rgba(31, 63, 193, 0.28);

.guests {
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

  /* 9 宫格：3 列 */
  &__grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: $space-3;
  }

  &__card {
    overflow: hidden;
    border-radius: $radius-lg;
    background: $guest-card-bg;
    box-shadow: $guest-card-shadow;
  }

  /* 方形头像，略微出血叠在卡身上方（原型 .guest-visual img top:-4px / height +14px） */
  &__visual {
    position: relative;
    z-index: 2;
    aspect-ratio: 1 / 1;
    overflow: hidden;
  }

  &__img {
    position: absolute;
    left: 0;
    right: 0;
    top: rpx(-4);
    width: 100%;
    height: calc(100% + #{rpx(14)});
  }

  &__body {
    position: relative;
    z-index: 1;
    margin-top: rpx(-10);
    padding: $space-6 $space-2 $space-3;
  }

  &__name {
    display: block;
    @include text($fs-caption, 1.35, $fw-bold, $color-text-inverse);
  }

  &__role {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-inverse);
    opacity: 0.9;
  }
}

/* 窄屏 2 列（原型 @media max-width:360px） */
@media (max-width: 360px) {
  .guests__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
