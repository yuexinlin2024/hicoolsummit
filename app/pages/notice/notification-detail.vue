<!--
  HICOOL 2026 · 通知详情页（US-057）

  原型基线：E:\AI\summit_html_codex\notification-detail.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「通知详情」+ 返回（AppNavBar brand；原型返回 → notification-list；
    原型右上『圆圈信息』无功能装饰不渲染；原型底部 4 项假底栏（非 tab 页）不渲染）。
  - 通知头部卡 notice-hero：类型图标(tone 配色) + 标签(StatusTag·tone) + 标题 + 发送时间 + 发送主体。
  - 「通知内容」卡（富文本正文）→「关联信息」卡（通知类型/跳转页面/关联对象/状态 + 补充说明 tip-box）。
  - 底部固定操作栏：返回通知列表（次按钮） + 主操作（actionLabel → navigateToLink(link) 优雅降级）。
  - 通知类型按颜色与跳转规则区分：tone 驱动图标/标签配色，link 驱动主操作跳转目标（AC#3）。

  两态：加载骨架 / 接口失败可重试 / 记录不存在空态。
  dev 预览：?id=n_card_req / n_agenda / n_card_approved / n_card_rejected / n_signup / n_invite。
-->
<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useNoticeDetail } from '@/composables/useNoticeDetail'
import { noticeIconName, noticeTagKey, noticeTone, toneToStatusType } from '@/utils/noticeVisual'
import { navigateToLink } from '@/utils/nav'
import { pickText } from '@/utils/lang'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, notice, load } = useNoticeDetail()
const noticeId = ref('')

/** tone（图标/标签配色）。 */
const tone = computed(() => (notice.value ? noticeTone(notice.value) : 'gray'))
/** 标签语义色（StatusTag type）。 */
const tagStatus = computed(() => toneToStatusType(tone.value))
/** 标签文案（按 type 派生）。 */
const tagText = computed(() => (notice.value ? t(noticeTagKey(notice.value.type)) : ''))
/** 图标语义名。 */
const iconName = computed(() => (notice.value ? noticeIconName(notice.value) : 'notification'))

function reload(): void {
  load(noticeId.value)
}

/** 主操作：跳转关联目标（优雅降级）。 */
function goAction(): void {
  navigateToLink(notice.value?.link, t('notification.comingSoon'))
}

/** 返回通知列表（navigateBack；失败回退到列表页）。 */
function backToList(): void {
  uni.navigateBack({
    fail: () => uni.navigateTo({ url: '/pages/notice/notification-list' }),
  })
}

onLoad((query) => {
  noticeId.value = (query?.id as string) || 'n_card_req'
  load(noticeId.value)
})
</script>

