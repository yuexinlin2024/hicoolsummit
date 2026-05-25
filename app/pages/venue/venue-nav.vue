<!--
  HICOOL 2026 · 场馆导览页（US-069）

  原型基线：E:\AI\summit_html_codex\venue-nav.html（逐区块/控件/状态/交互/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「场馆导览」（非 tab 页，自首页快捷入口/峰会展区「更多场馆导览」navigateTo 进入，保留返回箭头）。
  - 主 Tab（sticky）：场馆导览 / 餐饮信息 / 周边酒店 / 展馆服务。
  - 场馆导览面板：搜索框（关键词高亮命中标记+滚动定位，无命中 Toast）+ 三张地图（总览图/A1馆/A2馆），
    每图自带图例筛选栏（单选/再点取消）+ 图片底图 + 热点圆点(emoji+标签)/区域矩形(名称) 标记。
  - 餐饮信息：馆内/馆外切换 + 餐饮卡（图标 + 名称 + 楼层/距离·时段·电话）。
  - 周边酒店：酒店卡（缩略图 + 名称/距离·价位/地址 + 外部导航按端适配）。
  - 展馆服务：服务项（图标 + 名称 + 说明 + 箭头），点击导航降级提示。

  业务行为（以 PRD/AC 为准）：
  - 数据走 getVenueConfig（CMS 驱动：地图底图/图例/标记坐标 + 餐饮 + 酒店 + 服务）；翻 VITE_USE_MOCK=false 即接真后端。
  - 无定位权限仍可浏览：本页不请求定位、不展示「我的位置」标记（标记均为后台配置的固定点位）。
  - 外部导航按端适配：H5 打开高德检索 URL；小程序/App 走端能力（本期降级 Toast，真实经 US-013 适配层）。
  - 原型「楼层切换 / 定位·缩放控件 / 交通指引」无对应控件（馆区切换 = 三图竖排）→ 不臆造原型外元素；
    交通指引/馆内设施距离+导航由 venue-service（US-070）承载（AC 文本是补充，布局元素以原型为准）。
  - 三态：加载骨架 / 接口失败可重试（dev VITE_MOCK_SCENARIO=error）/ 无场馆信息空态（=empty）。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, watch } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useVenueNav, type VenueTab, type DiningGroup } from '@/composables/useVenueNav'
import { pickText } from '@/utils/lang'
import type { Lang, VenueMarker } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  isEmpty,
  activeTab,
  keyword,
  diningGroup,
  maps,
  hotels,
  services,
  firstMatchedMapId,
  diningOf,
  load,
  searchMarkers,
  clearSearch,
  toggleFilter,
  isLegendActive,
  markerShown,
} = useVenueNav()

const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.show = false
  nextTick(() => {
    toast.msg = msg
    toast.show = true
  })
}

function switchTab(tab: VenueTab): void {
  activeTab.value = tab
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
}

function switchDining(group: DiningGroup): void {
  diningGroup.value = group
}

/** hotspot 中心定位 / zone 左上角锚点 + 尺寸（百分比内联）。 */
function markerStyle(mk: VenueMarker): Record<string, string> {
  const style: Record<string, string> = { top: `${mk.top}%`, left: `${mk.left}%` }
  if (mk.kind === 'zone') {
    if (mk.width != null) style.width = `${mk.width}%`
    if (mk.height != null) style.height = `${mk.height}%`
  }
  return style
}

/** 搜索后滚动到首个命中标记所在地图。 */
function scrollToFirstMatch(): void {
  const id = firstMatchedMapId.value
  if (!id) return
  const sel = `#venue-map-${id}`
  // #ifdef H5
  const el = typeof document !== 'undefined' ? document.querySelector(sel) : null
  if (el) (el as HTMLElement).scrollIntoView({ block: 'start' })
  // #endif
  // #ifndef H5
  const pickNode = (r: UniApp.NodeInfo | UniApp.NodeInfo[]): UniApp.NodeInfo =>
    Array.isArray(r) ? r[0] : r
  uni
    .createSelectorQuery()
    .select(sel)
    .boundingClientRect((rect: UniApp.NodeInfo | UniApp.NodeInfo[]) => {
      const node = pickNode(rect)
      uni
        .createSelectorQuery()
        .selectViewport()
        .scrollOffset((view: UniApp.NodeInfo | UniApp.NodeInfo[]) => {
          const top = (node?.top ?? 0) + (pickNode(view)?.scrollTop ?? 0)
          uni.pageScrollTo({ scrollTop: top, duration: 200 })
        })
        .exec()
    })
    .exec()
  // #endif
}

