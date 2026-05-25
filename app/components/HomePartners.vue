<!--
  HICOOL 2026 · HomePartners —— 首页「合作伙伴」模块（US-028）

  原型基线：E:\AI\summit_html_codex\index_招募.html（「合作伙伴」段 .partner-group / .partner-label / .partner-row / .partner-row-4）。
  1:1 还原视觉：居中分区标题（无副标题）+ 两层分组结构（对应原始 PRD §4.2.9 / G2）：
  每个分组 = 居中胶囊分组名 + 组内伙伴列表；分组按显示样式布局——row 横排（等分行）/ grid-4 四列网格（小框）。
  数据驱动（PartnersData）：分组过滤 visible + 按 sortOrder 升序；组内伙伴同样过滤 visible + 按 sortOrder 升序
  （§4.3「按 sort_order 与显示开关渲染」，不可变排序）；无可见伙伴的分组不渲染；Logo 空值以 name 文字占位（§4.2.9）；
  Logo 缩放比例按运行端取 scale.mobile/mp/pc（见 pickLogoScale）。无任何可见分组则整模块不渲染。

  与「荣誉赞助」（扁平 Logo 墙 US-028 HomeSponsors）的区别：合作伙伴是【分组 + row/grid-4 两层结构】，荣誉赞助是扁平列表。

  仅引 token，单位 rpx：分组名胶囊紫底 / 浅灰 Logo 框底色与边框无对应全局 token，集中具名于本组件 style（非散落裸值）。
  Logo 走原生 <image mode="aspectFit">（透明 PNG logo 不用 AppImage，见 Codebase Patterns）。
-->
<template>
  <view v-if="groups.length" class="partners">
    <view class="partners__header">
      <text class="partners__title">{{ title }}</text>
    </view>

    <view
      v-for="g in groups"
      :key="g.id"
      class="partners__group"
    >
      <view class="partners__label">{{ g.label }}</view>
      <view class="partners__items" :class="`partners__items--${g.display}`">
        <view
          v-for="p in g.partners"
          :key="p.id"
          class="partners__item"
          :class="`partners__item--${g.display}`"
        >
          <image
            v-if="p.logo"
            class="partners__logo"
            :src="p.logo"
            mode="aspectFit"
            :style="logoStyle"
          />
          <text v-else class="partners__name">{{ p.name }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import { pickLogoScale } from '@/utils/logoScale'
import type { Lang, PartnersData } from '@/types'

interface Props {
  data: PartnersData
  lang: Lang
}

interface PartnerView {
  id: string
  logo: string
  name: string
}
interface GroupView {
  id: string
  label: string
  display: 'row' | 'grid-4'
  partners: PartnerView[]
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.partners'))

/** 当前端窗口宽度（一次性读取，用于选取 PC / 移动 Logo 比例）。 */
const windowWidth = uni.getSystemInfoSync().windowWidth

/**
 * 可见分组：分组与组内伙伴均过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）；
 * 过滤掉无可见伙伴的空分组（空组不渲染胶囊名）。
 */
const groups = computed<GroupView[]>(() =>
  props.data.groups
    .filter((g) => g.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((g) => ({
      id: g.id,
      label: pickText(g.groupName, props.lang),
      display: g.display,
      partners: g.partners
        .filter((p) => p.visible)
        .slice()
        .sort((a, b) => a.sortOrder - b.sortOrder)
        .map((p) => ({ id: p.id, logo: p.logo || '', name: pickText(p.name, props.lang) })),
    }))
    .filter((g) => g.partners.length > 0),
)

/** 多端 Logo 缩放（移动 / 小程序 / PC 独立比例）。 */
const logoStyle = computed<Record<string, string>>(() => {
  const scale = pickLogoScale(props.data.scale, windowWidth)
  return { transform: `scale(${scale})` }
})
</script>

<style lang="scss" scoped>
/* 分组名胶囊紫底 / 浅灰 Logo 框底色与边框：取自原型 .partner-label / .partner-logo，
   无对应全局 token，集中具名于此（非散落裸值，沿用 HomeSponsors 取舍口径）。 */
$partner-label-bg: #ede9fe;
$logo-box-bg: #f9fafb;
$logo-box-border: #e5e7eb;

.partners {
  padding: $space-5 $page-padding;

  &__header {
    margin-bottom: $space-4;
    text-align: center;
  }

  &__title {
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  &__group {
    margin-bottom: $space-4;

    &:last-child {
      margin-bottom: 0;
    }
  }

  /* 居中胶囊分组名（原型 .partner-label） */
  &__label {
    display: table;
    margin: 0 auto $space-2;
    padding: rpx(2) $space-3;
    border-radius: $radius-pill;
    background: $partner-label-bg;
    @include text($fs-caption, 1.4, $fw-semibold, $color-brand-primary);
  }

  /* row：等分横排；grid-4：四列网格 */
  &__items {
    &--row {
      display: flex;
      gap: $space-2;
    }

    &--grid-4 {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: rpx(6);
    }
  }

  &__item {
    border-radius: $radius-sm;
    background: $logo-box-bg;
    border: $border-width solid $logo-box-border;
    box-shadow: $elev-1;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;

    /* row：等分占宽、较高框（原型 .partner-logo 44px） */
    &--row {
      flex: 1;
      height: rpx(44);
    }

    /* grid-4：较矮小框（原型 .partner-logo-sm 36px） */
    &--grid-4 {
      height: rpx(36);
    }
  }

  &__logo {
    width: 80%;
    height: rpx(28);
    transform-origin: center;
  }

  &__name {
    padding: 0 rpx(4);
    @include text($fs-caption, 1.2, $fw-medium, $color-text-secondary);
    text-align: center;
  }
}
</style>
