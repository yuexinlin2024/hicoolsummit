<!--
  HICOOL 2026 · 我的门票页（US-041）

  原型基线：E:\AI\summit_html_codex\my-ticket.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「我的门票」（非 tab 页，自「我的」navigateTo 进入，保留返回箭头）；
    原型右侧两枚图标（more / 圆点）映射为【保存图片 / 分享】功能动作（布局沿用原型 2 枚右侧图标，
    业务行为以 AC 为准——AC 明列「保存图片/分享」）；
  - 门票切换器：标题（动态张数）+ 横向滚动 chip（票种渐变票面，当前态高亮）；
  - 票卡：顶部渐变（TICKET 标签 + 票种徽标 + 活动名 + 英文副标）→ 虚线撕票分割 →
    票面信息（持票人/票号/日期/地点·accent）+ 二维码区（QrCode + 入场提示 + 大字票种名 + 门票权益弹层 + VIP 升级入口）；
  - 有效状态条（valid 绿 / used·expired·refunded 中性）；
  - 票务说明卡 + 交通指引卡（自驾 / 公共交通）。

  业务行为（以 PRD/AC 为准）：
  - 多票【按实例逐张展示，不以票种去重】，支持列表 / 切换查看（useMyTickets.currentIndex）。
  - 票面主题色【按持有票种后台配置渲染，不写死】，未配置回退默认品牌主题（resolveTicketTheme +
    CSS 变量 --ticket-accent/--ticket-text + 数据驱动渐变内联，SCSS 无裸色值）。
  - 二维码：QrCode 由 qrContent 派生确定性视觉矩阵（四端稳）；真实可扫码生成与 保存图片 / 分享
    属端能力/第三方能力，本期统一 comingSoon Toast 优雅降级（同保利威/导航/分享口径，非表单错误不冲突 InlineError）。
  - VIP 升级入口仅 canUpgradeVip 时显示，点击进购票页（US-037）。
  - 三态：首屏骨架屏 / 接口失败可重试 ErrorState / 无门票空态 EmptyState（+「去购票」CTA）。
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMyTickets } from '@/composables/useMyTickets'
import { resolveTicketTheme } from '@/utils/ticketTheme'
import { navigateToLink } from '@/utils/nav'
import { pickText } from '@/utils/lang'
import type { Lang, TicketInstance, TicketInstanceStatus } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, tickets, currentIndex, current, isEmpty, select, load } = useMyTickets()

/** 当前票面主题（按票种配置，未配回退品牌默认）。 */
const currentTheme = computed(() =>
  current.value ? resolveTicketTheme(current.value.ticketType) : null,
)

/** 票卡 CSS 变量注入（强调色 / 文字色）；渐变走数据驱动内联 background。 */
const cardVars = computed<Record<string, string>>(() => {
  const th = currentTheme.value
  const vars: Record<string, string> = {}
  if (th) {
    vars['--ticket-accent'] = th.primary
    vars['--ticket-text'] = th.text
  }
  return vars
})

/** 门票权益弹层。 */
const benefitVisible = ref(false)

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

/** chip 小字标识：英文票种名（大写），回退角色码。 */
function chipShort(ticket: TicketInstance): string {
  const en = ticket.ticketType.name.en || ticket.ticketType.defaultRoleCode
  return en.toUpperCase()
}

/** 票面有效状态条文案（按实例状态）。 */
function statusText(status: TicketInstanceStatus): string {
  const map: Record<TicketInstanceStatus, string> = {
    valid: t('myTicket.statusValid'),
    used: t('myTicket.statusUsed'),
    expired: t('myTicket.statusExpired'),
    refunded: t('myTicket.statusRefunded'),
  }
  return map[status]
}

/** 保存图片 / 分享：端能力 / 第三方能力，本期统一降级提示。 */
function onSave(): void {
  showToast(t('myTicket.saveComingSoon'))
}
function onShare(): void {
  showToast(t('myTicket.shareComingSoon'))
}

/** VIP 升级 → 购票页（US-037）。 */
function onUpgrade(): void {
  navigateToLink('/pages/ticket/ticket', t('ticket.purchaseComingSoon'))
}

/** 空态去购票。 */
function onGoBuy(): void {
  navigateToLink('/pages/ticket/ticket', t('ticket.purchaseComingSoon'))
}

onMounted(load)
</script>

