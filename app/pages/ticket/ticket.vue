<!--
  HICOOL 2026 · 购票页（US-037）

  原型基线：E:\AI\summit_html_codex\ticket.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「峰会门票」（非 tab 页，自日程/活动详情「未购票」跳转进入，保留返回箭头；
    原型右侧为空 nav-placeholder，无功能装饰，AppNavBar 自带占位保持标题居中）；
  - 头部渐变横幅：活动名 + 地点 + 日期（数据驱动）；
  - 票卡列表：观众票（免费·绿）/ VIP贵宾票（¥999·琥珀，含边框/底色微调与星标装饰），
    票种权益清单（勾选）+ 虚线分割 + 价格 + 购买按钮（票面穿孔缺口 ::notch 还原 ticket-card::before/after）；
  - 购票须知卡（info 图标 + 4 条须知，前导圆点）；
  - 交通指引卡（location 图标 + 自驾/公共交通）。

  业务行为（以 PRD/AC 为准）：
  - AC#1「仅引导购票不承载已持票查看」：本页只展示票种权益/价格/购买入口，不渲染已持门票（已持票走 my-ticket US-041）。
  - 购买动作【第三方降级】：真实购票/支付走 US-013 适配层 + feature flag，本期点击统一 showToast「敬请期待」
    （与 Codebase Patterns 第三方降级口径一致；轻量瞬时反馈非表单错误，不冲突「表单错误走 InlineError」）。
    按钮文案由票种数据驱动：免费票→「立即报名」，付费票→「立即购票」。
  - 三态：首屏骨架屏 / 接口失败可重试 ErrorState / 无可购票种空态 EmptyState。

  【有意取舍·已决策】票种按钮配色（免费绿 / VIP 琥珀）与 VIP 边框/底色/星标在原型中为硬编码、
  无对应全局 token —— 集中为组件内具名 SCSS 常量，主色阶尽量复用 $color-success/$color-warning，
  仅未 token 化的深一档与 VIP 描边/底色用局部常量（沿用 quickNav 多彩配色取舍口径）。
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getTicketPurchaseInfo } from '@/services/ticket'
import { pickText } from '@/utils/lang'
import type { Lang, TicketPurchaseInfo, TicketType } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const loading = ref(true)
const loadError = ref(false)
const info = ref<TicketPurchaseInfo | null>(null)

const ticketTypes = computed(() => info.value?.ticketTypes ?? [])

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    info.value = await getTicketPurchaseInfo()
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

/** 购买/报名：真实购票走第三方适配层（US-013），本期统一优雅降级提示。 */
function onBuy(): void {
  showToast(t('ticket.purchaseComingSoon'))
}

onMounted(load)
</script>

