<!--
  HICOOL 2026 · HomeMedia —— 首页「媒体报道」模块（US-028）

  原型基线：E:\AI\summit_html_codex\index_招募.html（「媒体报道」段 .media-section + .video-placeholder + .global-light-card）。
  1:1 还原视觉：居中分区标题（无副标题，原型 header 仅 .section-title）+
  品牌渐变「媒体传播」数据卡（.media-section：内嵌「媒体传播」小标 + 传播数据组，3 列网格、每满 3 项以发丝线分隔）+
  2 张图卡（视频卡：品牌渐变底 + 播放按钮 + 标题置顶；图文卡：图片裁切 + 暗色蒙版 + 底部标题/文案，原型「点亮全球」）。
  数据驱动（MediaData）：stats 过滤 visible + 按 sortOrder 升序；cards 过滤 visible + 按 sortOrder 升序
  （§4.3「按 sort_order 与显示开关渲染」，不可变排序）；图卡仅在配置 link 时可点（视频卡可点、图文卡静态——数据驱动且与原型一致）。
  无任何可见 stats 且无可见 cards 则整模块不渲染。

  仅引 token，单位 rpx：数据卡渐变底走 $gradient-brand；图片可读性所需的暗色蒙版、白字阴影、
  发丝线分隔色无对应全局 token，集中具名于本组件 style（非散落裸值，沿用 HomeHighlights/HomeImpact 取舍口径）。
