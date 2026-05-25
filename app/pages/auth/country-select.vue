<!--
  HICOOL 2026 · 国家/地区选择页 —— US-020
  1:1 还原 E:\AI\summit_html_codex\country-select.html。
  白底顶栏 + 常用国家/地区分区 + A-Z 字母分组列表 + 右侧字母索引（点按滚动并吐司提示当前字母）。
  选中后经 uni.$emit(COUNTRY_SELECT_EVENT) 回传调用页（登录/注册区号选择器）再 navigateBack。
  数据来自 data/countries.ts（静态区号字典，常用 10 国 + A-Z 全球列表）。
-->
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import {
  ALPHA_GROUPS,
  COMMON_COUNTRIES,
  COUNTRY_SELECT_EVENT,
  type CountryRegion,
} from '@/data/countries'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const commonCountries = COMMON_COUNTRIES
const alphaGroups = ALPHA_GROUPS
// 索引：'*' 回到顶部（常用区）+ 各字母锚点
const indexLetters = ['*', ...ALPHA_GROUPS.map((g) => g.letter)]

const toastLetter = ref('')
const toastVisible = ref(false)
let toastTimer: ReturnType<typeof setTimeout> | null = null

function flashToast(letter: string): void {
  toastLetter.value = letter
  toastVisible.value = true
  if (toastTimer) clearTimeout(toastTimer)
  toastTimer = setTimeout(() => {
    toastVisible.value = false
  }, 800)
}

/**
 * H5 锚点滚动：用原生 scrollIntoView 最稳。
 * keep-alive 下多页共存于 DOM，页级 createSelectorQuery().select('#group-X') 在 H5 易定位失准
 * （groupTop 取到 0 → 只保留当前滚动而不跳转）。'*' 回到常用区头部。
 */
function scrollToLetterH5(letter: string): void {
  const anchor =
    letter === '*'
      ? document.querySelector('.country__section-header')
      : document.querySelector(`#group-${letter}`)
  // 注意：uni-app H5 的 uni-page-body 滚动容器【不响应】scrollIntoView 的 behavior:'smooth'（会静默不滚动）；
  // 必须用默认（即时）滚动。block:'start' 把分组头对齐到容器顶部。
  if (anchor) anchor.scrollIntoView({ block: 'start' })
}

/**
 * 小程序 / App 锚点滚动：selectorQuery 实测分组节点位置 + 当前页滚动量算出目标 scrollTop
 * （pageScrollTo 的 selector 模式在非 H5 端不稳，故手算 scrollTop）。'*' 回顶部。
 */
function scrollToLetterNative(letter: string): void {
  if (letter === '*') {
    uni.pageScrollTo({ scrollTop: 0, duration: 200 })
    return
  }
  let groupTop = 0
  let pageScroll = 0
  const query = uni.createSelectorQuery()
  query.select(`#group-${letter}`).boundingClientRect((rect) => {
    const r = Array.isArray(rect) ? rect[0] : rect
    if (r && typeof r.top === 'number') groupTop = r.top
  })
  query.selectViewport().scrollOffset((res) => {
    const o = Array.isArray(res) ? res[0] : res
    if (o && typeof o.scrollTop === 'number') pageScroll = o.scrollTop
  })
  query.exec(() => {
    uni.pageScrollTo({ scrollTop: Math.max(0, pageScroll + groupTop), duration: 200 })
  })
}

/** 点字母索引：吐司提示 + 滚动到对应分组锚点（'*' 回顶部）。按端选用滚动实现。 */
function scrollToLetter(letter: string): void {
  flashToast(letter)
  // #ifdef H5
  scrollToLetterH5(letter)
  // #endif
  // #ifndef H5
  scrollToLetterNative(letter)
  // #endif
}

/** 选中国家：回传调用页并返回。 */
function onSelect(country: CountryRegion): void {
  uni.$emit(COUNTRY_SELECT_EVENT, country)
  goBack()
}

function goBack(): void {
  uni.navigateBack({ delta: 1, fail: () => uni.switchTab({ url: '/pages/index/index' }) })
}
</script>

