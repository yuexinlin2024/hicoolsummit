<!--
  HICOOL 2026 · 通知列表页（US-057）

  原型基线：E:\AI\summit_html_codex\notification-list.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「通知」+ 返回（AppNavBar brand·非 tab 页保留返回，原型返回 → my.html，
    AppNavBar 内置 navigateBack → 失败 switchTab 首页）；原型右上『圆圈信息』为无功能装饰图标不渲染；
    原型底部 4 项假底栏（非 tab 页）不渲染（沿用同域既有约定）。
  - 说明条 notice-tip → 白卡（section-label「最近通知」+ 通知项列表）。
  - 通知项（AC#2/#3）：左侧类型图标(tone 配色) + 未读红点(read=false) / 中间 标题+时间 / 描述 / 类型标签(StatusTag·tone 配色) + 操作按钮(部分通知)。
  - 未读红点：read=false 显示；按时间倒序（composable sortedNotices）；点项 → 详情并本地置已读（markRead + navigateTo）。
  - 通知类型按颜色与跳转规则区分：tone 驱动标签/图标配色（noticeVisual），link 驱动详情主操作跳转目标。

  三态：加载骨架 / 接口失败可重试 / 全量空态。
-->
<script setup lang="ts">
import { computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useNoticeList } from '@/composables/useNoticeList'
import { noticeIconName, noticeTagKey, noticeTone, toneToStatusType } from '@/utils/noticeVisual'
import { pickText } from '@/utils/lang'
import type { Lang, Notice } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, sortedNotices, isEmptyAll, load, markRead } = useNoticeList()

const EN_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/** 时间格式化：今天/昨天/M月D日/YYYY年M月D日（en：Today/Yesterday/MMM D[, YYYY]）。 */
function formatTime(s: string): string {
  if (!s) return ''
  const [datePart, timePart = ''] = s.split(' ')
  const parts = datePart.split('-').map((n) => parseInt(n, 10))
  if (parts.length < 3 || parts.some((n) => Number.isNaN(n))) return s
  const [y, m, d] = parts
  const now = new Date()
  const startOf = (yy: number, mm: number, dd: number) => new Date(yy, mm - 1, dd).getTime()
  const todayTs = startOf(now.getFullYear(), now.getMonth() + 1, now.getDate())
  const recTs = startOf(y, m, d)
  const dayMs = 86400000
  const hm = timePart ? ` ${timePart}` : ''
  if (recTs === todayTs) return `${t('notification.today')}${hm}`
  if (recTs === todayTs - dayMs) return `${t('notification.yesterday')}${hm}`
  const enMonth = EN_MONTHS[m - 1] ?? String(m)
  if (y === now.getFullYear()) {
    return lang.value === 'en' ? `${enMonth} ${d}` : `${m}月${d}日`
  }
  return lang.value === 'en' ? `${enMonth} ${d}, ${y}` : `${y}年${m}月${d}日`
}

/** 类型标签文案（按 type 派生 i18n key）。 */
function tagText(n: Notice): string {
  return t(noticeTagKey(n.type))
}

/** 点通知 → 详情（先本地置已读，列表 keep-alive 故返回时保留）。 */
function goDetail(n: Notice): void {
  markRead(n.id)
  uni.navigateTo({ url: `/pages/notice/notification-detail?id=${n.id}` })
}

onLoad(() => {
  load()
})
</script>

