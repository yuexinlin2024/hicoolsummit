<!--
  HICOOL 2026 · 展商频道页（展商列表 + 展商活动双 Tab，US-060）

  原型基线：E:\AI\summit_html_codex\exhibitor-list.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏「展商」（tabBar 根页无上一页 → AppNavBar :show-back="false"；
    原型右上『更多 / 信息』为无功能装饰图标，按既有约定不渲染）；
  - 搜索：单输入框两 Tab 共用，placeholder 随 Tab 切换（展商名 / 活动名或展商名），跨 zh+en 客户端过滤；
  - 顶部双 Tab：展商列表 / 展商活动（共用容器，underline 选中样式，复用 .ptabs）；
  - 分类筛选（仅展商列表 Tab）：全部 + 初创/投资/头部/政府/高校（静态字典见 @/data/exhibitor）；
  - 结果统计：共 N 家展商 / 共 N 场活动；
  - 展商列表卡片：Logo + 公司名 + 简介(2 行) + 展位/展馆 + 导航 + 分类标签；仅展示 审核通过 AND 发布开启；
  - 展商活动 Tab：现场活动精选工具条（含『管理活动』入口，门控）+ 独立卡片流（时间/标题/简介/时间地点/现场图片数）；
    仅展示 审核通过 AND 已开启；前台【不展示】状态文字、不报名、不购票校验；
  - 申请参展浮动入口（成为展商，右下角）→ 成为展商申请页（US-066）。

  门控（AC#4）：『管理 / 发布活动』入口仅对【已登录 + 已绑定展商主体】用户显示（见 useExhibitorChannel）。
  跳转目标（展商详情 US-061 / 展商活动管理 US-062 / 成为展商 US-066）未建时优雅降级为「敬请期待」轻提示。
  地图导航属第三方/端能力（US-013 适配层），本期点击降级，不阻塞主链路。

  三态：加载骨架 / 接口失败可重试 / 全量空态；分类+关键词过滤后为空显示列表内空态。
  分类标签复用 StatusTag（token 语义色，同 US-051 身份徽标口径，不引原型裸值色）。
-->
<script setup lang="ts">
import { computed, nextTick, reactive } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useExhibitorChannel } from '@/composables/useExhibitorChannel'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatTabDay } from '@/utils/scheduleDate'
import {
  EXHIBITOR_ALL,
  EXHIBITOR_CATEGORY_OPTIONS,
  categoryLabel,
} from '@/data/exhibitor'
import type { ExhibitorActivity, ExhibitorCategory, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  activeTab,
  keyword,
  activeCategory,
  canManageActivities,
  filteredExhibitors,
  filteredActivities,
  isEmptyAll,
  isActivityEmptyAll,
  load,
  setPreviewManage,
} = useExhibitorChannel()

type StatusType = 'default' | 'brand' | 'success' | 'warning' | 'error' | 'info'

/** 分类编码 → 标签语义色（StatusTag token 语义色；原型仅定义 4 类颜色，university 无对应色取中性 default）。 */
const CATEGORY_TAG_TYPE: Record<ExhibitorCategory, StatusType> = {
  startup: 'brand',
  investor: 'info',
  leading: 'success',
  government: 'warning',
  university: 'default',
}

// 分类筛选 chips：全部 + 5 分类（FilterChips 需 {label,value}，已本地化）。
const categoryChips = computed(() => [
  { label: t('exhibitor.filterAll'), value: EXHIBITOR_ALL },
  ...EXHIBITOR_CATEGORY_OPTIONS.map((o) => ({
    label: pickText(o.label, lang.value),
    value: o.value,
  })),
])

// 搜索框 placeholder 随 Tab 切换（1:1 原型 switchMainTab）。
const searchPlaceholder = computed(() =>
  activeTab.value === 'list'
    ? t('exhibitor.searchListPlaceholder')
    : t('exhibitor.searchActivityPlaceholder'),
)

// 结果统计（共 N 家展商 / 共 N 场活动）。
const resultHint = computed(() =>
  activeTab.value === 'list'
    ? t('exhibitor.resultExhibitors', { count: filteredExhibitors.value.length })
    : t('exhibitor.resultActivities', { count: filteredActivities.value.length }),
)

// 活动时间列：startTime '2026-08-18 14:00' → 主行 '14:00' + 次行 '8月18日'；meta 时间段 'HH:mm - HH:mm'。
function actTimeMain(a: ExhibitorActivity): string {
  return a.startTime.split(' ')[1] ?? ''
}
function actDateSub(a: ExhibitorActivity): string {
  return formatTabDay(a.startTime.split(' ')[0] ?? '', lang.value)
}
function actTimeRange(a: ExhibitorActivity): string {
  const s = a.startTime.split(' ')[1] ?? ''
  const e = a.endTime.split(' ')[1] ?? ''
  return e ? `${s} - ${e}` : s
}