<template>
  <view class="nd">
    <AppNavBar :title="t('notification.detailNavTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="nd__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('notification.detailLoadError')"
      :retry-text="t('common.retry')"
      @retry="reload"
    />

    <!-- 通知不存在 -->
    <EmptyState v-else-if="!notice" :text="t('notification.detailEmpty')" />

    <!-- 正常 -->
    <template v-else>
      <view class="nd__body">
        <!-- 头部卡 -->
        <view class="notice-hero">
          <view class="notice-hero__icon" :class="`notice-hero__icon--${tone}`">
            <Icon :name="iconName" :size="20" />
          </view>
          <view class="notice-hero__main">
            <StatusTag :type="tagStatus" :text="tagText" />
            <text class="notice-hero__title">{{ pickText(notice.title, lang) }}</text>
            <text class="notice-hero__meta">{{ t('notification.sentAtPrefix') + notice.createdAt }}</text>
            <text v-if="notice.sender" class="notice-hero__meta">{{ pickText(notice.sender, lang) }}</text>
          </view>
        </view>

        <!-- 通知内容 -->
        <view class="section-card">
          <text class="section-card__title">{{ t('notification.sectionContent') }}</text>
          <text class="notice-content">{{ pickText(notice.content, lang) }}</text>
        </view>

        <!-- 关联信息 -->
        <view class="section-card">
          <text class="section-card__title">{{ t('notification.sectionRelated') }}</text>
          <view class="info-grid">
            <view class="info-item">
              <text class="info-item__label">{{ t('notification.infoType') }}</text>
              <text class="info-item__value">{{ tagText }}</text>
            </view>
            <view v-if="notice.related && notice.related.target" class="info-item">
              <text class="info-item__label">{{ t('notification.infoTarget') }}</text>
              <text class="info-item__value">{{ pickText(notice.related.target, lang) }}</text>
            </view>
            <view v-if="notice.related && notice.related.object" class="info-item">
              <text class="info-item__label">{{ t('notification.infoObject') }}</text>
              <text class="info-item__value">{{ pickText(notice.related.object, lang) }}</text>
            </view>
            <view v-if="notice.related && notice.related.status" class="info-item">
              <text class="info-item__label">{{ t('notification.infoStatus') }}</text>
              <text class="info-item__value">{{ pickText(notice.related.status, lang) }}</text>
            </view>
            <view v-if="notice.tip" class="info-item info-item--full">
              <text class="info-item__label">{{ t('notification.infoTip') }}</text>
              <view class="info-item__tip">{{ pickText(notice.tip, lang) }}</view>
            </view>
          </view>
        </view>
      </view>

      <!-- 底部操作栏 -->
      <view class="nd__actions">
        <view
          class="nd__btn nd__btn--secondary"
          hover-class="nd__btn--press"
          :hover-stay-time="80"
          @tap="backToList"
        >
          <text>{{ t('notification.btnBack') }}</text>
        </view>
        <view
          v-if="notice.actionLabel"
          class="nd__btn nd__btn--primary"
          hover-class="nd__btn--press"
          :hover-stay-time="80"
          @tap="goAction"
        >
          <text>{{ pickText(notice.actionLabel, lang) }}</text>
        </view>
      </view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.nd {
  min-height: 100vh;
  background: $color-bg-page;

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 正文留底部操作栏 + 安全区 */
  &__body {
    padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(68)} + #{$space-6});
  }

  /* ───────────── 底部操作栏（原型 .bottom-action） ───────────── */
  &__actions {
    position: fixed;
    bottom: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 100%;
    max-width: $page-max-width;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    gap: $space-2;
    padding: $space-2 $page-padding calc(env(safe-area-inset-bottom) + #{$space-2});
    background: $color-surface;
    box-shadow: 0 -1px 8px rgba(0, 0, 0, 0.06);
    z-index: $z-sticky;
  }

  &__btn {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    height: rpx(48);
    border-radius: $radius-md;
    transition: opacity $motion-fast $ease-standard;
    @include text($fs-body, 1, $fw-semibold);

    &--press {
      opacity: 0.85;
    }

    &--secondary {
      background: $color-bg-subtle;
      color: $color-text-secondary;
    }

    &--primary {
      background: $gradient-brand;
      color: $color-text-inverse;
    }
  }
}

/* ───────────── 头部卡（原型 .notice-hero） ───────────── */
.notice-hero {
  @include card;
  margin: $space-4 $page-padding 0;
  padding: $space-4;
  display: flex;
  gap: $space-3;
  align-items: flex-start;

  &__icon {
    width: rpx(88);
    height: rpx(88);
    border-radius: $radius-pill;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;

    /* tone 配色（与列表 notify-item__icon 同调色板；&--xxx 须匹配 noticeTone() 字面量） */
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

  &__main {
    flex: 1;
    min-width: 0;
  }

  &__title {
    display: block;
    margin-top: $space-2;
    @include text($fs-h3, 1.5, $fw-bold, $color-text-title);
  }

  &__meta {
    display: block;
    margin-top: rpx(6);
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
  }
}

/* ───────────── 分区卡（原型 .section-card） ───────────── */
.section-card {
  @include card;
  margin: $space-3 $page-padding 0;
  padding: $space-4;

  &__title {
    display: block;
    margin-bottom: $space-3;
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
  }
}

.notice-content {
  display: block;
  @include text($fs-body, 1.9, $fw-regular, $color-text-secondary);
  text-align: justify;
}

/* 关联信息 grid（原型 .info-grid 两列） */
.info-grid {
  display: flex;
  flex-wrap: wrap;
}

.info-item {
  width: 50%;
  box-sizing: border-box;
  margin-bottom: $space-3;

  &:nth-child(odd) {
    padding-right: $space-2;
  }

  &--full {
    width: 100%;
    padding-right: 0;
    margin-bottom: 0;
  }

  &__label {
    display: block;
    margin-bottom: rpx(4);
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__value {
    display: block;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-title);
    word-break: break-all;
  }

  /* 补充说明（原型 .tip-box，浅品牌底） */
  &__tip {
    padding: $space-3;
    border-radius: $radius-md;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.7, $fw-regular, $color-brand-primary);
  }
}
</style>
