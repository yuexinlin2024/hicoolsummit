<!--
  HICOOL 2026 · 峰会合作入口页（US-065）

  原型基线：E:\AI\summit_html_codex\cooperation.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「峰会合作」（非 tab 页，自「我的」navigateTo 进入，保留返回箭头）；
    原型右侧的「更多/信息」装饰图标无功能 → 不渲染（沿用「不臆造无功能控件」口径）；
    原型底部 4 项假底栏不渲染（非 tab 页，同登录/详情口径）。
  - Hero 品牌卡（浅靛渐变 + 静态品牌文案，1:1 还原 .hero-card）。
  - 合作选项列表：聚合 4 入口（成为峰会展商 / 参加项目路演 / 发布新产品 / 成为合作伙伴），
    每个入口 = 彩色图标贴片 + 标题 + 简要说明 + 右箭头；点击进对应申请页。

  业务行为（以 PRD/AC 为准）：
  - 4 入口配置（显隐/排序/zh-en 文案）由后台驱动（G1）：经 getCooperationEntries 拉取，
    service 已按 visible 过滤 + sortOrder 升序，页面只渲染。翻 VITE_USE_MOCK=false 即接真后端。
  - 入口跳转走 navigateToLink 优雅降级：目标申请页（US-066/067）未建时提示「敬请期待」。
  - 三态：加载骨架 / 接口失败可重试 / 无可见入口空态（dev 预览 VITE_MOCK_SCENARIO=empty|error）。
-->
<script setup lang="ts">
import { computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useCooperationEntries } from '@/composables/useCooperationEntries'
import { navigateToLink } from '@/utils/nav'
import { pickText } from '@/utils/lang'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, entries, isEmpty, load } = useCooperationEntries()

function onEntry(link: string): void {
  navigateToLink(link, t('cooperation.comingSoon'))
}

onLoad(() => {
  load()
})
</script>

<template>
  <view class="coop">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；原型「更多/信息」装饰图标不渲染） -->
    <AppNavBar :title="t('cooperation.navTitle')" />

    <!-- Hero 品牌卡 -->
    <view class="coop-hero">
      <text class="coop-hero__title">{{ t('cooperation.heroTitle') }}</text>
      <text class="coop-hero__year">{{ t('cooperation.heroYear') }}</text>
      <view class="coop-hero__spacer" />
      <text class="coop-hero__en">{{ t('cooperation.heroEn') }}</text>
      <text class="coop-hero__date">{{ t('cooperation.heroDate') }}</text>
    </view>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="coop__loading">
      <Skeleton variant="card" :count="1" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('cooperation.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 无可见入口：空态 -->
    <view v-else-if="isEmpty" class="coop__empty">
      <EmptyState :text="t('cooperation.empty')" />
    </view>

    <!-- 合作选项列表 -->
    <view v-else class="coop-list">
      <view
        v-for="entry in entries"
        :key="entry.type"
        class="coop-item"
        hover-class="coop-item--press"
        :hover-stay-time="80"
        @tap="onEntry(entry.link)"
      >
        <view class="coop-item__icon" :class="'coop-item__icon--' + entry.type">
          <Icon :name="entry.icon || 'cooperation'" :size="20" />
        </view>
        <view class="coop-item__text">
          <text class="coop-item__title">{{ pickText(entry.title, lang) }}</text>
          <text v-if="entry.desc" class="coop-item__desc">{{ pickText(entry.desc, lang) }}</text>
        </view>
        <Icon name="arrowRight" :size="16" color="#d1d5db" />
      </view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
/* Hero 浅靛渐变：原型一次性装饰渐变，无对应全局 token → 组件内具名常量（沿用 quickNav/impact 取舍） */
$coop-hero-gradient: linear-gradient(135deg, #6366f1 0%, #818cf8 50%, #a5b4fc 100%);

.coop {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__loading {
    padding: $space-3 rpx(14) 0;
  }

  &__empty {
    padding-top: $space-8;
  }
}

/* Hero 品牌卡 */
.coop-hero {
  margin: rpx(14) rpx(14) 0;
  padding: $space-6 $space-5 $space-5;
  border-radius: $radius-lg;
  background: $coop-hero-gradient;
  overflow: hidden;

  &__title {
    display: block;
    @include text($fs-h1, 1.2, $fw-bold, $color-text-inverse);
  }

  &__year {
    display: block;
    margin-top: rpx(2);
    @include text(rpx(28), 1.2, $fw-bold, $color-text-inverse);
  }

  &__spacer {
    height: $space-3;
  }

  &__en {
    display: block;
    letter-spacing: 0.5px;
    @include text($fs-caption, 1.4, $fw-regular, rgba($color-text-inverse, 0.75));
  }

  &__date {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, 1.4, $fw-regular, rgba($color-text-inverse, 0.65));
  }
}

/* 合作选项列表 */
.coop-list {
  margin: $space-3 rpx(14) 0;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
  overflow: hidden;
}

.coop-item {
  display: flex;
  align-items: center;
  padding: $space-4;

  & + & {
    border-top: $hairline;
  }

  &--press {
    background: $color-bg-subtle;
  }

  &__icon {
    flex-shrink: 0;
    width: rpx(40);
    height: rpx(40);
    margin-right: rpx(14);
    border-radius: $radius-sm;
    display: flex;
    align-items: center;
    justify-content: center;

    /* 各入口配色取自原型逐项 tint（映射设计 token 语义色，非裸值） */
    &--become_exhibitor {
      background: rgba($color-brand-primary, 0.1);
      color: $color-brand-primary;
    }

    &--roadshow {
      background: rgba($color-success, 0.1);
      color: $color-success;
    }

    &--product {
      background: rgba($color-error, 0.1);
      color: $color-error;
    }

    &--sponsor {
      background: rgba($color-warning, 0.1);
      color: $color-warning;
    }
  }

  &__text {
    flex: 1;
    min-width: 0;
  }

  &__title {
    display: block;
    @include text($fs-h3, 1.4, $fw-semibold, $color-text-title);
  }

  &__desc {
    display: block;
    margin-top: rpx(3);
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }
}
</style>