// ── 轻提示（瞬时反馈，非表单错误）──
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = false
  nextTick(() => {
    toast.show = true
  })
}

/** 点卡进展商详情（US-061，未建则降级提示）。活动卡进入其所属展商详情。 */
function goDetail(exhibitorId: string): void {
  navigateToLink(`/pages/exhibitor/detail?id=${exhibitorId}`, t('exhibitor.comingSoon'))
}

/** 地图导航：第三方/端能力，本期降级（US-013 适配层）。 */
function goNav(): void {
  showToast(t('exhibitor.comingSoon'))
}

/** 管理活动入口（US-062，门控后显示；未建则降级提示）。 */
function goManage(): void {
  navigateToLink('/pages/exhibitor/exhibitor-manage', t('exhibitor.comingSoon'))
}

/** 申请参展 / 成为展商（US-066，未建则降级提示）。 */
function goApply(): void {
  navigateToLink('/pages/cooperation/exhibitor', t('exhibitor.comingSoon'))
}

onLoad((query) => {
  // dev 预览：?manage=1 强制展示『管理活动』入口（验证门控展示分支，同 ?stage=/?scene= 系列）。
  if (query?.manage === '1') setPreviewManage(true)
  load()
})
</script>

<template>
  <view class="exh">
    <AppNavBar :title="t('exhibitor.navTitle')" :show-back="false" />

    <!-- 搜索栏（白底，placeholder 随 Tab 切换） -->
    <view class="exh__search-bar">
      <view class="exh__search">
        <text class="exh__search-icon"><Icon name="search" :size="8" /></text>
        <input
          v-model="keyword"
          class="exh__search-input"
          type="text"
          :placeholder="searchPlaceholder"
          placeholder-class="exh__search-ph"
          confirm-type="search"
        />
      </view>
    </view>

    <!-- 顶部双 Tab -->
    <view class="ptabs">
      <view
        class="ptabs__tab"
        :class="{ 'is-active': activeTab === 'list' }"
        hover-class="ptabs__tab--press"
        :hover-stay-time="80"
        @tap="activeTab = 'list'"
      >
        <text class="ptabs__label">{{ t('exhibitor.tabList') }}</text>
      </view>
      <view
        class="ptabs__tab"
        :class="{ 'is-active': activeTab === 'activity' }"
        hover-class="ptabs__tab--press"
        :hover-stay-time="80"
        @tap="activeTab = 'activity'"
      >
        <text class="ptabs__label">{{ t('exhibitor.tabActivity') }}</text>
      </view>
    </view>

    <!-- 分类筛选（仅展商列表 Tab） -->
    <view v-if="activeTab === 'list'" class="exh__filter">
      <FilterChips v-model="activeCategory" :options="categoryChips" />
    </view>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="exh__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('exhibitor.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 正常 -->
    <template v-else>
      <!-- 结果统计 -->
      <text class="exh__result">{{ resultHint }}</text>

      <!-- ───────── 展商列表 ───────── -->
      <view v-show="activeTab === 'list'" class="exh__list">
        <EmptyState v-if="isEmptyAll" :text="t('exhibitor.empty')" />
        <EmptyState v-else-if="!filteredExhibitors.length" :text="t('exhibitor.noMatch')" />

        <view
          v-for="ex in filteredExhibitors"
          :key="ex.id"
          class="ex-card"
          hover-class="ex-card--press"
          :hover-stay-time="80"
          @tap="goDetail(ex.id)"
        >
          <view class="ex-card__inner">
            <AppImage
              class="ex-card__logo"
              :src="ex.logo"
              ratio="1/1"
              mode="aspectFit"
              radius="md"
            />
            <view class="ex-card__right">
              <text class="ex-card__name">{{ pickText(ex.name, lang) }}</text>
              <text v-if="ex.intro" class="ex-card__desc">{{ pickText(ex.intro, lang) }}</text>
              <view class="ex-card__meta">
                <view v-if="ex.venueName" class="ex-card__loc">
                  <text class="ex-card__loc-icon"><Icon name="location" :size="7" /></text>
                  <text class="ex-card__loc-text">{{ pickText(ex.venueName, lang) }}</text>
                  <text class="ex-card__nav" @tap.stop="goNav">{{ t('exhibitor.nav') }}↗</text>
                </view>
                <StatusTag
                  :type="CATEGORY_TAG_TYPE[ex.category]"
                  :text="pickText(categoryLabel(ex.category), lang)"
                />
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- ───────── 展商活动 ───────── -->
      <view v-show="activeTab === 'activity'" class="exh__activity">
        <!-- 工具条：标题 + 说明 + 管理入口（门控） -->
        <view class="act-toolbar">
          <view class="act-toolbar__copy">
            <text class="act-toolbar__title">{{ t('exhibitor.activityToolbarTitle') }}</text>
            <text class="act-toolbar__text">{{ t('exhibitor.activityToolbarText') }}</text>
          </view>
          <view
            v-if="canManageActivities"
            class="act-toolbar__manage"
            hover-class="act-toolbar__manage--press"
            :hover-stay-time="80"
            @tap="goManage"
          >
            <text class="act-toolbar__manage-text">{{ t('exhibitor.manageEntry') }}</text>
          </view>
        </view>

        <view class="exh__feed">
          <EmptyState v-if="isActivityEmptyAll" :text="t('exhibitor.activityEmpty')" />
          <EmptyState v-else-if="!filteredActivities.length" :text="t('exhibitor.activityNoMatch')" />

          <view
            v-for="act in filteredActivities"
            :key="act.id"
            class="act-card"
            hover-class="act-card--press"
            :hover-stay-time="80"
            @tap="goDetail(act.exhibitorId)"
          >
            <view class="act-card__time">
              <text class="act-card__time-main">{{ actTimeMain(act) }}</text>
              <text class="act-card__time-sub">{{ actDateSub(act) }}</text>
              <view class="act-card__time-bar" />
            </view>
            <view class="act-card__content">
              <text class="act-card__title">{{ pickText(act.title, lang) }}</text>
              <text v-if="act.summary" class="act-card__desc">{{ pickText(act.summary, lang) }}</text>
              <view class="act-card__meta">
                <view class="act-card__meta-item">
                  <text class="act-card__meta-icon"><Icon name="calendar" :size="7" /></text>
                  <text class="act-card__meta-text">{{ actTimeRange(act) }}</text>
                </view>
                <view class="act-card__meta-item">
                  <text class="act-card__meta-icon"><Icon name="location" :size="7" /></text>
                  <text class="act-card__meta-text">{{ pickText(act.location, lang) }}</text>
                </view>
              </view>
              <view v-if="act.images && act.images.length" class="act-card__gallery">
                <text class="act-card__gallery-icon"><Icon name="image" :size="7" /></text>
                <text class="act-card__gallery-text">{{
                  t('exhibitor.galleryCount', { count: act.images.length })
                }}</text>
              </view>
            </view>
          </view>
        </view>
      </view>
    </template>

    <!-- 申请参展浮动入口（成为展商，右下角；1:1 原型 .apply-fab） -->
    <view
      class="apply-fab"
      hover-class="apply-fab--press"
      :hover-stay-time="80"
      @tap="goApply"
    >
      <text class="apply-fab__text">{{ t('exhibitor.apply') }}</text>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.exh {
  min-height: 100vh;
  background: $color-bg-page;
  /* 留出原生 tabBar + FAB + 安全区 */
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$tabbar-height} + #{$space-6});

  /* 搜索行（原型 .search-bar，白底） */
  &__search-bar {
    padding: $space-3 $space-4;
    background: $color-surface;
  }

  &__search {
    display: flex;
    align-items: center;
    gap: $space-2;
    height: rpx(72);
    padding: 0 $space-3;
    border-radius: $radius-pill;
    background: $color-bg-subtle;
    border: $border-width solid $color-divider;
  }

  &__search-icon {
    display: inline-flex;
    flex-shrink: 0;
    color: $color-text-tertiary;
  }

  &__search-input {
    flex: 1;
    min-width: 0;
    @include text($fs-body, 1.5, $fw-regular, $color-text-title);
  }

  &__search-ph {
    color: $color-text-tertiary;
  }

  /* 分类筛选（原型 .filter-bar，白底 + 底部发丝线） */
  &__filter {
    padding: $space-3 $space-4;
    background: $color-surface;
    border-bottom: $border-width solid $color-bg-subtle;
  }

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 结果统计（原型 .result-hint） */
  &__result {
    display: block;
    padding: $space-3 $space-4 $space-1;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
  }

  &__list {
    padding: $space-2 $space-4 0;
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }

  &__activity {
    padding-top: $space-1;
  }

  &__feed {
    padding: $space-3 $space-4 0;
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }
}

