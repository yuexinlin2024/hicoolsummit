<!--
  HICOOL 2026 · 场馆服务页（US-070）

  原型基线：E:\AI\summit_html_codex\venue-service.html（逐区块/控件/状态/交互/文案 1:1 还原）。
  - 顶部白底标题栏「场馆服务」（plain 变体，1:1 原型 .top-nav 白底深字；非 tab 页，自场馆服务入口 navigateTo 进入，保留返回箭头）。
  - 锚点 Tab（sticky）：餐饮信息 / 周边酒店 / 展馆服务 —— 点击滚动到对应区块、滚动联动高亮（scroll-spy）。
  - 单页连续滚动三区块（非面板切换）：
    · 餐饮信息：餐饮卡（图标 + 名称 + 楼层/距离·时段·电话）；关闭设施灰态（AC#2）。
    · 周边酒店：酒店卡（缩略图 + 名称 + 距离·价位），点击外部地图导航按端适配。
    · 展馆服务：服务项（图标 + 名称 + 说明 + 箭头），点击导航降级提示。

  业务行为（以 PRD/AC 为准）：
  - 数据走 getVenueConfig（CMS 驱动），复用 US-069 同源 dining/hotels/services；翻 VITE_USE_MOCK=false 即接真后端。
  - 设施关闭（dining.open=false）→ 卡片灰态（info-card--closed），1:1「可灰态或不展示」AC#2。
  - 外部导航按端适配：H5 打开高德检索 URL；小程序/App 走端能力（本期降级 Toast，真实经 US-013 适配层）。
  - 三态：加载骨架 / 接口失败可重试（dev VITE_MOCK_SCENARIO=error）/ 无场馆服务信息空态（=empty）。

  有意偏离（已决策，记入 progress）：
  - 原型 CSS 定义了「快捷入口（.service-grid）/ 紧急联系横幅（.emergency-banner）/ 餐饮状态徽标（.dining-status）/
    酒店价位标签（.hotel-price/.hotel-tag）」，但原型 <body> 标记【未渲染】这些元素 → 按「原型即真相·不臆造原型外元素」不渲染；
    AC#1 文本所列「快捷入口」原型无对应渲染元素，故不臆造。设施关闭沿用 US-069 同域口径以 info-card--closed 灰态表达（非状态徽标）。
  - 原型 top-nav 为白底（与 venue-nav.html 品牌渐变头不同）→ 按各自原型还原，本页 AppNavBar 用 plain 变体。
-->
<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useVenueService } from '@/composables/useVenueService'
import { pickText } from '@/utils/lang'
import type { Lang } from '@/types'

type VsSection = 'dining' | 'hotel' | 'svc'
const SECTIONS: VsSection[] = ['dining', 'hotel', 'svc']

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, isEmpty, dining, hotels, services, load } = useVenueService()

const activeTab = ref<VsSection>('dining')
/** 点击 Tab 后短暂抑制 scroll-spy，避免「点击末尾短区块→滚动事件把高亮抢回上一区块」。 */
let suppressSpyUntil = 0

const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.show = false
  nextTick(() => {
    toast.msg = msg
    toast.show = true
  })
}

/** 点击锚点 Tab：滚动到对应区块（H5 scrollIntoView + scroll-margin-top / mp selectorQuery+pageScrollTo）。 */
function scrollToSection(sec: VsSection): void {
  activeTab.value = sec
  suppressSpyUntil = Date.now() + 600
  const sel = `#vs-sec-${sec}`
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
          const top = (node?.top ?? 0) + (pickNode(view)?.scrollTop ?? 0) - 48
          uni.pageScrollTo({ scrollTop: Math.max(top, 0), duration: 200 })
        })
        .exec()
    })
    .exec()
  // #endif
}

/**
 * scroll-spy：滚动时高亮「顶部已越过吸顶 Tab 栏」的最后一个区块。
 * H5 用 window scroll 监听 + getBoundingClientRect 同步读取（uni onPageScroll 在本 H5 构建未监听文档级滚动，故自挂监听）。
 * mp 端本期仅 click-scroll（无自动高亮），真机后续完善——同域 venue-nav 既有 H5 优先口径。
 */
function updateSpy(): void {
  // #ifdef H5
  if (typeof document === 'undefined') return
  if (Date.now() < suppressSpyUntil) return
  const tabsEl = document.querySelector('.vs-tabs')
  const threshold = (tabsEl ? tabsEl.getBoundingClientRect().bottom : 48) + 12
  for (let i = SECTIONS.length - 1; i >= 0; i--) {
    const el = document.querySelector(`#vs-sec-${SECTIONS[i]}`)
    if (el && (el as HTMLElement).getBoundingClientRect().top <= threshold) {
      activeTab.value = SECTIONS[i]
      return
    }
  }
  activeTab.value = SECTIONS[0]
  // #endif
}