<template>
  <view class="myticket">
    <!-- 顶部品牌标题栏（右侧：保存图片 / 分享） -->
    <AppNavBar :title="t('myTicket.navTitle')">
      <template #right>
        <view class="myticket__nav-actions">
          <view
            class="myticket__nav-btn"
            hover-class="myticket__nav-btn--press"
            :hover-stay-time="80"
            @tap="onSave"
          >
            <Icon name="download" :size="20" color="#ffffff" />
          </view>
          <view
            class="myticket__nav-btn"
            hover-class="myticket__nav-btn--press"
            :hover-stay-time="80"
            @tap="onShare"
          >
            <Icon name="share" :size="20" color="#ffffff" />
          </view>
        </view>
      </template>
    </AppNavBar>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="myticket__loading">
      <Skeleton variant="card" :count="1" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('myTicket.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 无门票：空态 + 去购票 -->
    <view v-else-if="isEmpty" class="myticket__empty">
      <EmptyState :text="t('myTicket.empty')" />
      <view class="myticket__empty-cta">
        <AppButton type="primary" size="md" @click="onGoBuy">{{ t('myTicket.emptyCta') }}</AppButton>
      </view>
    </view>

    <!-- 正常 -->
    <template v-else-if="current">
      <!-- 门票切换器 -->
      <view class="switcher-wrap">
        <text class="switcher-wrap__title">{{
          t('myTicket.switcherTitle', { count: tickets.length })
        }}</text>
        <scroll-view scroll-x class="switcher" :show-scrollbar="false">
          <view class="switcher__inner">
            <view
              v-for="(tk, i) in tickets"
              :key="tk.id"
              class="chip"
              :class="{ 'chip--active': i === currentIndex }"
              :style="{ background: resolveTicketTheme(tk.ticketType).gradient }"
              hover-class="chip--press"
              :hover-stay-time="80"
              @tap="select(i)"
            >
              <text class="chip__type">{{ chipShort(tk) }}</text>
              <text class="chip__name">{{ pickText(tk.ticketType.name, lang) }}</text>
              <text class="chip__no">{{ tk.id }}</text>
            </view>
          </view>
        </scroll-view>
      </view>

      <!-- 票卡 -->
      <view class="ticket-card" :style="cardVars">
        <!-- 顶部渐变（数据驱动票面主题） -->
        <view class="ticket-top" :style="{ background: currentTheme!.gradient }">
          <view class="ticket-top__row">
            <text class="ticket-top__label">{{ t('myTicket.ticketLabel') }}</text>
            <text class="ticket-top__badge">{{ pickText(current.ticketType.name, lang) }}</text>
          </view>
          <text class="ticket-top__title">{{ t('myTicket.eventTitle') }}</text>
          <text class="ticket-top__subtitle">{{ t('myTicket.eventSubtitle') }}</text>
        </view>

        <!-- 虚线撕票分割 -->
        <view class="ticket-card__divider" />

        <!-- 票面信息 + 二维码 -->
        <view class="ticket-body">
          <view class="info-grid">
            <view class="info-grid__item">
              <text class="info-grid__label">{{ t('myTicket.holder') }}</text>
              <text class="info-grid__value">{{ current.holderName }}</text>
            </view>
            <view class="info-grid__item">
              <text class="info-grid__label">{{ t('myTicket.ticketNo') }}</text>
              <text class="info-grid__value info-grid__value--no">{{ current.id }}</text>
            </view>
            <view class="info-grid__item">
              <text class="info-grid__label">{{ t('myTicket.date') }}</text>
              <text class="info-grid__value">{{ pickText(current.date, lang) }}</text>
            </view>
            <view class="info-grid__item">
              <text class="info-grid__label">{{ t('myTicket.venue') }}</text>
              <text class="info-grid__value info-grid__value--accent">{{
                pickText(current.location, lang)
              }}</text>
            </view>
          </view>

          <view class="qr-area">
            <view class="qr-area__frame">
              <QrCode :content="current.qrContent" :size="150" />
            </view>
            <text class="qr-area__hint">{{ t('myTicket.qrHint') }}</text>
            <text class="qr-area__type">{{ pickText(current.ticketType.name, lang) }}</text>
            <view class="qr-area__actions">
              <text class="qr-area__link" @tap="benefitVisible = true">{{
                t('myTicket.benefitsLink')
              }}</text>
              <text v-if="current.canUpgradeVip" class="qr-area__upgrade" @tap="onUpgrade">{{
                t('myTicket.upgrade')
              }}</text>
            </view>
          </view>
        </view>
      </view>

      <!-- 有效状态条 -->
      <view
        class="ticket-status"
        :class="current.status === 'valid' ? 'ticket-status--valid' : 'ticket-status--muted'"
      >
        <Icon
          :name="current.status === 'valid' ? 'checkCircle' : 'info'"
          :size="20"
          :color="current.status === 'valid' ? '#10b981' : '#6b7280'"
        />
        <text class="ticket-status__text">{{ statusText(current.status) }}</text>
      </view>

      <!-- 票务说明 -->
      <view class="info-card">
        <text class="info-card__title">{{ t('myTicket.summaryTitle') }}</text>
        <text class="info-card__text">{{ t('myTicket.summaryText') }}</text>
      </view>

      <!-- 交通指引 -->
      <view class="info-card">
        <view class="info-card__head">
          <Icon name="location" :size="16" color="#4f46e5" />
          <text class="info-card__head-text">{{ t('myTicket.transportTitle') }}</text>
        </view>
        <view class="transport-list">
          <view class="transport-item">
            <text class="transport-item__label">{{ t('myTicket.transportDriveLabel') }}</text>
            <text class="transport-item__text">{{ t('myTicket.transportDriveText') }}</text>
          </view>
          <view class="transport-item">
            <text class="transport-item__label">{{ t('myTicket.transportTransitLabel') }}</text>
            <text class="transport-item__text">{{ t('myTicket.transportTransitText') }}</text>
          </view>
        </view>
      </view>
    </template>

    <!-- 门票权益弹层 -->
    <Modal
      v-model:visible="benefitVisible"
      :title="
        current ? t('myTicket.benefitsTitle', { type: pickText(current.ticketType.name, lang) }) : ''
      "
      :confirm-text="t('myTicket.benefitsClose')"
      @confirm="benefitVisible = false"
    >
      <view v-if="current" class="benefit-list">
        <view
          v-for="(b, i) in current.ticketType.benefits || []"
          :key="i"
          class="benefit-list__item"
        >
          <Icon name="check" :size="16" color="#10b981" />
          <text class="benefit-list__text">{{ pickText(b, lang) }}</text>
        </view>
        <text
          v-if="!(current.ticketType.benefits && current.ticketType.benefits.length)"
          class="benefit-list__empty"
          >{{ t('myTicket.noBenefits') }}</text
        >
      </view>
    </Modal>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.myticket {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__loading {
    padding: $space-4 rpx(14) 0;
  }

  &__empty {
    padding-top: $space-10;
  }

  &__empty-cta {
    display: flex;
    justify-content: center;
    padding: $space-4 $space-8 0;
  }

  /* 顶栏右侧：保存图片 / 分享（沿用原型 2 枚右侧图标） */
  &__nav-actions {
    display: flex;
    align-items: center;
    gap: $space-3;
  }

  &__nav-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(36);
    height: rpx(36);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }
}

