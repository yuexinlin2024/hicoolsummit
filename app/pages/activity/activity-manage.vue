<!--
  HICOOL 2026 · 活动管理首页（移动，US-076）

  原型基线：E:\AI\summit_html_codex\activity-manage.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「活动管理」（非 tab 页，自 我的 / 活动详情 navigateTo 进入 → AppNavBar 默认 showBack）；
    原型右侧无功能的 更多·信息装饰图标【不渲染】（同「不臆造无功能控件」口径）。
  - 活动概览卡（品牌渐变）：标签「我负责的活动」+ 状态徽标(进行中) + 活动名 + meta(日期时间 · 地点)
    + 数据概览统计（点击「报名人数」进入活动详情报名观众 Tab）。
  - 「活动是否开启」开关卡：title「活动是否开启」+ desc「关闭后观众将无法查看和报名」+ 自定义 switch。
  - 分区：AI 工具(AI 智能导入) / 内容管理(编辑活动·添加嘉宾·添加议程) / 运营工具(活动签到码)。
    各入口图标多彩渐变贴片 1:1 原型；点击经 navigateToLink 跳对应页（未建则降级「敬请期待」）。

  门控（AC#2「入口仅对被配置为活动负责人的用户显示」）：见 useActivityManage。
    非负责人 → 渲染「仅活动负责人可访问」态，不展示管理内容。dev 预览 ?preview=1 强制显示管理分支。

  三态：加载骨架 / 接口失败可重试 / 门控态（非负责人）。

  【有意取舍·已决策】
  ① 数据概览：原型概览卡仅 3 项(报名人数/嘉宾/议程)，AC#3 明列「浏览量/报名数/嘉宾数/议程数(无签到数)」
     → 按 AC 业务数据补「浏览量」为首项(管理可见、前台不展示，US-035)，不补签到数；4 项等分网格（业务数据看 PRD、布局沿用原型概览卡）。同 US-041 按 AC 补 保存/分享 口径。
  ② 「直播配置入口」：AC#4 列出，但原型 activity-manage【无该入口行】；直播配置(直播开关/保利威房间号/回放)
     是【编辑活动页(US-077)】的字段域 → 经「编辑活动」入口进入，本页不臆造独立的直播配置行（同「不臆造原型外元素」、US-043 不臆造扫码控件口径）。
  ③ toggle 文案沿用原型「活动是否开启 / 关闭后观众将无法查看和报名」(布局/文案看原型)，对应 AC「活动报名开关」业务概念。
-->
<script setup lang="ts">
import { computed, nextTick, reactive } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useActivityManage } from '@/composables/useActivityManage'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatTabDay } from '@/utils/scheduleDate'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, activity, isManager, load, toggleOpen, setPreviewManager } =
  useActivityManage()

/** 概览卡 meta：日期时间 · 地点（原型 overview-meta）。 */
const metaText = computed(() => {
  const a = activity.value
  if (!a) return ''
  return `${formatTabDay(a.date, lang.value)} ${a.startTime}-${a.endTime} · ${pickText(a.location, lang.value)}`
})

// ── 轻提示（瞬时反馈，非表单错误）──
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = false
  nextTick(() => {
    toast.show = true
  })
}

/**
 * 切换「活动是否开启」（报名开关）。乐观更新在 composable 内完成（开关即时翻转），
 * toast 在 service await 结算后触发（同 US-062 异步 toast 口径）。
 */
async function onToggle(): Promise<void> {
  const res = await toggleOpen()
  if (res === true) showToast(t('activityManage.toggledOn'))
  else if (res === false) showToast(t('activityManage.toggledOff'))
  else showToast(t('common.networkError'))
}

/** 报名人数 → 活动详情「报名观众」Tab（US-035 详情页既有 ?tab=audience）。 */
function goAudience(): void {
  const a = activity.value
  if (!a) return
  navigateToLink(`/pages/activity/detail?id=${a.id}&tab=audience`, t('activityManage.comingSoon'))
}