// #ifdef H5
onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('scroll', updateSpy, { passive: true, capture: true })
  }
})
onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('scroll', updateSpy, true)
  }
})
// #endif

/** 酒店外部导航：H5 打开高德检索；其他端降级 Toast（真实经 US-013 适配层）。 */
function onHotelNav(navKeyword: string): void {
  // #ifdef H5
  if (typeof window !== 'undefined') {
    window.open(`https://uri.amap.com/search?keyword=${encodeURIComponent(navKeyword)}`, '_blank')
    return
  }
  // #endif
  showToast(t('venueService.navComingSoon'))
}

/** 展馆服务导航降级（医疗急救/失物招领/联系会务定位属端能力，本期 Toast 降级）。 */
function onService(): void {
  showToast(t('venueService.navComingSoon'))
}

onLoad(() => {
  load()
})
</script>

<template>
  <view class="vs">
    <AppNavBar variant="plain" :title="t('venueService.navTitle')" />

    <!-- 锚点 Tab（sticky 顶贴，navbar 滚走后吸顶） -->
    <view class="vs-tabs">
      <view
        v-for="sec in SECTIONS"
        :key="sec"
        class="vs-tabs__item"
        :class="{ 'vs-tabs__item--active': activeTab === sec }"
        hover-class="vs-tabs__item--press"
        :hover-stay-time="60"
        @tap="scrollToSection(sec)"
      >
        {{ t('venueService.tab.' + sec) }}
      </view>
    </view>

    <!-- 加载骨架 -->
    <view v-if="loading" class="vs__state">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('venueService.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 无场馆服务信息：空态 -->
    <view v-else-if="isEmpty" class="vs__state">
      <EmptyState :text="t('venueService.empty')" />
    </view>

    <template v-else>
      <!-- ===== 餐饮信息 ===== -->
      <view id="vs-sec-dining" class="vs-section">
        <text class="section-title">{{ t('venueService.tab.dining') }}</text>
        <view class="card-list">
          <view
            v-for="d in dining"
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

      <view class="vs-divider" />

      <!-- ===== 周边酒店 ===== -->
      <view id="vs-sec-hotel" class="vs-section">
        <text class="section-title">{{ t('venueService.tab.hotel') }}</text>
        <view class="card-list">
          <view
            v-for="h in hotels"
            :key="h.id"
            class="info-card info-card--tappable"
            hover-class="info-card--press"
            :hover-stay-time="80"
            @tap="onHotelNav(h.navKeyword)"
          >
            <view class="hotel-thumb"><text>🏨</text></view>
            <view class="info-card__body">
              <text class="info-card__name">{{ pickText(h.name, lang) }}</text>
              <text class="info-card__meta">{{ pickText(h.meta, lang) }}</text>
            </view>
          </view>
        </view>
      </view>

      <view class="vs-divider" />

      <!-- ===== 展馆服务 ===== -->
      <view id="vs-sec-svc" class="vs-section">
        <text class="section-title">{{ t('venueService.tab.svc') }}</text>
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
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
/* 浅色图标底 —— 原型逐项装饰色，无对应全局 token → 组件内具名（沿用 venue-nav / quickNav 多彩取舍）。 */
$hotel-thumb-grad: linear-gradient(135deg, #e0e7ff, #c7d2fe);

.vs {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-12});

  &__state {
    padding: $space-4 rpx(14);
  }
}

/* ===== 锚点 Tab（sticky 顶贴，navbar 滚走后吸顶） ===== */
.vs-tabs {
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

/* ===== 区块（锚点滚动偏移避开吸顶 Tab 栏） ===== */
.vs-section {
  padding: rpx(14);
  scroll-margin-top: rpx(60);
}

/* 区块间分隔（沿用 home__divider：grey 带，置于白卡的灰底页之上靠 padding 主分隔） */
.vs-divider {
  height: rpx(8);
  background: $color-bg-page;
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

  /* 设施关闭灰态（AC#2「可灰态或不展示」）。 */
  &--closed {
    opacity: 0.55;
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

/* 餐饮图标底色（1:1 原型 .dining-icon-orange/green/blue） */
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

/* 酒店缩略图（1:1 原型 .hotel-thumb 渐变占位） */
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

/* 展馆服务图标底色（1:1 原型 .vs-icon-red/yellow/blue） */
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
</style>
