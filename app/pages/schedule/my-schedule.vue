<!--
  HICOOL 2026 · 我的日程页（时间轴）（US-034）

  原型基线：E:\summit_html_codex\my-schedule.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏（非 tab 页，自 我的 进入，保留返回箭头；原型右侧无功能的 更多·信息装饰图标不渲染）；
  - 日期 Tab：按【已报名日期】动态显示（DateTabs underline 变体），默认选中规则同日程列表（pickDefaultDate）；
  - 竖向时间轴：中间竖线 + 圆点（进行中＝品牌色实心 / 其余＝空心描边）；
  - 时间轴卡：标题(进详情) / 地点 + 导航 / 前台报名人数(基数 + 报名数) / 分享 + 直播·回放 + 用户报名状态标签；
    【不展示分舞台标签与嘉宾姓名】（区别于日程列表）；状态标签取【用户维度】：未结束＝已报名(品牌)，已结束＝已结束(灰)；
  - 直播/回放按钮规则同日程列表（utils/activityStatus.liveAction）；
  - 受后台『我的日程显示开关』(§3.3.2，默认开启) 控制：关闭时页面不可达（渲染未开放态；入口隐藏由 US-071 个人中心承担）。
    dev 预览关闭态：在 hash 路由后加 ?closed=1（仅预览用，真实开关由后台返回）。

  三态：加载骨架 / 接口失败可重试 / 全量空态（尚未报名）。
  第三方（保利威直播/回放、地图导航、分享）走后续 US-013 适配层，本期点击优雅降级为「敬请期待」轻提示，不阻塞主链路。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useMySchedule } from '@/composables/useMySchedule'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatMonthDay, formatTabDay, formatTabWeekday } from '@/utils/scheduleDate'
import { isActivityEnded, liveAction, type LiveAction } from '@/utils/activityStatus'
import { frontSignupCount } from '@/types'
import type { Activity, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  visible,
  dates,
  activeDate,
  currentActivities,
  isEmptyAll,
  load,
} = useMySchedule()

// dev 预览：?closed=1 强制关闭态（演示后台开关关闭→页面不可达），不影响真实后台开关。
const previewClosed = ref(false)
/** 页面是否可达 = 后台开关开启 且 非 dev 预览关闭。 */
const pageVisible = computed(() => visible.value && !previewClosed.value)

// 日期 Tab：由已报名日期派生「8月18日 / 周四」两行（DateTabs underline 变体）。
const dateTabItems = computed(() =>
  dates.value.map((date) => ({
    key: date,
    label: formatTabDay(date, lang.value),
    sub: formatTabWeekday(date, lang.value),
  })),
)

// 时间轴卡视图模型：预派生「已结束(置灰)」「圆点是否实心(进行中)」「直播动作」，避免模板内重复计算。
interface TimelineVM {
  activity: Activity
  ended: boolean
  /** 进行中（直播中）→ 实心品牌圆点；其余 → 空心描边圆点。 */
  dotActive: boolean
  live: LiveAction | null
}
const items = computed<TimelineVM[]>(() =>
  currentActivities.value.map((a) => ({
    activity: a,
    ended: isActivityEnded(a),
    dotActive: a.liveStatus === 'living',
    live: liveAction(a),
  })),
)