// 关键词变化 → 重算命中；无命中提示，有命中滚动定位。
watch(keyword, () => {
  searchMarkers()
  const kw = keyword.value.trim()
  if (!kw) return
  if (firstMatchedMapId.value) {
    nextTick(scrollToFirstMatch)
  } else {
    showToast(t('venueNav.noResult'))
  }
})

function onClear(): void {
  clearSearch()
}

/** 酒店外部导航：H5 打开高德检索；其他端降级 Toast（真实经 US-013 适配层）。 */
function onHotelNav(navKeyword: string): void {
  // #ifdef H5
  if (typeof window !== 'undefined') {
    window.open(`https://uri.amap.com/search?keyword=${encodeURIComponent(navKeyword)}`, '_blank')
    return
  }
  // #endif
  showToast(t('venueNav.navComingSoon'))
}

/** 展馆服务导航降级（医疗急救/失物招领/联系会务定位属端能力，本期 Toast 降级）。 */
function onService(): void {
  showToast(t('venueNav.navComingSoon'))
}

/** AI 助手浮球 → 助手会话页（未就绪降级提示）。 */
function goAssistant(): void {
  uni.navigateTo({
    url: '/pages/assistant/assistant',
    fail: () => showToast(t('venueNav.navComingSoon')),
  })
}

onLoad(() => {
  load()
})
</script>