/** 跳转管理子页（带活动 id；未建则降级提示）。 */
function goSub(path: string): void {
  const a = activity.value
  if (!a) return
  navigateToLink(`${path}?id=${a.id}`, t('activityManage.comingSoon'))
}

onLoad((query) => {
  // dev 预览：?preview=1 强制显示管理分支（验证负责人视图，同 US-062 ?preview=1 口径，放 HASH 段）。
  if (query?.preview === '1') setPreviewManager(true)
  load(query?.id)
})
</script>

<template>
  <view class="amg">
    <AppNavBar :title="t('activityManage.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="amg__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('activityManage.loadError')"
      :retry-text="t('common.retry')"
      @retry="load()"
    />

    <!-- 非活动负责人：门控态（不展示管理内容） -->
    <EmptyState
      v-else-if="!isManager"
      :text="t('activityManage.gated')"
      :desc="t('activityManage.gatedDesc')"
    />

    <!-- 负责人：概览卡 + 开关 + 分区入口 -->
    <template v-else-if="activity">
      <!-- 活动概览卡（品牌渐变） -->
      <view class="amg-overview">
        <view class="amg-overview__top">
          <text class="amg-overview__label">{{ t('activityManage.overviewLabel') }}</text>
          <text class="amg-overview__status">{{ t(`activityManage.status.${activity.status}`) }}</text>
        </view>
        <text class="amg-overview__title">{{ pickText(activity.title, lang) }}</text>
        <text class="amg-overview__meta">{{ metaText }}</text>
        <view class="amg-overview__stats">
          <view class="amg-stat">
            <text class="amg-stat__num">{{ activity.viewCount }}</text>
            <text class="amg-stat__label">{{ t('activityManage.stat.views') }}</text>
          </view>
          <view
            class="amg-stat amg-stat--clickable"
            hover-class="amg-stat--press"
            :hover-stay-time="80"
            @tap="goAudience"
          >
            <text class="amg-stat__num">{{ activity.signupCount }}</text>
            <text class="amg-stat__label">{{ t('activityManage.stat.signups') }}</text>
          </view>
          <view class="amg-stat">
            <text class="amg-stat__num">{{ activity.speakerCount }}</text>
            <text class="amg-stat__label">{{ t('activityManage.stat.speakers') }}</text>
          </view>
          <view class="amg-stat">
            <text class="amg-stat__num">{{ activity.agendaCount }}</text>
            <text class="amg-stat__label">{{ t('activityManage.stat.agendas') }}</text>
          </view>
        </view>
      </view>

      <!-- 活动是否开启 -->
      <view class="amg-card amg-card--toggle">
        <view class="amg-toggle__info">
          <text class="amg-toggle__title">{{ t('activityManage.toggleTitle') }}</text>
          <text class="amg-toggle__desc">{{ t('activityManage.toggleDesc') }}</text>
        </view>
        <view
          class="amg-switch"
          :class="{ 'is-on': activity.signupEnabled }"
          role="switch"
          @tap="onToggle"
        >
          <view class="amg-switch__knob" />
        </view>
      </view>

      <!-- AI 工具 -->
      <text class="amg-section">{{ t('activityManage.sectionAi') }}</text>
      <view class="amg-card">
        <view
          class="amg-item"
          hover-class="amg-item--press"
          :hover-stay-time="80"
          @tap="goSub('/pages/activity/ai-import')"
        >
          <view class="amg-item__icon amg-item__icon--ai"><Icon name="robot" :size="9" /></view>
          <text class="amg-item__text">{{ t('activityManage.aiImport') }}</text>
          <text class="amg-item__count">{{ t('activityManage.aiImportHint') }}</text>
          <text class="amg-item__chevron"><Icon name="arrowRight" :size="8" /></text>
        </view>
      </view>

      <!-- 内容管理 -->
      <text class="amg-section">{{ t('activityManage.sectionContent') }}</text>
      <view class="amg-card">
        <view
          class="amg-item"
          hover-class="amg-item--press"
          :hover-stay-time="80"
          @tap="goSub('/pages/activity/activity-edit')"
        >
          <view class="amg-item__icon amg-item__icon--edit"><Icon name="edit" :size="9" /></view>
          <text class="amg-item__text">{{ t('activityManage.editActivity') }}</text>
          <text class="amg-item__chevron"><Icon name="arrowRight" :size="8" /></text>
        </view>
        <view
          class="amg-item"
          hover-class="amg-item--press"
          :hover-stay-time="80"
          @tap="goSub('/pages/activity/speaker-list')"
        >
          <view class="amg-item__icon amg-item__icon--speaker"><Icon name="users" :size="9" /></view>
          <text class="amg-item__text">{{ t('activityManage.addSpeaker') }}</text>
          <text class="amg-item__count">{{ t('activityManage.countSpeaker', { n: activity.speakerCount }) }}</text>
          <text class="amg-item__chevron"><Icon name="arrowRight" :size="8" /></text>
        </view>
        <view
          class="amg-item"
          hover-class="amg-item--press"
          :hover-stay-time="80"
          @tap="goSub('/pages/activity/agenda-list')"
        >
          <view class="amg-item__icon amg-item__icon--agenda"><Icon name="list" :size="9" /></view>
          <text class="amg-item__text">{{ t('activityManage.addAgenda') }}</text>
          <text class="amg-item__count">{{ t('activityManage.countAgenda', { n: activity.agendaCount }) }}</text>
          <text class="amg-item__chevron"><Icon name="arrowRight" :size="8" /></text>
        </view>
      </view>

      <!-- 运营工具 -->
      <text class="amg-section">{{ t('activityManage.sectionOps') }}</text>
      <view class="amg-card">
        <view
          class="amg-item"
          hover-class="amg-item--press"
          :hover-stay-time="80"
          @tap="goSub('/pages/activity/checkin-qrcode')"
        >
          <view class="amg-item__icon amg-item__icon--checkin"><Icon name="scan" :size="9" /></view>
          <text class="amg-item__text">{{ t('activityManage.checkin') }}</text>
          <text class="amg-item__count">
            {{ activity.checkinReady ? t('activityManage.checkinReady') : t('activityManage.checkinNotReady') }}
          </text>
          <text class="amg-item__chevron"><Icon name="arrowRight" :size="8" /></text>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.amg {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-5 $page-padding;
  }
}

