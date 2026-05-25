<!--
  HICOOL 2026 · 日程列表页（US-033）

  原型基线：E:\AI\summit_html_codex\schedule.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏（tabBar 根页，无返回箭头 / 不渲染原型里无功能的更多·信息装饰图标）；
  - 日期 Tab：按可见日期动态显示（1-3 天），含当前自然日默认选当天否则首个可用（DateTabs underline 变体）；
  - 分舞台筛选：已启用分舞台动态展示、可展开收起、单选切换（再点取消＝回到全部）（FilterChips collapsible+allowDeselect）；
  - 活动卡：日期时间 / 标题(进详情) / 地点+导航 / 前台报名人数(基数+报名数) /
    报名状态标签·用户报名按钮·直播状态标签【三者独立展示】(各取独立状态字段，见 utils/activityStatus)；
  - 直播按钮规则：未结束+配房间号+可直播→直播/直播中；已结束→不显示直播；回放开关+回放链接→回放；未配→不显示；
  - 报名交互：未购票提示并跳购票页；已购票当前页提示报名成功并加入我的日程（乐观更新）；仅标题进详情。

  三态：加载骨架 / 接口失败可重试 / 全量空态；当前日期+分舞台过滤后为空显示列表内空态。
  第三方（保利威直播/回放、地图导航、分享）走后续 US-013 适配层，本期点击优雅降级为「敬请期待」轻提示，不阻塞主链路。
-->
<script setup lang="ts">
import { computed, nextTick, reactive } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useSchedule } from '@/composables/useSchedule'
import { submitSignup } from '@/services/activity'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatMonthDay, formatTabDay, formatTabWeekday } from '@/utils/scheduleDate'
import { isActivityEnded, liveAction, type LiveAction } from '@/utils/activityStatus'
import { frontSignupCount } from '@/types'
import type { Activity, Lang, SignupStatus } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  days,
  stages,
  activeStageId,
  activeDate,
  currentActivities,
  isEmptyAll,
  load,
  markSigned,
} = useSchedule()

// 日期 Tab：由可见日期派生「8月18日 / 周四」两行（contract label 为合并文案不适配两行，故另算）。
// 返回结构匹配 DateTabs 的 DateTabItem（key/label/sub），靠结构化类型对齐，无需跨 .vue 导入类型。
const dateTabItems = computed(() =>
  days.value.map((d) => ({
    key: d.date,
    label: formatTabDay(d.date, lang.value),
    sub: formatTabWeekday(d.date, lang.value),
  })),
)

// 分舞台选项（service 已过滤已启用 + 按 sortOrder 升序）。匹配 FilterChips 的 ChipOption（label/value）。
const stageOptions = computed(() =>
  stages.value.map((s) => ({ label: pickText(s.name, lang.value), value: s.id })),
)

// 卡片视图模型：预派生「已结束(置灰)」与「直播动作」，避免模板内重复计算。
interface ActCardVM {
  activity: Activity
  ended: boolean
  live: LiveAction | null
}
const cards = computed<ActCardVM[]>(() =>
  currentActivities.value.map((a) => ({
    activity: a,
    ended: isActivityEnded(a),
    live: liveAction(a),
  })),
)

/** 报名状态标签映射（活动维度，独立展示其一）。 */
const SIGNUP_TAG: Record<SignupStatus, { type: 'success' | 'default' | 'warning'; key: string }> = {
  open: { type: 'success', key: 'schedule.signupOpen' },
  not_started: { type: 'default', key: 'schedule.signupNotStarted' },
  closed: { type: 'default', key: 'schedule.signupClosed' },
  full: { type: 'warning', key: 'schedule.signupFull' },
}

/** 直播按钮文案。 */
function liveLabel(a: LiveAction): string {
  if (a === 'live') return t('schedule.liveNow')
  if (a === 'replay') return t('schedule.replay')
  return t('schedule.live')
}