<template>
  <view class="venue">
    <AppNavBar :title="t('venueNav.navTitle')" />

    <!-- 主 Tab -->
    <view class="venue-tabs">
      <view
        v-for="tab in (['nav', 'dining', 'hotel', 'svc'] as VenueTab[])"
        :key="tab"
        class="venue-tabs__item"
        :class="{ 'venue-tabs__item--active': activeTab === tab }"
        hover-class="venue-tabs__item--press"
        :hover-stay-time="60"
        @tap="switchTab(tab)"
      >
        {{ t('venueNav.tab.' + tab) }}
      </view>
    </view>

    <!-- 加载骨架 -->
    <view v-if="loading" class="venue__state">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('venueNav.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 无场馆信息：空态 -->
    <view v-else-if="isEmpty" class="venue__state">
      <EmptyState :text="t('venueNav.empty')" />
    </view>

    <template v-else>
      <!-- ===== 场馆导览面板 ===== -->
      <view v-show="activeTab === 'nav'" class="panel">
        <!-- 搜索框 -->
        <view class="search-bar">
          <view class="search-wrap">
            <Icon name="search" :size="16" color="#9ca3af" />
            <input
              v-model="keyword"
              class="search-input"
              type="text"
              :placeholder="t('venueNav.searchPlaceholder')"
              placeholder-class="search-input__ph"
              confirm-type="search"
            />
            <view
              v-if="keyword"
              class="search-clear"
              hover-class="search-clear--press"
              @tap="onClear"
            >
              <Icon name="close" :size="10" color="#ffffff" />
            </view>
          </view>
        </view>

        <!-- 地图（总览图 / A1馆 / A2馆） -->
        <view
          v-for="map in maps"
          :id="'venue-map-' + map.id"
          :key="map.id"
          class="map-section"
        >
          <view class="map-title">
            <text class="map-title__text">{{ pickText(map.title, lang) }}</text>
            <text class="map-title__badge" :style="{ background: map.badge.color }">
              {{ pickText(map.badge.text, lang) }}
            </text>
          </view>

          <!-- 图例筛选栏 -->
          <view class="legend-bar">
            <view
              v-for="lg in map.legends"
              :key="lg.filter"
              class="legend-btn"
              :class="{ 'legend-btn--active': isLegendActive(map.id, lg.filter) }"
              hover-class="legend-btn--press"
              :hover-stay-time="60"
              @tap="toggleFilter(map.id, lg.filter)"
            >
              {{ pickText(lg.label, lang) }}
            </view>
          </view>

          <!-- 地图底图 + 标记 -->
          <view class="map-wrap">
            <image class="map-wrap__img" :src="map.image" mode="widthFix" />
            <template v-for="(mk, i) in map.markers" :key="map.id + '-' + i">
              <!-- 热点圆点 -->
              <view
                v-if="mk.kind === 'hotspot'"
                class="hotspot"
                :class="['hotspot--' + mk.type, { 'hotspot--shown': markerShown(map.id, mk) }]"
                :style="markerStyle(mk)"
              >
                <text class="hotspot__icon">{{ mk.icon }}</text>
                <text v-if="mk.label" class="hotspot__label">{{ pickText(mk.label, lang) }}</text>
              </view>
              <!-- 区域矩形 -->
              <view
                v-else
                class="zone"
                :class="['zone--' + mk.color, { 'zone--shown': markerShown(map.id, mk) }]"
                :style="markerStyle(mk)"
              >
                <text v-if="mk.label" class="zone__name">{{ pickText(mk.label, lang) }}</text>
              </view>
            </template>
          </view>
        </view>
      </view>

      <!-- ===== 餐饮信息面板 ===== -->
      <view v-show="activeTab === 'dining'" class="panel">
        <view class="dining-filter">
          <view
            class="dining-filter__btn"
            :class="{ 'dining-filter__btn--active': diningGroup === 'inside' }"
            hover-class="dining-filter__btn--press"
            @tap="switchDining('inside')"
          >
            {{ t('venueNav.diningInside') }}
          </view>
          <view
            class="dining-filter__btn"
            :class="{ 'dining-filter__btn--active': diningGroup === 'outside' }"
            hover-class="dining-filter__btn--press"
            @tap="switchDining('outside')"
          >
            {{ t('venueNav.diningOutside') }}
          </view>
        </view>
        <view class="section">
          <view class="card-list">
            <view
              v-for="d in diningOf(diningGroup)"
              :key="d.id"
              class="info-card"
              :class="{ 'info-card--closed': !d.open }"
            >
              <view class="dining-icon" :class="'dining-icon--' + d.iconColor">
                <text>{{ d.icon }}</text>
              </view>
              <view class="info-card__body">
                <text class="info-card__name">{{ pickText(d.name, lang) }}</text>
                <text class="info-card__meta">{{ pickText(d.meta, lang) }}</text>
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- ===== 周边酒店面板 ===== -->
      <view v-show="activeTab === 'hotel'" class="panel">
        <view class="section">
          <text class="section-title">{{ t('venueNav.hotelTitle') }}</text>
          <view class="card-list">
            <view v-for="h in hotels" :key="h.id" class="info-card">
              <view class="hotel-thumb"><text>🏨</text></view>
              <view class="info-card__body">
                <text class="info-card__name">{{ pickText(h.name, lang) }}</text>
                <text class="info-card__meta">{{ pickText(h.meta, lang) }}</text>
                <text class="hotel-addr">📍 {{ pickText(h.address, lang) }}</text>
              </view>
              <view
                class="hotel-nav"
                hover-class="hotel-nav--press"
                :hover-stay-time="80"
                @tap="onHotelNav(h.navKeyword)"
              >
                {{ t('venueNav.hotelNav') }}
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- ===== 展馆服务面板 ===== -->
      <view v-show="activeTab === 'svc'" class="panel">
        <view class="section">
          <text class="section-title">{{ t('venueNav.svcTitle') }}</text>
          <view class="card-list">
            <view
              v-for="s in services"
              :key="s.id"
              class="info-card info-card--tappable"
              hover-class="info-card--press"
              :hover-stay-time="80"
              @tap="onService"
            >
              <view class="svc-icon" :class="'svc-icon--' + s.iconColor">
                <text>{{ s.icon }}</text>
              </view>
              <view class="info-card__body">
                <text class="info-card__name">{{ pickText(s.name, lang) }}</text>
                <text class="info-card__meta">{{ pickText(s.desc, lang) }}</text>
              </view>
              <Icon name="arrowRight" :size="18" color="#e5e7eb" />
            </view>
          </view>
        </view>
      </view>
    </template>

    <!-- AI 助手浮球（非 tab 页：无原生 tabBar，定位于安全区之上） -->
    <view
      class="ai-fab"
      hover-class="ai-fab--press"
      :hover-stay-time="60"
      @tap="goAssistant"
    >
      <Icon name="robot" :size="26" color="#ffffff" />
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
/* 标记类别色 / 浅色图标底 —— 原型逐项装饰色，无对应全局 token → 组件内具名常量（沿用 quickNav/impact 多彩取舍）。 */
$hotspot-pink: rgba(236, 72, 153, 0.85);
$hotspot-blue: rgba(59, 130, 246, 0.85);
$hotspot-purple: rgba(139, 92, 246, 0.85);
$hotspot-amber: rgba(245, 158, 11, 0.85);
$hotspot-green: rgba(16, 185, 129, 0.85);
$hotspot-indigo: rgba(99, 102, 241, 0.85);
$hotspot-violet: rgba(168, 85, 247, 0.85);
$hotel-thumb-grad: linear-gradient(135deg, #e0e7ff, #c7d2fe);

.venue {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-12});

  &__state {
    padding: $space-4 rpx(14);
  }
}