/** 直播按钮文案（复用日程列表词典）。 */
function liveLabel(a: LiveAction): string {
  if (a === 'live') return t('schedule.liveNow')
  if (a === 'replay') return t('schedule.replay')
  return t('schedule.live')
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

/** 点卡进活动详情（US-035 未建则优雅降级提示）。 */
function goDetail(a: Activity): void {
  navigateToLink(`/pages/activity/detail?id=${a.id}`, t('schedule.comingSoon'))
}

// 第三方能力（保利威直播/回放、地图导航、分享）待 US-013 适配层；本期统一轻提示降级。
function comingSoon(): void {
  showToast(t('schedule.comingSoon'))
}

onLoad((query) => {
  // dev 预览：?closed=1 演示后台开关关闭态。
  if (query && (query.closed === '1' || query.closed === 'true')) previewClosed.value = true
  load()
})
</script>

<template>
  <view class="my-sched">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头） -->
    <AppNavBar :title="t('mySchedule.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="my-sched__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('mySchedule.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 后台开关关闭：页面不可达（未开放态） -->
    <EmptyState v-else-if="!pageVisible" :text="t('mySchedule.closedTip')" />

    <!-- 全量空态：尚未报名 -->
    <EmptyState v-else-if="isEmptyAll" :text="t('mySchedule.empty')" />

    <!-- 正常 -->
    <template v-else>
      <!-- 日期 Tab（已报名日期，满宽等分下划线） -->
      <view class="my-sched__tabs">
        <DateTabs v-model="activeDate" variant="underline" :days="dateTabItems" />
      </view>

      <!-- 时间轴 -->
      <view class="my-sched__timeline">
        <view v-for="it in items" :key="it.activity.id" class="my-sched__item">
          <!-- 左：时间列 + 圆点 -->
          <view class="my-sched__time">
            <text class="my-sched__time-num" :class="{ 'is-ended': it.ended }">{{
              it.activity.startTime
            }}</text>
            <text class="my-sched__time-date">{{ formatMonthDay(it.activity.date) }}</text>
            <view
              class="my-sched__dot"
              :class="it.dotActive ? 'my-sched__dot--active' : 'my-sched__dot--future'"
            />
          </view>

          <!-- 右：内容卡（整卡进详情） -->
          <view
            class="my-sched__card"
            hover-class="my-sched__card--press"
            :hover-stay-time="80"
            @tap="goDetail(it.activity)"
          >
            <text class="my-sched__title" :class="{ 'is-ended': it.ended }">{{
              pickText(it.activity.title, lang)
            }}</text>

            <!-- 地点 + 导航 -->
            <view class="my-sched__meta">
              <text class="my-sched__meta-loc">{{ pickText(it.activity.location, lang) }}</text>
              <text class="my-sched__meta-nav" @tap.stop="comingSoon"
                >{{ t('schedule.nav') }}↗</text
              >
            </view>

            <!-- 前台报名人数（活动基数 + 报名数） -->
            <view class="my-sched__people">
              <text class="my-sched__people-icon"><Icon name="users" :size="12" /></text>
              <text class="my-sched__people-text">{{
                t('schedule.peopleSignedUp', { count: frontSignupCount(it.activity) })
              }}</text>
            </view>

            <!-- 操作行：直播/回放 + 分享 + 用户报名状态标签 -->
            <view class="my-sched__actions">
              <view
                v-if="it.live"
                class="my-sched__action"
                :class="{ 'my-sched__action--live': it.live === 'live' }"
                hover-class="my-sched__action--press"
                :hover-stay-time="80"
                @tap.stop="comingSoon"
              >
                <view v-if="it.live === 'live'" class="my-sched__live-dot" />
                <text v-else class="my-sched__action-icon">
                  <Icon :name="it.live === 'replay' ? 'play' : 'live'" :size="14" />
                </text>
                <text class="my-sched__action-text">{{ liveLabel(it.live) }}</text>
              </view>

              <view
                class="my-sched__action"
                hover-class="my-sched__action--press"
                :hover-stay-time="80"
                @tap.stop="comingSoon"
              >
                <text class="my-sched__action-icon"><Icon name="share" :size="14" /></text>
                <text class="my-sched__action-text">{{ t('schedule.share') }}</text>
              </view>

              <view class="my-sched__actions-right">
                <StatusTag
                  v-if="it.ended"
                  type="default"
                  :text="t('schedule.attended')"
                />
                <StatusTag v-else type="brand" :text="t('schedule.registered')" />
              </view>
            </view>
          </view>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.my-sched {
  min-height: 100vh;
  background: $color-surface;
  /* 末尾留出安全区，避免内容贴底（本页非 tab 页，无原生 tabBar） */
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-8});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 日期 Tab 栏：白底 + 底部发丝线（原型 .date-tabs，sticky 于标题栏下） */
  &__tabs {
    background: $color-surface;
    border-bottom: $hairline;
    padding: 0 $space-1;
  }
}