/* ───────── 活动概览卡（原型 .overview-card，品牌渐变） ───────── */
.amg-overview {
  position: relative;
  margin: $space-4 $space-4 0;
  padding: $space-4;
  border-radius: $radius-lg;
  background: $gradient-brand;
  overflow: hidden;

  /* 右上角装饰圆（原型 ::before） */
  &::before {
    content: '';
    position: absolute;
    right: rpx(-40);
    top: rpx(-40);
    width: rpx(240);
    height: rpx(240);
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.08);
  }

  &__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: $space-2;
  }

  &__label {
    @include text($fs-caption, 1.4, $fw-regular, rgba(255, 255, 255, 0.75));
  }

  &__status {
    padding: rpx(6) $space-3;
    border-radius: $radius-pill;
    background: rgba(255, 255, 255, 0.2);
    @include text($fs-caption, 1, $fw-semibold, $color-text-inverse);
  }

  &__title {
    display: block;
    @include text($fs-h2, 1.3, $fw-bold, $color-text-inverse);
    margin-bottom: $space-2;
  }

  &__meta {
    display: block;
    @include text($fs-caption, 1.4, $fw-regular, rgba(255, 255, 255, 0.8));
    margin-bottom: $space-4;
  }

  /* 数据概览：4 项等分网格（浏览量/报名人数/嘉宾/议程，AC#3 补浏览量、无签到数） */
  &__stats {
    position: relative;
    display: flex;
  }
}

