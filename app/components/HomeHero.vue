<!--
  HICOOL 2026 · HomeHero —— 首页 Hero 头图模块（US-025）

  原型基线：E:\AI\summit_html_codex\index_招募.html（.hero-banner 区块）。
  1:1 还原：品牌渐变背景 + 右上同心圆装饰 + 左对齐内容（主标题 / 英文副标题 / 日期 / 地点）。
  数据驱动（HeroData）：标题/副标题/日期/地点/背景/装饰图均由 CMS 配置；
  宣传期可配置展示单个 CTA 按钮（overrides[promotion].data.cta.visible，原型宣传版 .hero-btns）。

  视觉：背景与装饰可由 CMS 覆盖 —— background 为渐变/色值则直接用，为图片 URL 则作背景图；
  decorImage（CMS 上传的装饰图）作淡背景纹理叠加，同心圆装饰始终保留（原型签名元素）。
  仅引 token，单位 rpx，CTA 按压态 + 过渡。
-->
<template>
  <view class="hero" :style="heroStyle">
    <!-- CMS 装饰图：作淡背景纹理叠加（不喧宾夺主），保留原型同心圆装饰 -->
    <view v-if="decorUrl" class="hero__bg-decor" :style="{ backgroundImage: `url(${decorUrl})` }" />
    <!-- 原型签名装饰：右上同心圆 -->
    <view class="hero__deco" aria-hidden="true">
      <view class="hero__circle hero__circle--outer" />
      <view class="hero__circle hero__circle--inner" />
    </view>

    <view class="hero__content">
      <text class="hero__title">{{ title }}</text>
      <text v-if="subtitle" class="hero__subtitle">{{ subtitle }}</text>
      <text class="hero__meta">{{ date }}</text>
      <text class="hero__meta">{{ location }}</text>

      <!-- 宣传期 CTA（数据驱动，visible 才展示；原型宣传版主按钮 .btn-solid 白底品牌字） -->
      <view
        v-if="showCta"
        class="hero__cta"
        hover-class="hero__cta--active"
        :hover-stay-time="80"
        @tap="onCta"
      >
        <text class="hero__cta-text">{{ ctaText }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { HeroData, Lang } from '@/types'

interface Props {
  data: HeroData
  lang: Lang
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => pickText(props.data.title, props.lang))
const subtitle = computed(() => pickText(props.data.subtitle, props.lang))
const date = computed(() => pickText(props.data.date, props.lang))
const location = computed(() => pickText(props.data.location, props.lang))

/** 判定背景/装饰是否为图片 URL（http(s) 或站内绝对路径）。 */
function isImageUrl(v: string | undefined): v is string {
  return !!v && (v.startsWith('http') || v.startsWith('/'))
}

/** background 为图片则作背景图；为渐变/色值则直接用；缺省回退品牌渐变（见 .hero 默认）。 */
const heroStyle = computed(() => {
  const bg = props.data.background
  if (!bg) return {}
  if (isImageUrl(bg)) {
    return { backgroundImage: `url(${bg})`, backgroundSize: 'cover', backgroundPosition: 'center' }
  }
  return { background: bg }
})

const decorUrl = computed(() => (isImageUrl(props.data.decorImage) ? props.data.decorImage : ''))

const showCta = computed(() => !!(props.data.cta && props.data.cta.visible))
const ctaText = computed(() => pickText(props.data.cta?.text, props.lang))

function onCta(): void {
  navigateToLink(props.data.cta?.link, t('home.comingSoon'))
}
</script>

<style lang="scss" scoped>
.hero {
  position: relative;
  overflow: hidden;
  min-height: rpx(200);
  display: flex;
  align-items: center;
  /* 缺省背景：品牌渐变（CMS 配置 background 时由内联 style 覆盖） */
  background: $gradient-brand;
  padding: $space-8 $space-6 $space-6;

  /* CMS 装饰图：淡纹理叠加，铺满 hero，置于渐变之上、内容之下 */
  &__bg-decor {
    position: absolute;
    inset: 0;
    background-size: cover;
    background-position: center;
    opacity: 0.16;
    pointer-events: none;
  }

  /* 原型签名装饰：右上同心圆 */
  &__deco {
    position: absolute;
    top: rpx(-20);
    right: rpx(-12);
    width: rpx(170);
    height: rpx(170);
    pointer-events: none;
  }

  &__circle {
    position: absolute;
    border-radius: $radius-pill;

    &--outer {
      width: rpx(170);
      height: rpx(170);
      top: 0;
      right: 0;
      background: rgba(255, 255, 255, 0.08);
    }

    &--inner {
      width: rpx(116);
      height: rpx(116);
      top: rpx(27);
      right: rpx(27);
      background: rgba(70, 23, 210, 0.34);
    }
  }

  &__content {
    position: relative;
    z-index: 1;
    max-width: rpx(500);
    display: flex;
    flex-direction: column;
  }

  &__title {
    @include text($fs-display, $lh-display, $fw-bold, $color-text-inverse);
    letter-spacing: -0.5px;
    margin-bottom: $space-2;
  }

  &__subtitle {
    @include text($fs-caption, $lh-caption, $fw-bold, $color-text-inverse);
    letter-spacing: 1px;
    margin-bottom: $space-2;
  }

  &__meta {
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-inverse);
    opacity: 0.92;
  }

  /* 宣传期 CTA：白底品牌字胶囊按钮（原型 .btn-solid） */
  &__cta {
    align-self: flex-start;
    margin-top: $space-5;
    min-height: $tap-min;
    padding: 0 $space-6;
    display: flex;
    align-items: center;
    justify-content: center;
    background: $color-surface;
    border-radius: $radius-btn;
    box-shadow: $elev-1;
    transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

    &--active {
      transform: scale(0.97);
      opacity: 0.92;
    }
  }

  &__cta-text {
    @include text($fs-body, $lh-body, $fw-bold, $color-brand-primary);
  }
}
</style>