-->
<template>
  <view v-if="hasContent" class="media">
    <view class="media__header">
      <text class="media__title">{{ title }}</text>
    </view>

    <!-- 传播数据组（品牌渐变卡） -->
    <view v-if="statRows.length" class="media__panel">
      <text class="media__panel-title">{{ statsTitle }}</text>
      <template v-for="(row, ri) in statRows" :key="ri">
        <view v-if="ri > 0" class="media__panel-divider" />
        <view class="media__stats">
          <view v-for="s in row" :key="s.id" class="media__stat">
            <text class="media__stat-num">{{ s.value }}</text>
            <text class="media__stat-label">{{ s.label }}</text>
          </view>
        </view>
      </template>
    </view>

    <!-- 图卡（视频卡 + 点亮全球图文卡） -->
    <view v-if="cards.length" class="media__cards">
      <view
        v-for="card in cards"
        :key="card.id"
        class="media__card"
        :class="{
          'media__card--video': card.video,
          'media__card--image': !card.video,
          'media__card--no-image': !card.image,
          'media__card--press': card.link,
        }"
        :style="cardBgStyle(card)"
        :hover-class="card.link ? 'media__card--pressed' : ''"
        :hover-stay-time="80"
        @tap="onCard(card)"
      >
        <view v-if="card.image" class="media__card-mask" />
        <view v-if="card.video" class="media__card-play">
          <view class="media__card-play-tri" />
        </view>
        <view class="media__card-content">
          <text class="media__card-title">{{ card.title }}</text>
          <text v-if="card.desc" class="media__card-desc">{{ card.desc }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { Lang, MediaData } from '@/types'

interface Props {
  data: MediaData
  lang: Lang
}

interface StatView {
  id: string
  value: string
  label: string
}
interface CardView {
  id: string
  title: string
  desc: string
  image: string
  video: boolean
  link: string
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.media'))
const statsTitle = computed(() => t('home.mediaStatsTitle'))

/** 传播数据：过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）。 */
const stats = computed<StatView[]>(() =>
  (props.data.stats ?? [])
    .filter((s) => s.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((s) => ({ id: s.id, value: s.value, label: pickText(s.label, props.lang) })),
)

/** 数据按 3 列分行（原型每行 3 项、行间发丝线分隔）；适配任意可见数量。 */
const statRows = computed<StatView[][]>(() => {
  const rows: StatView[][] = []
  for (let i = 0; i < stats.value.length; i += 3) rows.push(stats.value.slice(i, i + 3))
  return rows
})

/** 图卡：过滤 visible 显示开关 + 按 sortOrder 升序（不可变排序）。 */
const cards = computed<CardView[]>(() =>
  props.data.cards
    .filter((c) => c.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((c) => ({
      id: c.id,
      title: pickText(c.title, props.lang),
      desc: pickText(c.desc, props.lang),
      image: c.image || '',
      video: !!c.video,
      link: c.link || '',
    })),
)

const hasContent = computed(() => stats.value.length > 0 || cards.value.length > 0)

/** 有封面图的卡片用图片作背景裁切（object-fit:cover 等效）；无图卡走 --no-image 渐变底（见 style）。 */
function cardBgStyle(card: CardView): Record<string, string> {
  if (!card.image) return {}
  return {
    backgroundImage: `url(${card.image})`,
    backgroundSize: 'cover',
    backgroundPosition: 'center top',
  }
}

/** 配置 link 的卡片可点（视频卡跳播放/详情）；未就绪页优雅降级为「敬请期待」轻提示。 */
function onCard(card: CardView): void {
  if (card.link) navigateToLink(card.link, t('home.comingSoon'))
}
</script>

<style lang="scss" scoped>
/* 渐变卡内发丝线、图片可读性蒙版与白字阴影、播放按钮三角：无对应全局 token，集中具名于此（非散落裸值）。 */
$media-panel-shadow: 0 8px 24px rgba(79, 70, 229, 0.28);
$media-panel-divider: rgba(255, 255, 255, 0.15);
$media-stat-label: rgba(255, 255, 255, 0.75);
$media-mask: linear-gradient(
  180deg,
  rgba(17, 24, 39, 0.12) 0%,
  rgba(17, 24, 39, 0.36) 48%,
  rgba(17, 24, 39, 0.72) 100%
);
$media-text-shadow: 0 1px 3px rgba(0, 0, 0, 0.28);
$media-play-shadow: 0 4px 16px rgba(0, 0, 0, 0.2);

.media {
  padding: $space-5 $page-padding;

  &__header {
    margin-bottom: $space-4;
    text-align: center;
  }

  &__title {
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  /* 传播数据组（品牌渐变卡） */
  &__panel {
    padding: $space-4;
    border-radius: $radius-lg;
    background: $gradient-brand;
    box-shadow: $media-panel-shadow;
  }

  &__panel-title {
    display: block;
    margin-bottom: $space-4;
    @include text($fs-body, $lh-body, $fw-bold, $color-text-inverse);
  }

  &__panel-divider {
    height: $border-width;
    background: $media-panel-divider;
    margin: $space-3 0;
  }

  &__stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: $space-3;
  }

  &__stat {
    text-align: center;
  }

  &__stat-num {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-inverse);
  }

  &__stat-label {
    @include text($fs-caption, $lh-caption, $fw-regular, $media-stat-label);
  }

  /* 图卡堆叠 */
  &__cards {
    display: flex;
    flex-direction: column;
    gap: $space-3;
    margin-top: $space-3;
  }

  &__card {
    position: relative;
    overflow: hidden;
    min-height: rpx(180);
    border-radius: $radius-lg;
    box-shadow: $elev-2;
    background-color: $color-bg-page;
    background-repeat: no-repeat;
    display: flex;

    /* 无图回退（视频卡 / 缺图）：品牌渐变底，白字与播放按钮可读 */
    &--no-image {
      background: $gradient-brand;
    }

    /* 图文卡：内容靠底（原型 .global-light-content） */
    &--image .media__card-content {
      align-self: flex-end;
    }

    /* 视频卡：内容置顶（原型 .video-title） */
    &--video .media__card-content {
      align-self: flex-start;
    }

    &--press {
      transition: transform $motion-fast $ease-standard;
    }

    &--pressed {
      transform: scale(0.99);
    }
  }

  &__card-mask {
    position: absolute;
    inset: 0;
    background: $media-mask;
    pointer-events: none;
  }

  /* 播放按钮（白圆 + 实心三角，原型 .play-btn） */
  &__card-play {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    z-index: 2;
    width: rpx(52);
    height: rpx(52);
    border-radius: 50%;
    background: $color-text-inverse;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: $media-play-shadow;
  }

  &__card-play-tri {
    width: 0;
    height: 0;
    border-style: solid;
    border-width: rpx(8) 0 rpx(8) rpx(16);
    border-color: transparent transparent transparent $color-brand-primary;
    margin-left: rpx(3);
  }

  &__card-content {
    position: relative;
    z-index: 1;
    padding: $space-4;
    display: flex;
    flex-direction: column;
  }

  &__card-title {
    @include text($fs-body, $lh-h3, $fw-bold, $color-text-inverse);
    text-shadow: $media-text-shadow;
  }

  &__card-desc {
    margin-top: $space-2;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-inverse);
    text-shadow: $media-text-shadow;
  }
}
</style>