.amg-stat {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  transition: opacity $motion-fast $ease-standard;

  /* &--clickable（报名人数 → 报名观众视图）：仅语义标记，反馈走 &--press。 */
  &--press {
    opacity: 0.7;
  }

  &__num {
    @include text($fs-h2, 1.2, $fw-bold, $color-text-inverse);
  }

  &__label {
    margin-top: rpx(4);
    @include text($fs-caption, 1.2, $fw-regular, rgba(255, 255, 255, 0.7));
  }
}

/* ───────── 通用白卡 ───────── */
.amg-card {
  @include card;
  margin: $space-3 $space-4 0;
  overflow: hidden;

  /* 活动开启开关行（原型 .toggle-row） */
  &--toggle {
    display: flex;
    align-items: center;
    padding: $space-4;
  }
}

/* ───────── 分区标题（原型 .section-label） ───────── */
.amg-section {
  display: block;
  padding: $space-4 $space-4 $space-2;
  @include text($fs-caption, 1.2, $fw-semibold, $color-text-secondary);
}

/* ───────── 活动开启开关 ───────── */
.amg-toggle {
  &__info {
    flex: 1;
  }

  &__title {
    display: block;
    @include text($fs-body, 1.4, $fw-semibold, $color-text-title);
    margin-bottom: $space-1;
  }

  &__desc {
    display: block;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
  }
}

/* 自定义 switch（原型 .toggle-switch；track 46×26，knob 20，on→品牌色 + 位移） */
.amg-switch {
  position: relative;
  flex-shrink: 0;
  width: rpx(92);
  height: rpx(52);
  border-radius: $radius-pill;
  background: $color-divider;
  transition: background $motion-base $ease-standard;

  &__knob {
    position: absolute;
    left: rpx(6);
    top: rpx(6);
    width: rpx(40);
    height: rpx(40);
    border-radius: 50%;
    background: $color-text-inverse;
    box-shadow: 0 rpx(2) rpx(8) rgba(0, 0, 0, 0.2);
    transition: transform $motion-base $ease-standard;
  }

  &.is-on {
    background: $color-brand-primary;

    .amg-switch__knob {
      transform: translateX(#{rpx(40)});
    }
  }
}

/* ───────── 管理列表项（原型 .manage-item） ───────── */
.amg-item {
  display: flex;
  align-items: center;
  padding: $space-3 $space-4;
  transition: background $motion-fast $ease-standard;

  & + & {
    border-top: 1px solid $color-divider;
  }

  &--press {
    background: $color-bg-page;
  }

  /* 多彩渐变图标贴片（原型 .manage-icon-wrap 内联渐变；无全局 token → 组件内具名常量，沿用 quickNav 取舍） */
  &__icon {
    flex-shrink: 0;
    width: rpx(68);
    height: rpx(68);
    margin-right: $space-3;
    border-radius: $radius-md;
    display: flex;
    align-items: center;
    justify-content: center;
    color: $color-text-inverse;

    &--ai {
      background: linear-gradient(135deg, #f472b6, #ec4899);
    }

    &--edit {
      background: linear-gradient(135deg, #a78bfa, #7c3aed);
    }

    &--speaker {
      background: linear-gradient(135deg, #34d399, #059669);
    }

    &--agenda {
      background: linear-gradient(135deg, #60a5fa, #2563eb);
    }

    &--checkin {
      background: linear-gradient(135deg, #fb923c, #ef4444);
    }
  }

  &__text {
    flex: 1;
    @include text($fs-body, 1.4, $fw-medium, $color-text-title);
  }

  &__count {
    margin-right: $space-1;
    @include text($fs-caption, 1.2, $fw-regular, $color-text-secondary);
  }

  &__chevron {
    display: inline-flex;
    color: $color-text-tertiary;
  }
}
</style>
