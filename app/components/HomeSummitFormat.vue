<!--
  HICOOL 2026 · HomeSummitFormat —— 首页「峰会活动」模块（US-027）

  原型基线：E:\AI\summit_html_codex\index_招募.html（「峰会展区」段 .format-stack）。
  1:1 还原视觉：居中分区标题 + 副标题 + 横向可滚动 Tab 条（active 渐变胶囊）+
  当前 Tab 面板（list 两列圆角条 / tags 居中胶囊片，tags 面板可含引导说明 .format-note）+
  底部场馆导览图卡片 + 「更多场馆导览」CTA（点击跳 venue-nav，US-069 未就绪时优雅降级）。
  数据驱动（SummitFormatData）：tabs 由 CMS 配置；每个 Tab 的 items 过滤 visible 显示开关
  + 按 sortOrder 升序渲染（§4.3 按排序与显隐渲染，不可变排序）；venueMap 可选。
  无任何 Tab 且无 venueMap 则整模块不渲染。

  分区标题取业务模块名「峰会活动」（i18n home.sections.summitFormat），与 AC/契约一致——
  原型该段标题文案为「峰会展区」，按「冲突时业务命名看 PRD、布局元素看原型」取模块名，
  副标题/布局 1:1 沿用原型（沿用 US-026 HomeImpact 同款取舍口径）。

  仅引 token，单位 rpx：Tab/条目浅色底与 active 渐变取自原型，无对应全局 token，
  集中具名于本组件 style（非散落裸值，沿用 HomeQuickNav/HomeHighlights 取舍）。