/* ───────────── 门票切换器 ───────────── */
.switcher-wrap {
  margin: rpx(14) rpx(14) 0;
  padding: rpx(10);
  border-radius: $radius-lg;
  background: $color-surface;
  box-shadow: $elev-1;

  &__title {
    display: block;
    padding: 0 $space-1;
    margin-bottom: rpx(10);
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }
}

.switcher {
  width: 100%;
  white-space: nowrap;

  &__inner {
    display: flex;
    gap: $space-2;
  }
}

.chip {
  flex-shrink: 0;
  min-width: rpx(106);
  padding: rpx(10) $space-3;
  border-radius: $radius-md;
  border: rpx(2) solid transparent;
  transition: transform $motion-fast $ease-standard, border-color $motion-fast $ease-standard,
    opacity $motion-fast $ease-standard;

  &--active {
    border-color: rgba($color-text-title, 0.18);
    transform: translateY(rpx(-2));
  }

  &--press {
    opacity: 0.9;
  }

  &__type {
    display: block;
    @include text($fs-caption, 1, $fw-semibold, rgba($color-text-inverse, 0.78));
    letter-spacing: rpx(1);
  }

  &__name {
    display: block;
    margin-top: rpx(6);
    @include text($fs-body, 1.3, $fw-bold, $color-text-inverse);
  }

  &__no {
    display: block;
    margin-top: rpx(6);
    @include text(rpx(10), 1, $fw-regular, rgba($color-text-inverse, 0.78));
  }
}