/* ───────── 顶部双 Tab（underline，复用 activity-detail .ptabs 体例） ───────── */
.ptabs {
  display: flex;
  background: $color-surface;
  border-bottom: $hairline;

  &__tab {
    flex: 1;
    height: rpx(44);
    display: flex;
    align-items: center;
    justify-content: center;
    border-bottom: rpx(3) solid transparent;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }

    &.is-active {
      border-bottom-color: $color-brand-primary;

      .ptabs__label {
        color: $color-brand-primary;
        font-weight: $fw-bold;
      }
    }
  }

  &__label {
    @include text($fs-body, 1, $fw-medium, $color-text-secondary);
  }
}

/* ───────── 展商卡片 ───────── */
.ex-card {
  @include card;
  padding: $space-4;
  transition: transform $motion-fast $ease-standard, box-shadow $motion-fast $ease-standard;

  &--press {
    transform: scale(0.99);
  }

  &__inner {
    display: flex;
    align-items: flex-start;
  }

  &__logo {
    width: rpx(52);
    height: rpx(52);
    flex-shrink: 0;
    margin-right: $space-3;
  }

  &__right {
    flex: 1;
    min-width: 0;
  }

  &__name {
    display: block;
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
    @include ellipsis;
    margin-bottom: $space-1;
  }

  &__desc {
    display: block;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
    margin-bottom: $space-2;
  }

  &__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: $space-2;
  }

  &__loc {
    display: flex;
    align-items: center;
    gap: $space-1;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__loc-icon {
    display: inline-flex;
    color: $color-text-tertiary;
  }

  &__loc-text {
    color: $color-text-tertiary;
  }

  &__nav {
    margin-left: $space-1;
    @include text($fs-caption, 1.4, $fw-semibold, $color-brand-primary);
  }
}