-->
<template>
  <view v-if="hasContent" class="summit-format">
    <view class="summit-format__header">
      <text class="summit-format__title">{{ title }}</text>
      <text class="summit-format__sub">{{ sub }}</text>
    </view>

    <view class="summit-format__stack">
      <!-- Tab 条（横向可滚动） -->
      <scroll-view v-if="tabs.length" class="summit-format__tabs" scroll-x>
        <view
          v-for="(tab, idx) in tabs"
          :key="tab.id"
          class="summit-format__tab"
          :class="{ 'summit-format__tab--active': idx === activeIndex }"
          hover-class="summit-format__tab--press"
          :hover-stay-time="80"
          @tap="activeIndex = idx"
        >
          {{ pickText(tab.name, lang) }}
        </view>
      </scroll-view>

      <!-- 当前 Tab 面板 -->
      <view v-if="activeTab" class="summit-format__panel">
        <text v-if="activeNote" class="summit-format__note">{{ activeNote }}</text>

        <view
          v-if="activeItems.length"
          class="summit-format__items"
          :class="`summit-format__items--${activeTab.display}`"
        >
          <view
            v-for="it in activeItems"
            :key="it.id"
            class="summit-format__item"
            :class="`summit-format__item--${activeTab.display}`"
          >
            <text class="summit-format__item-text">{{ it.text }}</text>
          </view>
        </view>
      </view>

      <!-- 底部场馆导览图 + CTA -->
      <view v-if="venueMap" class="summit-format__venue">
        <view
          v-if="venueMap.image"
          class="summit-format__venue-map"
          hover-class="summit-format__venue-map--press"
          :hover-stay-time="80"
          @tap="onVenue"
        >
          <AppImage :src="venueMap.image" ratio="690/360" radius="lg" />
        </view>
        <view
          class="summit-format__venue-cta"
          hover-class="summit-format__venue-cta--press"
          :hover-stay-time="80"
          @tap="onVenue"
        >
          <text class="summit-format__venue-cta-text">{{ venueMoreText }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppImage from './AppImage.vue'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { Lang, SummitFormatData, SummitFormatTab } from '@/types'

interface Props {
  data: SummitFormatData
  lang: Lang
}

interface ItemView {
  id: string
  text: string
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.summitFormat'))
const sub = computed(() => t('home.sectionSubs.summitFormat'))
const venueMoreText = computed(() => t('home.summitVenueMore'))

const tabs = computed<SummitFormatTab[]>(() => props.data.tabs)
const venueMap = computed(() => props.data.venueMap)

const activeIndex = ref(0)
/** 当前 Tab（activeIndex 越界时回退首个，避免 tabs 变化后空指针）。 */
const activeTab = computed<SummitFormatTab | undefined>(
  () => tabs.value[activeIndex.value] ?? tabs.value[0],
)
const activeNote = computed(() => pickText(activeTab.value?.note, props.lang))

/** 当前 Tab 的可见条目：过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）。 */
const activeItems = computed<ItemView[]>(() => {
  const tab = activeTab.value
  if (!tab) return []
  return tab.items
    .filter((it) => it.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((it) => ({ id: it.id, text: pickText(it.title, props.lang) }))
})

const hasContent = computed(() => tabs.value.length > 0 || !!venueMap.value)

function onVenue(): void {
  if (venueMap.value) navigateToLink(venueMap.value.link, t('home.comingSoon'))
}
</script>

<style lang="scss" scoped>
/* Tab/条目浅色底与 active 渐变：取自原型 .format-tab(.active)/.format-list/.format-tag，
   无对应全局 token，集中具名于此（非散落裸值，沿用 HomeQuickNav 取舍口径）。 */
$sf-chip-bg: rgba(79, 70, 229, 0.06);
$sf-chip-border: rgba(79, 70, 229, 0.08);
$sf-tab-border: rgba(79, 70, 229, 0.12);
$sf-tag-bg: #f3f4ff;
$sf-tag-border: rgba(79, 70, 229, 0.12);
$sf-active-shadow: 0 8px 16px rgba(79, 70, 229, 0.18);
$sf-map-shadow: 0 10px 24px rgba(79, 70, 229, 0.08);

.summit-format {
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

  &__stack {
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }

  /* 横向可滚动 Tab 条 */
  &__tabs {
    white-space: nowrap;
  }

  &__tab {
    display: inline-block;
    margin-right: $space-2;
    padding: $space-2 $space-3;
    border-radius: $radius-pill;
    border: $border-width solid $sf-tab-border;
    background: $color-text-inverse;
    transition: transform $motion-fast $ease-standard;
    @include text($fs-caption, 1, $fw-bold, $color-brand-primary);

    &--active {
      background: $gradient-brand;
      border-color: transparent;
      color: $color-text-inverse;
      box-shadow: $sf-active-shadow;
    }

    &--press {
      transform: scale(0.96);
    }
  }

  &__note {
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
  }

  /* list：两列圆角条；tags：两列居中胶囊片 */
  &__items {
    display: grid;
    gap: $space-2;

    &--list {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    &--tags {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: $space-3;
    }
  }

  &__item {
    &--list {
      padding: $space-2 $space-3;
      border-radius: $radius-md;
      background: $sf-chip-bg;
      border: $border-width solid $sf-chip-border;

      .summit-format__item-text {
        @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
      }
    }

    &--tags {
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: rpx(36);
      padding: $space-2 $space-3;
      border-radius: $radius-pill;
      background: $sf-tag-bg;
      border: $border-width solid $sf-tag-border;

      .summit-format__item-text {
        @include text($fs-caption, 1.2, $fw-medium, $color-text-secondary);
        text-align: center;
      }
    }
  }

  /* 底部场馆导览图 + CTA */
  &__venue {
    margin-top: $space-2;
  }

  &__venue-map {
    border-radius: $radius-lg;
    overflow: hidden;
    border: $border-width solid $sf-tab-border;
    box-shadow: $sf-map-shadow;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.99);
    }
  }

  &__venue-cta {
    margin-top: $space-4;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }

  &__venue-cta-text {
    display: block;
    text-align: center;
    letter-spacing: 0.08em;
    @include text($fs-body, $lh-body, $fw-bold, $color-brand-primary);
  }
}
</style>