<template>
  <view class="ticket">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；右侧占位保持标题居中） -->
    <AppNavBar :title="t('ticket.navTitle')" />

    <!-- 头部渐变横幅 -->
    <view v-if="info" class="ticket-hero">
      <text class="ticket-hero__title">{{ pickText(info.eventTitle, lang) }}</text>
      <text class="ticket-hero__location">{{ pickText(info.eventLocation, lang) }}</text>
      <text class="ticket-hero__date">{{ pickText(info.eventDate, lang) }}</text>
    </view>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="ticket__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('ticket.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 无可购票种：空态 -->
    <EmptyState v-else-if="!ticketTypes.length" :text="t('ticket.empty')" />

    <!-- 正常 -->
    <template v-else>
      <!-- 票卡列表 -->
      <view class="ticket-list">
        <view
          v-for="tt in ticketTypes"
          :key="tt.id"
          class="ticket-card"
          :class="{ 'ticket-card--vip': tt.isVip, 'ticket-card--free': tt.isFree }"
        >
          <!-- 票面穿孔缺口（还原原型 ::before/::after 撕票口） -->
          <view class="ticket-card__notch ticket-card__notch--l" />
          <view class="ticket-card__notch ticket-card__notch--r" />

          <!-- 上半：票名 + 权益 -->
          <view class="ticket-card__top">
            <!-- VIP 星标装饰 -->
            <view v-if="tt.isVip" class="ticket-card__star">
              <Icon name="starFilled" :size="22" />
            </view>

            <view class="ticket-card__name-row">
              <text class="ticket-card__name">{{ pickText(tt.name, lang) }}</text>
              <text v-if="tt.subtitle" class="ticket-card__subtitle">{{
                pickText(tt.subtitle, lang)
              }}</text>
            </view>

            <view class="ticket-card__features">
              <view
                v-for="(b, i) in tt.benefits || []"
                :key="i"
                class="ticket-card__feature"
              >
                <Icon
                  name="check"
                  :size="14"
                  :color="tt.isFree ? '#10b981' : '#f59e0b'"
                />
                <text class="ticket-card__feature-text">{{ pickText(b, lang) }}</text>
              </view>
            </view>
          </view>

          <!-- 虚线分割 -->
          <view class="ticket-card__divider" />

          <!-- 下半：价格 + 购买按钮 -->
          <view class="ticket-card__bottom">
            <text v-if="tt.isFree" class="ticket-card__price-free">{{ t('ticket.free') }}</text>
            <view v-else class="ticket-card__price">
              <text class="ticket-card__currency">{{ t('ticket.currency') }}</text>
              <text class="ticket-card__amount">{{ tt.price }}</text>
              <text class="ticket-card__unit">{{ t('ticket.perPerson') }}</text>
            </view>

            <view
              class="ticket-card__btn"
              :class="tt.isFree ? 'ticket-card__btn--free' : 'ticket-card__btn--vip'"
              hover-class="ticket-card__btn--press"
              :hover-stay-time="80"
              @tap="onBuy"
            >
              <text class="ticket-card__btn-label">{{
                tt.isFree ? t('ticket.ctaRegister') : t('ticket.ctaBuy')
              }}</text>
              <Icon name="arrowRight" :size="14" color="#ffffff" />
            </view>
          </view>
        </view>
      </view>

      <!-- 购票须知 -->
      <view v-if="info && info.notice.length" class="info-card">
        <view class="info-card__title">
          <Icon name="info" :size="16" color="#f59e0b" />
          <text class="info-card__title-text">{{ t('ticket.noticeTitle') }}</text>
        </view>
        <view class="info-card__list">
          <view v-for="(n, i) in info.notice" :key="i" class="notice-item">
            <text class="notice-item__text">{{ pickText(n, lang) }}</text>
          </view>
        </view>
      </view>

      <!-- 交通指引 -->
      <view v-if="info && info.transport.length" class="info-card">
        <view class="info-card__title">
          <Icon name="location" :size="16" color="#4f46e5" />
          <text class="info-card__title-text">{{ t('ticket.transportTitle') }}</text>
        </view>
        <view class="transport-list">
          <view v-for="(item, i) in info.transport" :key="i" class="transport-item">
            <text class="transport-item__label">{{ pickText(item.label, lang) }}</text>
            <text class="transport-item__text">{{ pickText(item.text, lang) }}</text>
          </view>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
/* 票种配色（原型硬编码、无全局 token → 组件内具名常量；主色阶复用语义 token，仅深一档/VIP 描边底色为局部常量） */
$tk-free-to: #059669; // success 深一档
$tk-vip-to: #d97706; // warning 深一档
$tk-vip-border: #fbbf24;
$tk-vip-bg-top: #fffbeb;

.ticket {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__loading {
    padding: $space-4 $space-4 0;
  }
}

/* ───────────── 头部渐变横幅 ───────────── */
.ticket-hero {
  background: $gradient-brand;
  padding: $space-6 $space-5 $space-8;
  text-align: center;

  &__title {
    display: block;
    @include text($fs-h1, $lh-h2, $fw-bold, $color-text-inverse);
  }

  &__location {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, $lh-body, $fw-regular, rgba(255, 255, 255, 0.7));
  }

  &__date {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, $lh-body, $fw-regular, rgba(255, 255, 255, 0.85));
  }
}

/* ───────────── 票卡列表 ───────────── */
.ticket-list {
  display: flex;
  flex-direction: column;
  gap: $space-4;
  padding: $space-4 rpx(14) 0;
}