<template>
  <view class="country">
    <AppNavBar variant="plain" :title="t('country.navTitle')" />

    <!-- 常用区头部 -->
    <view class="country__section-header">
      <text class="country__section-title">{{ t('country.commonTitle') }}</text>
      <view
        class="country__close"
        hover-class="country__close--active"
        :hover-stay-time="80"
        @tap="goBack"
      >
        <Icon name="close" :size="18" color="#9ca3af" />
      </view>
    </view>

    <!-- 常用国家 -->
    <view class="country__list">
      <view
        v-for="(c, i) in commonCountries"
        :key="`common-${i}`"
        class="country__item"
        hover-class="country__item--active"
        :hover-stay-time="80"
        @tap="onSelect(c)"
      >
        <text class="country__name">{{ pickText(c.name, lang) }}</text>
        <text class="country__code">{{ c.code }}</text>
      </view>
    </view>

    <!-- 字母分组列表 -->
    <view v-for="g in alphaGroups" :id="`group-${g.letter}`" :key="g.letter">
      <view class="country__group-header">
        <text class="country__group-letter">{{ g.letter }}</text>
      </view>
      <view
        v-for="(c, i) in g.items"
        :key="`${g.letter}-${i}`"
        class="country__item"
        hover-class="country__item--active"
        :hover-stay-time="80"
        @tap="onSelect(c)"
      >
        <text class="country__name">{{ pickText(c.name, lang) }}</text>
        <text class="country__code">{{ c.code }}</text>
      </view>
    </view>

    <!-- 右侧字母索引 -->
    <view class="country__index">
      <text
        v-for="l in indexLetters"
        :key="l"
        class="country__index-item"
        hover-class="country__index-item--active"
        :hover-stay-time="60"
        @tap="scrollToLetter(l)"
      >{{ l }}</text>
    </view>

    <!-- 字母吐司 -->
    <view class="country__toast" :class="{ 'is-visible': toastVisible }">
      <text class="country__toast-text">{{ toastLetter }}</text>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.country {
  min-height: 100vh;
  background: $color-surface;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: $space-3 $space-4 $space-2;
  }

  &__section-title {
    @include text($fs-body, $lh-body, $fw-bold, $color-text-title);
  }

  &__close {
    display: flex;
    align-items: center;
    justify-content: center;
    width: $tap-min;
    height: $tap-min;
    margin-right: -#{$space-2};
    transition: opacity $motion-fast $ease-standard;

    &--active {
      opacity: 0.6;
    }
  }

  &__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: rpx(48);
    padding: $space-3 $space-4;
    border-bottom: $hairline;
    background: $color-surface;

    &--active {
      background: $color-bg-subtle;
    }
  }

  &__name {
    @include text($fs-h3, $lh-h3, $fw-regular, $color-text-title);
  }

  &__code {
    @include text($fs-h3, $lh-h3, $fw-regular, $color-text-tertiary);
  }

  &__group-header {
    padding: $space-2 $space-4;
    background: $color-bg-page;
  }

  &__group-letter {
    @include text($fs-body, $lh-body, $fw-bold, $color-text-title);
  }

  /* 右侧字母索引：固定贴合居中容器右侧（窄屏贴边） */
  &__index {
    position: fixed;
    top: 50%;
    right: max(4px, calc(50vw - #{$page-max-width} / 2));
    transform: translateY(-50%);
    z-index: $z-sticky;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: $space-1 0;
  }

  &__index-item {
    padding: rpx(2) $space-2;
    line-height: 1.4;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);

    &--active {
      color: $color-brand-primary;
    }
  }

  /* 字母吐司：居中黑底白字 */
  &__toast {
    position: fixed;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%) scale(0.9);
    z-index: $z-toast;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(112);
    height: rpx(112);
    border-radius: $radius-md;
    background: rgba(0, 0, 0, 0.6);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity $motion-fast $ease-standard, transform $motion-fast $ease-standard;

    &.is-visible {
      opacity: 1;
      visibility: visible;
      transform: translate(-50%, -50%) scale(1);
    }
  }

  &__toast-text {
    @include text($fs-h1, 1, $fw-bold, $color-text-inverse);
  }
}
</style>