/* ───────── 展商活动工具条 ───────── */
.act-toolbar {
  @include card;
  margin: $space-3 $space-4 0;
  padding: $space-4;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-3;

  &__copy {
    flex: 1;
    min-width: 0;
  }

  &__title {
    display: block;
    @include text($fs-body, 1.5, $fw-bold, $color-text-title);
    margin-bottom: $space-1;
  }

  &__text {
    display: block;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
  }

  &__manage {
    flex-shrink: 0;
    height: rpx(64);
    padding: 0 $space-4;
    border-radius: $radius-pill;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba($color-brand-primary, 0.08);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.7;
    }
  }

  &__manage-text {
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }
}

/* ───────── 展商活动卡片 ───────── */
.act-card {
  @include card;
  border: $border-width solid $color-divider;
  padding: $space-3;
  display: flex;
  align-items: flex-start;
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.99);
  }

  &__time {
    position: relative;
    width: rpx(60);
    flex-shrink: 0;
    padding-right: $space-3;
  }

  &__time-main {
    display: block;
    @include text($fs-h2, 1, $fw-bold, $color-brand-primary);
  }

  &__time-sub {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  /* 时间列右侧短竖线（1:1 原型 .activity-time-col::after；用 view 跨端更稳） */
  &__time-bar {
    position: absolute;
    right: 0;
    top: rpx(4);
    width: rpx(4);
    height: rpx(36);
    border-radius: rpx(2);
    background: $color-brand-primary;
  }

  &__content {
    flex: 1;
    min-width: 0;
    padding-left: $space-3;
  }

  &__title {
    display: block;
    @include text($fs-body, 1.5, $fw-bold, $color-text-title);
    margin-bottom: $space-2;
  }

  &__desc {
    display: block;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
    margin-bottom: $space-2;
  }

  &__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: $space-3;
  }

  &__meta-item {
    display: flex;
    align-items: center;
    gap: $space-1;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
  }

  &__meta-icon {
    display: inline-flex;
    color: $color-text-tertiary;
  }

  &__meta-text {
    color: $color-text-secondary;
  }

  &__gallery {
    display: flex;
    align-items: center;
    gap: $space-1;
    margin-top: $space-2;
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }

  &__gallery-icon {
    display: inline-flex;
    color: $color-brand-primary;
  }

  &__gallery-text {
    color: $color-brand-primary;
  }
}

/* ───────── 申请参展浮动入口（fixed，逃逸居中容器 → 自算右偏移 + 抬到原生 tabBar 之上） ───────── */
.apply-fab {
  position: fixed;
  z-index: $z-sticky;
  right: calc(50% - #{$page-max-width} * 0.5 + #{$space-4});
  bottom: calc(env(safe-area-inset-bottom) + #{$tabbar-height} + #{$space-5});
  width: rpx(56);
  height: rpx(56);
  border-radius: $radius-pill;
  background: $gradient-brand;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: $elev-2;
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.92);
  }

  &__text {
    @include text($fs-caption, 1.2, $fw-bold, $color-text-inverse);
    text-align: center;
  }
}
</style>