/* ===== 主 Tab（sticky 顶贴，navbar 滚走后吸顶） ===== */
.venue-tabs {
  display: flex;
  position: sticky;
  top: 0;
  z-index: $z-sticky;
  background: $color-surface;
  border-bottom: $hairline;

  &__item {
    flex: 1;
    text-align: center;
    padding: $space-3 0;
    position: relative;
    @include text(rpx(13), 1, $fw-semibold, $color-text-tertiary);
    transition: color $motion-fast $ease-standard;

    &--active {
      color: $color-brand-primary;

      &::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 50%;
        transform: translateX(-50%);
        width: rpx(28);
        height: rpx(3);
        border-radius: rpx(2);
        background: $color-brand-primary;
      }
    }

    &--press {
      opacity: 0.7;
    }
  }
}

/* ===== 搜索框 ===== */
.search-bar {
  padding: $space-3 rpx(14) rpx(6);
}

.search-wrap {
  display: flex;
  align-items: center;
  gap: $space-2;
  height: rpx(40);
  padding: 0 rpx(14);
  background: $color-surface;
  border: $border-width solid $color-divider;
  border-radius: $radius-pill;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
}

.search-input {
  flex: 1;
  min-width: 0;
  @include text(rpx(13), 1.4, $fw-regular, $color-text-title);

  &__ph {
    color: $color-text-tertiary;
  }
}

.search-clear {
  flex-shrink: 0;
  width: rpx(18);
  height: rpx(18);
  border-radius: $radius-pill;
  background: #d1d5db;
  display: flex;
  align-items: center;
  justify-content: center;

  &--press {
    opacity: 0.7;
  }
}

/* ===== 地图区块 ===== */
.map-section {
  padding: rpx(14) rpx(14) 0;
}

.map-title {
  display: flex;
  align-items: center;
  gap: rpx(6);
  margin-bottom: $space-2;

  &__text {
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
  }

  &__badge {
    @include text(rpx(11), 1.4, $fw-semibold, $color-text-inverse);
    padding: rpx(2) $space-2;
    border-radius: rpx(4);
  }
}

/* 图例筛选栏 */
.legend-bar {
  display: flex;
  flex-wrap: wrap;
  gap: rpx(6);
  margin-bottom: $space-2;
}

.legend-btn {
  padding: rpx(5) rpx(10);
  border-radius: rpx(16);
  border: $border-width solid $color-divider;
  background: $color-surface;
  white-space: nowrap;
  @include text(rpx(11), 1, $fw-medium, $color-text-secondary);
  transition: background $motion-fast $ease-standard, color $motion-fast $ease-standard;

  &--active {
    background: $color-brand-primary;
    border-color: $color-brand-primary;
    color: $color-text-inverse;
  }

  &--press {
    opacity: 0.75;
  }
}