<template>
  <view class="nlist">
    <AppNavBar :title="t('notification.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="nlist__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('notification.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 全量空态 -->
    <EmptyState v-else-if="isEmptyAll" :text="t('notification.empty')" />

    <!-- 正常 -->
    <template v-else>
      <!-- 说明条 -->
      <view class="nlist__notice">{{ t('notification.notice') }}</view>

      <!-- 通知列表卡 -->
      <view class="nlist__card">
        <view class="nlist__label">{{ t('notification.sectionLabel') }}</view>

        <view
          v-for="n in sortedNotices"
          :key="n.id"
          class="notify-item"
          hover-class="notify-item--press"
          :hover-stay-time="80"
          @tap="goDetail(n)"
        >
          <!-- 左侧类型图标 + 未读红点 -->
          <view class="notify-item__icon-wrap">
            <view class="notify-item__icon" :class="`notify-item__icon--${noticeTone(n)}`">
              <Icon :name="noticeIconName(n)" :size="18" />
            </view>
            <view v-if="!n.read" class="notify-item__dot" />
          </view>

          <!-- 中间内容 -->
          <view class="notify-item__content">
            <view class="notify-item__row1">
              <text class="notify-item__title">{{ pickText(n.title, lang) }}</text>
              <text class="notify-item__time">{{ formatTime(n.createdAt) }}</text>
            </view>
            <text class="notify-item__desc">{{ pickText(n.content, lang) }}</text>
            <view class="notify-item__meta">
              <StatusTag :type="toneToStatusType(noticeTone(n))" :text="tagText(n)" />
              <view v-if="n.actionLabel" class="notify-item__btn">
                <text>{{ pickText(n.actionLabel, lang) }}</text>
              </view>
            </view>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.nlist {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 说明条（原型 .notice-tip，浅品牌底） */
  &__notice {
    margin: $space-3 rpx(28) 0;
    padding: $space-3;
    border-radius: $radius-md;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.7, $fw-regular, $color-brand-primary);
  }

  /* 通知白卡（原型 .white-card） */
  &__card {
    margin: $space-3 rpx(28) 0;
    background: $color-surface;
    border-radius: $radius-lg;
    overflow: hidden;
    box-shadow: $elev-1;
  }

  /* 分组标签（原型 .section-label） */
  &__label {
    padding: $space-3 $space-4 0;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
  }
}

/* ───────────── 通知项（原型 .notify-item） ───────────── */
.notify-item {
  display: flex;
  align-items: flex-start;
  padding: $space-4 $space-4;
  border-bottom: $border-width solid $color-bg-subtle;
  transition: background-color $motion-fast $ease-standard;

  &:last-child {
    border-bottom: none;
  }

  &--press {
    background: $color-bg-subtle;
  }

  /* 左侧图标区（相对定位承载未读红点） */
  &__icon-wrap {
    position: relative;
    flex-shrink: 0;
    margin-right: $space-3;
  }

  &__icon {
    width: rpx(80);
    height: rpx(80);
    border-radius: $radius-pill;
    display: flex;
    align-items: center;
    justify-content: center;

    /* tone 配色：背景浅色调 + 图标主色（Icon 继承 currentColor）。
       SCSS &--xxx 须与 noticeTone() 返回字面量一致（blue/green/gray/orange/red）。 */
    &--blue {
      background: rgba($color-brand-primary, 0.1);
      color: $color-brand-primary;
    }
    &--green {
      background: rgba($color-success, 0.1);
      color: $color-success;
    }
    &--gray {
      background: rgba($color-text-tertiary, 0.12);
      color: $color-text-secondary;
    }
    &--orange {
      background: rgba($color-warning, 0.1);
      color: $color-warning;
    }
    &--red {
      background: rgba($color-error, 0.1);
      color: $color-error;
    }
  }

  /* 未读红点（原型 .notify-dot） */
  &__dot {
    position: absolute;
    top: 0;
    right: 0;
    width: rpx(16);
    height: rpx(16);
    border-radius: $radius-pill;
    background: $color-error;
  }

  &__content {
    flex: 1;
    min-width: 0;
  }

  &__row1 {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: $space-2;
  }

  &__title {
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
    @include ellipsis;
    flex-shrink: 1;
    min-width: 0;
  }

  &__time {
    flex-shrink: 0;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__desc {
    display: block;
    margin-top: rpx(6);
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
  }

  &__meta {
    margin-top: $space-2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
    flex-wrap: wrap;
  }

  /* 操作按钮（原型 .notify-btn，品牌渐变小胶囊；整项 @tap 进详情，按钮随项触发） */
  &__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: rpx(12) $space-4;
    border-radius: $radius-md;
    background: $gradient-brand;
    @include text($fs-caption, 1, $fw-semibold, $color-text-inverse);
  }
}
</style>