/* ───────────── 票卡 ───────────── */
.ticket-card {
  margin: $space-4 rpx(14) 0;
  border-radius: $radius-lg;
  overflow: hidden;
  box-shadow: $elev-2;
}

.ticket-top {
  padding: $space-5 $space-5 rpx(28);

  &__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  &__label {
    @include text($fs-caption, 1, $fw-semibold, var(--ticket-text, #{$color-text-inverse}));
    letter-spacing: rpx(3);
    opacity: 0.78;
  }

  &__badge {
    padding: rpx(3) rpx(10);
    border-radius: $radius-md;
    background: rgba(255, 255, 255, 0.18);
    @include text($fs-caption, 1, $fw-semibold, var(--ticket-text, #{$color-text-inverse}));
  }

  &__title {
    display: block;
    margin-top: $space-3;
    @include text($fs-h1, 1.3, $fw-bold, var(--ticket-text, #{$color-text-inverse}));
  }

  &__subtitle {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, 1, $fw-regular, var(--ticket-text, #{$color-text-inverse}));
    opacity: 0.75;
    letter-spacing: rpx(1);
  }
}

.ticket-card__divider {
  border-top: rpx(2) dashed $color-divider;
}

.ticket-body {
  background: $color-surface;
  padding: $space-4 $space-5;
}

/* 票面信息（持票人/票号/日期/地点） */
.info-grid {
  display: flex;
  flex-wrap: wrap;
  margin-bottom: $space-4;

  &__item {
    width: 50%;
    margin-bottom: $space-4;
  }

  &__label {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-caption, 1, $fw-medium, $color-text-tertiary);
  }

  &__value {
    display: block;
    @include text(rpx(15), 1.3, $fw-bold, $color-text-title);

    &--no {
      @include text(rpx(13), 1.3, $fw-bold, $color-text-title);
    }

    &--accent {
      color: var(--ticket-accent, #{$color-brand-primary});
    }
  }
}

/* 二维码区 */
.qr-area {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: $space-4;
  border-radius: $radius-md;
  background: $color-bg-subtle;

  &__frame {
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-surface;
  }

  &__hint {
    margin-top: rpx(10);
    text-align: center;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__type {
    margin-top: $space-3;
    @include text(rpx(24), 1, $fw-bold, var(--ticket-accent, #{$color-brand-primary}));
    letter-spacing: rpx(1);
  }

  &__actions {
    margin-top: $space-2;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: $space-3;
  }

  &__link {
    @include text($fs-caption, 1, $fw-medium, $color-text-tertiary);
  }

  &__upgrade {
    @include text($fs-body, 1, $fw-semibold, var(--ticket-accent, #{$color-brand-primary}));
  }
}

/* ───────────── 有效状态条 ───────────── */
.ticket-status {
  display: flex;
  align-items: center;
  gap: $space-2;
  margin: $space-3 rpx(14) 0;
  padding: $space-3 $space-4;
  border-radius: $radius-md;

  &--valid {
    background: rgba($color-success, 0.1);
  }

  &--muted {
    background: rgba($color-text-tertiary, 0.12);
  }

  &__text {
    @include text($fs-body, 1, $fw-semibold, $color-text-title);
  }

  &--valid .ticket-status__text {
    color: $color-success;
  }

  &--muted .ticket-status__text {
    color: $color-text-secondary;
  }
}

/* ───────────── 票务说明 / 交通 卡片 ───────────── */
.info-card {
  margin: $space-3 rpx(14) 0;
  padding: rpx(14) $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__title {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
  }

  &__text {
    display: block;
    @include text($fs-body, 1.75, $fw-regular, $color-text-secondary);
  }

  &__head {
    display: flex;
    align-items: center;
    gap: rpx(6);
    margin-bottom: $space-3;

    &-text {
      @include text($fs-body, 1, $fw-bold, $color-text-title);
    }
  }
}

.transport-list {
  display: flex;
  flex-direction: column;
  gap: rpx(10);
}

.transport-item {
  &__label {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-caption, 1, $fw-medium, $color-text-tertiary);
  }

  &__text {
    display: block;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 权益弹层列表 ───────────── */
.benefit-list {
  display: flex;
  flex-direction: column;
  gap: rpx(10);

  &__item {
    display: flex;
    align-items: center;
    gap: $space-2;
  }

  &__text {
    @include text($fs-body, 1.6, $fw-regular, $color-text-title);
  }

  &__empty {
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);
    text-align: center;
  }
}
</style>