/* 地图底图容器 */
.map-wrap {
  position: relative;
  width: 100%;
  border-radius: $radius-md;
  overflow: hidden;
  box-shadow: $elev-1;
  background: #eef1f5;
  margin-bottom: rpx(14);

  &__img {
    display: block;
    width: 100%;
  }
}

/* 热点圆点 */
.hotspot {
  position: absolute;
  width: rpx(24);
  height: rpx(24);
  border-radius: $radius-pill;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: rpx(12);
  transform: translate(-50%, -50%);
  opacity: 0;
  pointer-events: none;
  z-index: 2;
  transition: opacity $motion-base $ease-standard, transform $motion-base $ease-standard;

  &--shown {
    opacity: 1;
    pointer-events: auto;
    transform: translate(-50%, -50%) scale(1.2);
    z-index: 5;
    animation: hotspot-pulse 1.2s $ease-standard infinite;

    .hotspot__label {
      opacity: 1;
    }
  }

  &__icon {
    line-height: 1;
  }

  &__label {
    position: absolute;
    bottom: rpx(-16);
    left: 50%;
    transform: translateX(-50%);
    white-space: nowrap;
    @include text(rpx(9), 1, $fw-semibold, $color-text-secondary);
    background: rgba(255, 255, 255, 0.92);
    padding: 0 rpx(5);
    border-radius: rpx(3);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  /* 类别色（1:1 原型 .hotspot[data-type]） */
  &--entrance,
  &--ticket {
    background: $hotspot-pink;
  }
  &--parking,
  &--info {
    background: $hotspot-blue;
  }
  &--parking-ug {
    background: $hotspot-purple;
  }
  &--dining {
    background: $hotspot-amber;
  }
  &--shop,
  &--charger {
    background: $hotspot-green;
  }
  &--vending {
    background: $hotspot-indigo;
  }
  &--restroom {
    background: $hotspot-violet;
  }
}

@keyframes hotspot-pulse {
  0%,
  100% {
    box-shadow: 0 0 0 0 rgba(79, 70, 229, 0.5);
  }
  50% {
    box-shadow: 0 0 0 10px rgba(79, 70, 229, 0);
  }
}

/* 区域矩形 */
.zone {
  position: absolute;
  border-radius: rpx(6);
  border: rpx(3) solid transparent;
  display: flex;
  align-items: center;
  justify-content: center;
  opacity: 0;
  pointer-events: none;
  z-index: 2;
  transition: opacity $motion-base $ease-standard;

  &--shown {
    opacity: 1;
    pointer-events: auto;
    animation: zone-pulse 1.5s $ease-standard infinite;

    .zone__name {
      opacity: 1;
    }
  }

  &__name {
    text-align: center;
    padding: rpx(2) rpx(6);
    border-radius: rpx(4);
    @include text(rpx(12), 1.2, $fw-bold, $color-text-inverse);
    text-shadow: 0 1px 4px rgba(0, 0, 0, 0.5);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  /* 区域色（1:1 原型 .zone.z-*） */
  &--pink {
    border-color: #ec4899;
    background: rgba(236, 72, 153, 0.25);
  }
  &--green {
    border-color: #84cc16;
    background: rgba(132, 204, 22, 0.25);
  }
  &--cyan {
    border-color: #06b6d4;
    background: rgba(6, 182, 212, 0.25);
  }
  &--blue {
    border-color: #3b82f6;
    background: rgba(59, 130, 246, 0.25);
  }
  &--purple {
    border-color: #8b5cf6;
    background: rgba(139, 92, 246, 0.25);
  }
  &--orange {
    border-color: #f59e0b;
    background: rgba(245, 158, 11, 0.25);
  }
  &--red {
    border-color: #ef4444;
    background: rgba(239, 68, 68, 0.25);
  }
  &--teal {
    border-color: #14b8a6;
    background: rgba(20, 184, 166, 0.25);
  }
}

@keyframes zone-pulse {
  0%,
  100% {
    box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.6);
  }
  50% {
    box-shadow: 0 0 0 8px rgba(255, 255, 255, 0);
  }
}

/* ===== 内容面板共用 ===== */
.section {
  padding: rpx(14);
}

.section-title {
  display: block;
  margin-bottom: $space-3;
  @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
}

.card-list {
  display: flex;
  flex-direction: column;
  gap: rpx(10);
}

.info-card {
  display: flex;
  align-items: center;
  gap: rpx(12);
  padding: rpx(14);
  background: $color-surface;
  border-radius: $radius-md;
  box-shadow: $elev-1;
  transition: transform $motion-fast $ease-standard;

  &--closed {
    opacity: 0.55;
  }

  &--tappable {
    /* svc 项可点 */
  }

  &--press {
    transform: scale(0.98);
  }

  &__body {
    flex: 1;
    min-width: 0;
  }

  &__name {
    display: block;
    margin-bottom: rpx(3);
    @include text($fs-body, 1.4, $fw-semibold, $color-text-title);
  }

  &__meta {
    display: block;
    @include text(rpx(11), 1.5, $fw-regular, $color-text-secondary);
  }
}

/* 餐饮筛选 */
.dining-filter {
  display: flex;
  justify-content: center;
  gap: rpx(12);
  padding: $space-3 rpx(14) rpx(6);

  &__btn {
    padding: rpx(6) $space-5;
    border-radius: rpx(20);
    border: $border-width solid $color-divider;
    background: $color-surface;
    @include text(rpx(13), 1, $fw-semibold, $color-text-secondary);
    transition: background $motion-fast $ease-standard, color $motion-fast $ease-standard;

    &--active {
      background: $gradient-brand;
      border-color: transparent;
      color: $color-text-inverse;
      box-shadow: 0 2px 8px rgba($color-brand-primary, 0.25);
    }

    &--press {
      opacity: 0.85;
    }
  }
}

/* 餐饮图标底色 */
.dining-icon {
  flex-shrink: 0;
  width: rpx(48);
  height: rpx(48);
  border-radius: $radius-md;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: rpx(24);

  &--orange {
    background: #fff7ed;
  }
  &--green {
    background: #ecfdf5;
  }
  &--blue {
    background: #eff6ff;
  }
}

/* 酒店缩略图 / 地址 / 导航钮 */
.hotel-thumb {
  flex-shrink: 0;
  width: rpx(64);
  height: rpx(64);
  border-radius: rpx(10);
  background: $hotel-thumb-grad;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: rpx(28);
}

.hotel-addr {
  display: block;
  margin-top: rpx(3);
  @include text(rpx(11), 1.5, $fw-regular, $color-text-secondary);
}

.hotel-nav {
  flex-shrink: 0;
  width: rpx(40);
  height: rpx(40);
  border-radius: $radius-pill;
  background: $gradient-brand;
  display: flex;
  align-items: center;
  justify-content: center;
  @include text(rpx(10), 1, $fw-semibold, $color-text-inverse);
  box-shadow: 0 2px 8px rgba($color-brand-primary, 0.25);
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.92);
  }
}

/* 展馆服务图标底色 */
.svc-icon {
  flex-shrink: 0;
  width: $tap-min;
  height: $tap-min;
  border-radius: rpx(10);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: rpx(22);

  &--red {
    background: #fef2f2;
  }
  &--yellow {
    background: #fefce8;
  }
  &--blue {
    background: #eff6ff;
  }
}

/* ===== AI 助手浮球 ===== */
.ai-fab {
  position: fixed;
  right: $page-padding;
  bottom: calc(env(safe-area-inset-bottom) + #{$space-12});
  width: rpx(52);
  height: rpx(52);
  border-radius: $radius-pill;
  background: $gradient-brand;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: $z-header;
  box-shadow: 0 4px 16px rgba($color-brand-primary, 0.35);
  transition: transform $motion-fast $ease-standard;
  animation: fabPulse 2s $ease-standard infinite;

  &--press {
    transform: scale(0.92);
  }
}

@keyframes fabPulse {
  0%,
  100% {
    box-shadow: 0 4px 16px rgba($color-brand-primary, 0.35);
  }
  50% {
    box-shadow: 0 8px 24px rgba($color-brand-primary, 0.55);
  }
}
</style>