/** 用户可报名：未报名 + 活动报名开放（独立展示其二＝用户报名按钮）。 */
function canRegister(a: Activity): boolean {
  return a.userSignupStatus === 'not_signed' && a.signupStatus === 'open'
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

/** 报名：先校验购票 → 未购票提示并跳购票页；已购票成功并加入我的日程（乐观更新）。 */
async function handleRegister(a: Activity): Promise<void> {
  try {
    const res = await submitSignup({ activityId: a.id })
    showToast(pickText(res.message, lang.value))
    if (res.needPurchase) {
      // 跳购票页（US-037 未建则优雅降级提示）。
      setTimeout(() => navigateToLink('/pages/ticket/ticket', t('schedule.comingSoon')), 900)
      return
    }
    if (res.success) markSigned(a.id)
  } catch (e) {
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

/** 仅标题进活动详情（US-035 未建则优雅降级提示）。 */
function goDetail(a: Activity): void {
  navigateToLink(`/pages/activity/detail?id=${a.id}`, t('schedule.comingSoon'))
}

// 第三方能力（保利威直播/回放、地图导航、分享）待 US-013 适配层；本期统一轻提示降级。
function comingSoon(): void {
  showToast(t('schedule.comingSoon'))
}

onLoad(() => {
  load()
})
</script>

<template>
  <view class="schedule">
    <!-- 顶部品牌标题栏（tabBar 根页：无返回） -->
    <AppNavBar :title="t('schedule.navTitle')" :show-back="false" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="schedule__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('schedule.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 全量空态 -->
    <EmptyState v-else-if="isEmptyAll" :text="t('schedule.empty')" />

    <!-- 正常 -->
    <template v-else>
      <!-- 筛选面板：日期 Tab + 分舞台单选 -->
      <view class="schedule__filter">
        <DateTabs v-model="activeDate" variant="underline" :days="dateTabItems" />
        <view class="schedule__stages">
          <FilterChips
            v-model="activeStageId"
            :options="stageOptions"
            allow-deselect
            collapsible
            :expand-label="t('schedule.expandStages', { count: stageOptions.length })"
            :collapse-label="t('schedule.collapseStages')"
          />
        </view>
      </view>

      <!-- 活动列表 -->
      <view class="schedule__list">
        <EmptyState v-if="!cards.length" :text="t('schedule.noActivities')" />

        <view v-for="c in cards" :key="c.activity.id" class="act-card">
          <view class="act-card__inner">
            <!-- 左：时间列 -->
            <view class="act-card__time" :class="{ 'is-ended': c.ended }">
              <text class="act-card__time-num">{{ c.activity.startTime }}</text>
              <text class="act-card__time-date">{{ formatMonthDay(c.activity.date) }}</text>
              <view class="act-card__time-bar" />
            </view>

            <!-- 右：内容列 -->
            <view class="act-card__content">
              <!-- 标题行 + 报名状态标签（独立其一） -->
              <view class="act-card__title-row">
                <text
                  class="act-card__title"
                  :class="{ 'is-ended': c.ended }"
                  @tap="goDetail(c.activity)"
                  >{{ pickText(c.activity.title, lang) }}</text
                >
                <StatusTag
                  class="act-card__signup-tag"
                  :type="SIGNUP_TAG[c.activity.signupStatus].type"
                  :text="t(SIGNUP_TAG[c.activity.signupStatus].key)"
                />
              </view>

              <!-- 地点 + 导航 -->
              <view class="act-card__loc">
                <text class="act-card__loc-pin"><Icon name="location" :size="13" /></text>
                <text class="act-card__loc-text">{{ pickText(c.activity.location, lang) }}</text>
                <text class="act-card__loc-nav" @tap="comingSoon">{{ t('schedule.nav') }}↗</text>
              </view>

              <!-- 前台报名人数（活动基数 + 报名数） -->
              <view class="act-card__people">
                <text class="act-card__people-icon"><Icon name="users" :size="12" /></text>
                <text class="act-card__people-text">{{
                  t('schedule.peopleSignedUp', { count: frontSignupCount(c.activity) })
                }}</text>
              </view>

              <!-- 操作行：直播/回放（独立其三） + 分享 + 用户报名按钮/状态（独立其二） -->
              <view class="act-card__actions">
                <view
                  v-if="c.live"
                  class="act-card__action"
                  :class="{ 'act-card__action--live': c.live === 'live' }"
                  hover-class="act-card__action--press"
                  :hover-stay-time="80"
                  @tap="comingSoon"
                >
                  <view v-if="c.live === 'live'" class="act-card__live-dot" />
                  <text v-else class="act-card__action-icon">
                    <Icon :name="c.live === 'replay' ? 'play' : 'live'" :size="14" />
                  </text>
                  <text class="act-card__action-text">{{ liveLabel(c.live) }}</text>
                </view>

                <view
                  class="act-card__action"
                  hover-class="act-card__action--press"
                  :hover-stay-time="80"
                  @tap="comingSoon"
                >
                  <text class="act-card__action-icon"><Icon name="share" :size="14" /></text>
                  <text class="act-card__action-text">{{ t('schedule.share') }}</text>
                </view>

                <view class="act-card__actions-right">
                  <view
                    v-if="canRegister(c.activity)"
                    class="act-card__register"
                    hover-class="act-card__register--press"
                    :hover-stay-time="80"
                    @tap="handleRegister(c.activity)"
                  >
                    <text class="act-card__register-text">{{ t('schedule.register') }}</text>
                  </view>
                  <StatusTag
                    v-else-if="c.activity.userSignupStatus === 'signed'"
                    type="brand"
                    :text="t('schedule.registered')"
                  />
                  <StatusTag
                    v-else-if="c.activity.userSignupStatus === 'ended'"
                    type="default"
                    :text="t('schedule.attended')"
                  />
                </view>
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
.schedule {
  min-height: 100vh;
  background: $color-surface;
  /* 末尾留出原生 tabBar + 安全区，避免列表被底部导航遮挡 */
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$tabbar-height} + #{$space-4});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 筛选面板（原型 .schedule-filter-panel，浅底） */
  &__filter {
    background: $color-bg-subtle;
    padding: 0 $page-padding $space-2;
  }

  &__stages {
    padding-top: $space-3;
  }

  &__list {
    padding: $space-4 $space-3 0;
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }
}

/* ───────────── 活动卡片（左时间列 + 右内容列） ───────────── */
.act-card {
  @include card;
  padding: $space-3;

  &__inner {
    display: flex;
    align-items: flex-start;
  }

  /* 左：时间列 */
  &__time {
    position: relative;
    width: rpx(54);
    flex-shrink: 0;
    padding-right: $space-3;
    display: flex;
    flex-direction: column;
  }

  &__time-num {
    @include text($fs-h2, 1, $fw-bold, $color-brand-primary);
  }

  &__time-date {
    margin-top: rpx(3);
    @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
  }

  /* 时间列右侧竖向强调条 */
  &__time-bar {
    position: absolute;
    right: 0;
    top: rpx(2);
    width: rpx(2);
    height: rpx(32);
    background: $color-brand-primary;
    border-radius: rpx(1);
  }

  /* 已结束：时间与强调条置灰 */
  &__time.is-ended {
    .act-card__time-num {
      color: $color-text-tertiary;
    }
    .act-card__time-bar {
      background: $color-divider;
    }
  }

  /* 右：内容列 */
  &__content {
    flex: 1;
    min-width: 0;
    padding-left: $space-3;
  }

  &__title-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: $space-2;
    margin-bottom: $space-1;
  }

  &__title {
    flex: 1;
    @include text($fs-body, $lh-h3, $fw-bold, $color-text-title);

    &.is-ended {
      color: $color-text-tertiary;
    }
  }

  &__signup-tag {
    flex-shrink: 0;
  }

  /* 地点 + 导航 */
  &__loc {
    display: flex;
    align-items: center;
    gap: $space-1;
    margin-bottom: $space-2;
  }

  &__loc-pin {
    display: inline-flex;
    color: $color-brand-primary;
  }

  &__loc-text {
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
    @include ellipsis;
    flex: 1;
    min-width: 0;
  }

  &__loc-nav {
    flex-shrink: 0;
    @include text($fs-caption, 1.5, $fw-semibold, $color-brand-primary);
  }

  /* 报名人数 */
  &__people {
    display: flex;
    align-items: center;
    gap: $space-1;
    margin-bottom: $space-3;
  }

  &__people-icon {
    display: inline-flex;
    color: $color-text-tertiary;
  }

  &__people-text {
    @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
  }

  /* 操作行：直播/回放 + 分享 + 报名 */
  &__actions {
    display: flex;
    align-items: center;
    gap: $space-2;
    padding-top: $space-2;
    border-top: $border-width solid $color-bg-subtle;
  }

  &__action {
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

  &__action-icon {
    display: inline-flex;
    color: inherit;
  }

  &__action-text {
    color: inherit;
  }

  /* 直播中闪烁点 */
  &__live-dot {
    width: rpx(6);
    height: rpx(6);
    border-radius: $radius-pill;
    background: $color-error;
    animation: act-live-blink 1.2s infinite;
  }

  &__actions-right {
    margin-left: auto;
    display: flex;
    align-items: center;
  }

  /* 立即报名：品牌渐变胶囊 */
  &__register {
    padding: rpx(6) $space-4;
    border-radius: $radius-pill;
    background: $gradient-brand;
    box-shadow: $elev-1;
    transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
      opacity: 0.9;
    }
  }

  &__register-text {
    @include text($fs-body, 1, $fw-semibold, $color-text-inverse);
  }
}

@keyframes act-live-blink {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.3;
  }
}
</style>