.ticket-card {
  position: relative;
  border-radius: $radius-lg;
  background: $color-surface;
  box-shadow: $elev-1;
  overflow: hidden;

  &--vip {
    border: rpx(2) solid $tk-vip-border;
    background: linear-gradient(180deg, $tk-vip-bg-top 0%, $color-surface 30%);
  }

  /* 票面穿孔缺口：与虚线分割同高，咬入卡片左右边缘形成撕票口 */
  &__notch {
    position: absolute;
    top: 50%;
    width: rpx(20);
    height: rpx(20);
    border-radius: $radius-pill;
    background: $color-bg-page;
    transform: translateY(-50%);
    z-index: 2;

    &--l {
      left: rpx(-10);
    }
    &--r {
      right: rpx(-10);
    }
  }

  &__top {
    position: relative;
    padding: $space-5 $space-5 $space-4;
  }

  &__star {
    position: absolute;
    top: $space-3;
    right: $space-5;
    color: $tk-vip-border;
    opacity: 0.25;
  }

  &__name-row {
    display: flex;
    align-items: baseline;
    gap: $space-2;
    margin-bottom: $space-4;
  }

  &__name {
    @include text($fs-h2, 1.2, $fw-bold, $color-text-title);
  }

  &__subtitle {
    @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
  }

  &__features {
    display: flex;
    flex-direction: column;
    gap: $space-2;
  }

  &__feature {
    display: flex;
    align-items: center;
    gap: $space-2;
  }

  &__feature-text {
    @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  }

  /* 虚线分割（撕票线） */
  &__divider {
    margin: 0 $space-5;
    border-top: rpx(2) dashed $color-divider;
  }

  &__bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: $space-4 $space-5 $space-5;
  }

  &__price {
    display: flex;
    align-items: baseline;
    gap: rpx(4);
  }

  &__currency {
    @include text($fs-body, 1, $fw-bold, $color-text-title);
  }

  &__amount {
    @include text(rpx(28), 1, $fw-bold, $color-text-title);
  }

  &__unit {
    @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
  }

  &__price-free {
    @include text(rpx(28), 1, $fw-bold, $color-success);
  }

  /* 购买按钮：胶囊渐变（免费绿 / VIP 琥珀），可点按压态 */
  &__btn {
    display: inline-flex;
    align-items: center;
    gap: rpx(6);
    height: rpx(40);
    padding: 0 $space-6;
    border-radius: $radius-pill;
    transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

    &--free {
      background: linear-gradient(135deg, $color-success 0%, $tk-free-to 100%);
    }
    &--vip {
      background: linear-gradient(135deg, $color-warning 0%, $tk-vip-to 100%);
    }
    &--press {
      transform: scale(0.96);
      opacity: 0.92;
    }
  }

  &__btn-label {
    @include text($fs-body, 1, $fw-bold, $color-text-inverse);
  }
}

/* ───────────── 须知 / 交通 卡片 ───────────── */
.info-card {
  margin: $space-4 rpx(14) 0;
  padding: rpx(14) $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
}

.info-card__title {
  display: flex;
  align-items: center;
  gap: rpx(6);
  margin-bottom: $space-2;

  &-text {
    @include text($fs-body, 1, $fw-bold, $color-text-title);
  }
}

.info-card__list {
  display: flex;
  flex-direction: column;
  gap: rpx(6);
}

.notice-item {
  position: relative;
  padding-left: $space-3;

  &::before {
    content: '·';
    position: absolute;
    left: 0;
    color: $color-text-secondary;
    font-weight: $fw-bold;
  }

  &__text {
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
  }
}

.transport-list {
  display: flex;
  flex-direction: column;
  gap: $space-2;
}

.transport-item {
  padding: $space-3;
  border-radius: $radius-sm;
  background: $color-bg-subtle;
  border: $border-width solid $color-divider;

  &__label {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-caption, 1, $fw-bold, $color-brand-primary);
  }

  &__text {
    display: block;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-secondary);
  }
}
</style>
