<!--
  HICOOL 2026 · HomeImpact —— 首页「峰会影响力」模块（US-026）

  原型基线：E:\AI\summit_html_codex\index_招募.html（.section-impact 的 .impact-panel）。
  1:1 还原视觉：居中分区标题 + 副标题 + 简介文案段 + 6 数据卡（3×2 网格）+
  赛道副标题 + 12 大核心方向赛道列表（2 列，带 01..12 序号点）。
  数据驱动（ImpactData）：note / stats / tracks 均由 CMS 配置；stats / tracks 均过滤 visible 显示开关
  + 按 sortOrder 升序渲染（§4.3 按排序与显隐渲染）；stats 的 value 末尾单位（㎡ / +）解析为小字
  （原型 .stat-card-num span）；赛道序号 01.. 由过滤排序后的展示位置生成。
  无任何可见内容（note 空 且 stats/tracks 无可见项）则整模块不渲染。

  分区标题取业务模块名「峰会影响力」（i18n home.sections.impact），与 PRD/契约一致——
  原型该面板标题文案为「展馆导览」（疑为原型笔误，真正的场馆导览图在其后「峰会展区」段），
  按「冲突时业务行为/命名看 PRD、布局元素看原型」取模块名，副标题/布局 1:1 沿用原型。

  仅引 token，单位 rpx：数据卡浅色渐变底无对应全局 token，集中具名于本组件 style（非散落裸值）。
-->
<template>
  <view v-if="hasContent" class="impact">
    <view class="impact__header">
      <text class="impact__title">{{ title }}</text>
      <text class="impact__sub">{{ sub }}</text>
    </view>

    <view class="impact__panel">
      <text v-if="note" class="impact__note">{{ note }}</text>

      <!-- 6 数据卡（3×2） -->
      <view v-if="stats.length" class="impact__stats">
        <view v-for="s in stats" :key="s.id" class="impact__stat">
          <view class="impact__stat-num">
            <text>{{ s.num }}</text>
            <text v-if="s.unit" class="impact__stat-unit">{{ s.unit }}</text>
          </view>
          <text class="impact__stat-label">{{ s.label }}</text>
        </view>
      </view>

      <!-- 赛道列表（2 列，带 01..12 序号） -->
      <template v-if="tracks.length">
        <text class="impact__track-sub">{{ trackSub }}</text>
        <view class="impact__tracks">
          <view v-for="tk in tracks" :key="tk.no" class="impact__track">
            <text class="impact__track-no">{{ tk.no }}</text>
            <text class="impact__track-text">{{ tk.text }}</text>
          </view>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import type { ImpactData, Lang } from '@/types'

interface Props {
  data: ImpactData
  lang: Lang
}

interface StatView {
  id: string
  num: string
  unit: string
  label: string
}
interface TrackView {
  no: string
  text: string
}

const props = defineProps<Props>()
const { t } = useI18n()

const title = computed(() => t('home.sections.impact'))
const sub = computed(() => t('home.sectionSubs.impact'))
const trackSub = computed(() => t('home.impactTrackSub'))

const note = computed(() => pickText(props.data.note, props.lang))

/**
 * 数据卡：过滤 visible 显示开关 + 按 sortOrder 升序（slice 拷贝避免 mutate props）；
 * 拆分 value 为「数字主体 + 末尾单位」（原型大字数字 + 小字单位 ㎡ / +）。
 */
const stats = computed<StatView[]>(() =>
  props.data.stats
    .filter((s) => s.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((s) => {
      const matched = /^([\d.,]+)(.*)$/.exec(s.value)
      return {
        id: s.id,
        num: matched ? matched[1] : s.value,
        unit: matched ? matched[2] : '',
        label: pickText(s.label, props.lang),
      }
    }),
)

/**
 * 赛道列表：过滤 visible 显示开关 + 按 sortOrder 升序（不可变排序）；
 * 序号 01..n 由【展示位置】生成（过滤+排序后的下标，无独立序号字段）。
 */
const tracks = computed<TrackView[]>(() =>
  props.data.tracks
    .filter((tk) => tk.visible)
    .slice()
    .sort((a, b) => a.sortOrder - b.sortOrder)
    .map((tk, i) => ({
      no: String(i + 1).padStart(2, '0'),
      text: pickText(tk.text, props.lang),
    })),
)

const hasContent = computed(() => !!note.value || stats.value.length > 0 || tracks.value.length > 0)
</script>

<style lang="scss" scoped>
/* 数据卡浅色渐变底：取自原型 .stat-card，无对应全局 token，集中具名于此（非散落裸值）。 */
$impact-stat-bg: linear-gradient(135deg, #f8f7ff, #f0f4ff);

.impact {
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

  &__note {
    display: block;
    padding: 0 $space-1;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
  }

  /* 6 数据卡（3×2） */
  &__stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: $space-3;
    margin-top: $space-4;
  }

  &__stat {
    padding: $space-4 $space-2;
    text-align: center;
    border-radius: $radius-lg;
    background: $impact-stat-bg;
    border: $border-width solid rgba($color-brand-primary, 0.08);
    box-shadow: $elev-1;
  }

  &__stat-num {
    @include text($fs-h1, $lh-display, $fw-bold, $color-brand-primary);
    margin-bottom: $space-2;
    letter-spacing: -0.02em;
  }

  &__stat-unit {
    @include text($fs-caption, $lh-caption, $fw-bold, $color-brand-primary);
    margin-left: 1px;
  }

  &__stat-label {
    @include text($fs-caption, $lh-caption, $fw-semibold, $color-text-secondary);
  }

  /* 赛道列表（2 列） */
  &__track-sub {
    display: block;
    text-align: center;
    margin: $space-4 0 $space-3;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-secondary);
  }

  &__tracks {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: $space-3 $space-4;
  }

  &__track {
    display: flex;
    align-items: flex-start;
    gap: $space-2;
  }

  &__track-no {
    flex: 0 0 auto;
    min-width: rpx(20);
    @include text($fs-caption, $lh-body, $fw-bold, $color-brand-primary);
  }

  &__track-text {
    flex: 1;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
    @include ellipsis;
  }
}
</style>