/* ───────────── 竖向时间轴 ───────────── */
.my-sched__timeline {
  position: relative;
  padding: $space-1 0 $space-8;

  /* 中间竖线（落在左时间列右边缘 rpx(54) 处） */
  &::before {
    content: '';
    position: absolute;
    left: rpx(54);
    top: 0;
    bottom: 0;
    width: rpx(2);
    background: $color-bg-page;
    z-index: 0;
  }
}

.my-sched__item {
  display: flex;
  position: relative;
}

/* 左：时间列 */
.my-sched__time {
  position: relative;
  z-index: 1;
  width: rpx(54);
  flex-shrink: 0;
  padding-right: $space-3;
  text-align: right;
  display: flex;
  flex-direction: column;
}

.my-sched__time-num {
  padding-top: $space-5;
  @include text($fs-body, 1, $fw-bold, $color-brand-primary);

  &.is-ended {
    color: $color-text-tertiary;
  }
}

.my-sched__time-date {
  margin-top: $space-1;
  @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
}

/* 圆点（叠在竖线上） */
.my-sched__dot {
  position: absolute;
  right: rpx(-5);
  top: rpx(24);
  width: rpx(10);
  height: rpx(10);
  border-radius: $radius-pill;
  z-index: 2;

  /* 进行中（直播中）：品牌色实心 */
  &--active {
    background: $color-brand-primary;
  }

  /* 其余：空心 + 灰色描边 */
  &--future {
    background: $color-surface;
    border: rpx(2) solid $color-divider;
  }
}

/* 右：内容卡 */
.my-sched__card {
  flex: 1;
  min-width: 0;
  position: relative;
  z-index: 1;
  margin: $space-2 $page-padding $space-2 $space-5;
  padding: $space-3 $space-4;
  background: $color-surface;
  border-radius: $radius-md;
  box-shadow: $elev-1;
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.98);
  }
}

.my-sched__title {
  display: block;
  margin-bottom: $space-1;
  @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);

  &.is-ended {
    color: $color-text-tertiary;
  }
}

/* 地点 + 导航 */
.my-sched__meta {
  display: flex;
  align-items: center;
  gap: $space-1;
  margin-bottom: $space-2;
}

.my-sched__meta-loc {
  @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
  @include ellipsis;
  min-width: 0;
}

.my-sched__meta-nav {
  flex-shrink: 0;
  @include text($fs-caption, 1.5, $fw-semibold, $color-brand-primary);
}

/* 报名人数 */
.my-sched__people {
  display: flex;
  align-items: center;
  gap: $space-1;
  margin-bottom: $space-3;
}

.my-sched__people-icon {
  display: inline-flex;
  color: $color-text-tertiary;
}

.my-sched__people-text {
  @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
}

/* 操作行 */
.my-sched__actions {
  display: flex;
  align-items: center;
  gap: $space-2;
  padding-top: $space-2;
  border-top: $border-width solid $color-bg-page;
}

.my-sched__action {
  display: flex;
  align-items: center;
  gap: $space-1;
  padding: rpx(5) $space-2;
  border-radius: $radius-sm;
  border: $border-width solid $color-divider;
  background: $color-surface;
  transition: opacity $motion-fast $ease-standard;
  @include text($fs-caption, 1, $fw-medium, $color-text-secondary);

  &--press {
    opacity: 0.7;
  }

  /* 直播中：红色描边 */
  &--live {
    color: $color-error;
    border-color: rgba($color-error, 0.3);
  }
}

.my-sched__action-icon {
  display: inline-flex;
  color: inherit;
}

.my-sched__action-text {
  color: inherit;
}

/* 直播中闪烁点 */
.my-sched__live-dot {
  width: rpx(6);
  height: rpx(6);
  border-radius: $radius-pill;
  background: $color-error;
  animation: my-sched-live-blink 1.2s infinite;
}

.my-sched__actions-right {
  margin-left: auto;
  display: flex;
  align-items: center;
}

@keyframes my-sched-live-blink {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.3;
  }
}
</style>
