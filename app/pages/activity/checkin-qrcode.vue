<!--
  HICOOL 2026 · 活动签到码页（移动，US-081）

  原型基线：E:\AI\summit_html_codex\checkin-qrcode.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「活动签到码」（管理子页，自 活动管理 navigateTo 进入 → AppNavBar 默认 showBack）；
    原型右上分享按钮 → AppNavBar #right 槽（点击经端能力降级 comingSoon，AC#2「支持分享」）。
  - 二维码卡片（白卡）：活动名 + meta(日期时间 · 地点) + 签到二维码(QrCode) + 提示(主/副)。
  - 签到统计：已签到(绿) / 未签到(琥珀) 两格等分。
  - 操作按钮：保存图片(主 CTA 渐变) + 刷新数据(描边)；刷新中按钮禁点 + 文案「刷新中...」。
  - 提示卡：info 图标 + 「二维码每30秒自动刷新，保证签到安全。每个码仅限一次使用，防止重复扫码签到。」
  - 刷新时间：「上次刷新：刚刚」/「下次自动刷新：N秒后」（30 秒倒计时，到点自动轮换二维码）。

  门控（管理子页，同 US-076「绑定即权限」）：见 useCheckin。
    非负责人 → 渲染「仅活动负责人可访问」态，不展示签到内容。dev 预览 ?preview=1 强制显示管理分支。

  三态：加载骨架 / 接口失败可重试 / 门控态（非负责人）。

  【有意取舍·已决策】
  ① 「保存图片」需 canvas 快照属端能力、「分享」属端能力/第三方（US-013 适配层）→ 本期统一 comingSoon Toast
     降级（同 US-041 my-ticket 保存/分享、保利威/导航 降级口径）。非表单错误故走 Toast，不冲突「表单错误走 InlineError」。
  ② 二维码用 QrCode 组件渲染【确定性矩阵】（纯 view 网格、四端含小程序稳，US-041 既有）；qrContent 含轮换令牌
     → 每次刷新（手动/30秒自动）二维码视觉随之变化（原型「二维码每30秒自动刷新，保证签到安全」）。真实可扫码 QR 属端能力（US-013）。
  ③ 原型 30 秒倒计时到点仅重置文案；本页按「二维码每30秒自动刷新」语义在到点调 refresh() 真正轮换二维码令牌（业务行为以 PRD/AC 为准、布局元素 1:1 沿用原型）。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onHide, onLoad, onShow, onUnload } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useCheckin } from '@/composables/useCheckin'
import { pickText } from '@/utils/lang'
import { formatTabDay } from '@/utils/scheduleDate'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, info, refreshing, isManager, load, refresh, setPreviewManager } =
  useCheckin()

/** 卡片 meta 首项：日期 + 起止时间（原型「8月29日 09:00-10:30」）。 */
const dateTimeText = computed(() => {
  const i = info.value
  if (!i) return ''
  return `${formatTabDay(i.date, lang.value)} ${i.startTime}-${i.endTime}`
})

// ── 30 秒倒计时（原型自动刷新提示）──
const AUTO_REFRESH_SECONDS = 30
const countdown = ref(AUTO_REFRESH_SECONDS)

/** 刷新提示文案：满秒（初始/刚刷新）显「上次刷新：刚刚」，倒计时中显「下次自动刷新：N秒后」。 */
const refreshHint = computed(() =>
  countdown.value >= AUTO_REFRESH_SECONDS
    ? t('checkinQrcode.refreshJustNow')
    : t('checkinQrcode.refreshCountdown', { n: countdown.value }),
)

let timer: ReturnType<typeof setInterval> | null = null

function stopTimer(): void {
  if (timer) {
    clearInterval(timer)
    timer = null
  }
}

function startTimer(): void {
  stopTimer()
  countdown.value = AUTO_REFRESH_SECONDS
  timer = setInterval(() => {
    countdown.value -= 1
    if (countdown.value <= 0) {
      countdown.value = AUTO_REFRESH_SECONDS
      // 到点自动轮换二维码令牌（refresh 内部对无活动/刷新中守卫，幂等无害）。
      void refresh()
    }
  }, 1000)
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

/** 保存图片：canvas 快照属端能力（US-013 适配层）→ comingSoon 降级。 */
function onSave(): void {
  showToast(t('checkinQrcode.saveComingSoon'))
}

/** 分享：端能力/第三方（US-013 适配层）→ comingSoon 降级（AC#2「支持分享」）。 */
function onShare(): void {
  showToast(t('checkinQrcode.comingSoon'))
}

/** 刷新数据：轮换二维码 + 最新统计；重置倒计时 → 提示回「刚刚」；失败提示网络错误。 */
async function onRefresh(): Promise<void> {
  const ok = await refresh()
  countdown.value = AUTO_REFRESH_SECONDS
  if (!ok) showToast(t('common.networkError'))
}

onLoad((query) => {
  // dev 预览：?preview=1 强制显示管理分支（同 US-062/076 ?preview=1 口径，放 HASH 段）。
  if (query?.preview === '1') setPreviewManager(true)
  load(query?.id)
})

// 倒计时仅在页面可见时运行（keep-alive 下隐藏即停，离开页清理防泄漏，同 US-080 口径）。
onShow(() => startTimer())
onHide(() => stopTimer())
onUnload(() => stopTimer())
</script>

<template>
  <view class="ck">
    <!-- 顶部品牌标题栏（右侧：分享） -->
    <AppNavBar :title="t('checkinQrcode.navTitle')">
      <template #right>
        <view
          class="ck__nav-btn"
          hover-class="ck__nav-btn--press"
          :hover-stay-time="80"
          @tap="onShare"
        >
          <Icon name="share" :size="20" color="#ffffff" />
        </view>
      </template>
    </AppNavBar>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="ck__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('checkinQrcode.loadError')"
      :retry-text="t('common.retry')"
      @retry="load()"
    />

    <!-- 非活动负责人：门控态 -->
    <EmptyState
      v-else-if="!isManager"
      :text="t('checkinQrcode.gated')"
      :desc="t('checkinQrcode.gatedDesc')"
    />

    <!-- 负责人：签到码卡 + 统计 + 操作 + 提示 -->
    <template v-else-if="info">
      <!-- 二维码卡片 -->
      <view class="ck-qr-card">
        <text class="ck-qr-card__name">{{ pickText(info.title, lang) }}</text>
        <view class="ck-qr-card__meta">
          <text class="ck-qr-card__meta-item">{{ dateTimeText }}</text>
          <text class="ck-qr-card__meta-sep">·</text>
          <text class="ck-qr-card__meta-item">{{ pickText(info.location, lang) }}</text>
        </view>

        <view class="ck-qr-card__qr">
          <QrCode :content="info.qrContent" :size="172" />
        </view>

        <view class="ck-qr-card__hint">
          <text class="ck-qr-card__hint-main">{{ t('checkinQrcode.hintMain') }}</text>
          <text class="ck-qr-card__hint-sub">{{ t('checkinQrcode.hintSub') }}</text>
        </view>
      </view>

      <!-- 签到统计 -->
      <view class="ck-stats">
        <view class="ck-stat ck-stat--checked">
          <text class="ck-stat__num">{{ info.checkedCount }}</text>
          <text class="ck-stat__label">{{ t('checkinQrcode.checked') }}</text>
        </view>
        <view class="ck-stat ck-stat--unchecked">
          <text class="ck-stat__num">{{ info.uncheckedCount }}</text>
          <text class="ck-stat__label">{{ t('checkinQrcode.unchecked') }}</text>
        </view>
      </view>

      <!-- 操作按钮 -->
      <view class="ck-actions">
        <view class="ck-actions__col">
          <AppButton type="primary" size="lg" block gradient @click="onSave">
            {{ t('checkinQrcode.saveImage') }}
          </AppButton>
        </view>
        <view class="ck-actions__col">
          <AppButton type="secondary" size="lg" block :disabled="refreshing" @click="onRefresh">
            {{ refreshing ? t('checkinQrcode.refreshing') : t('checkinQrcode.refreshData') }}
          </AppButton>
        </view>
      </view>

      <!-- 提示信息 -->
      <view class="ck-tips">
        <view class="ck-tips__icon"><Icon name="info" :size="8" /></view>
        <text class="ck-tips__text">{{ t('checkinQrcode.securityTip') }}</text>
      </view>

      <!-- 刷新时间 -->
      <text class="ck-refresh-hint">{{ refreshHint }}</text>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
/* 深一档 success / warning（原型 stat 数字 #059669 / #d97706，无对应全局 token → 组件内具名常量，沿用 ticket 取舍） */
$ck-checked-deep: #059669;
$ck-unchecked-deep: #d97706;

.ck {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 顶栏分享按钮（原型 .nav-actions svg） */
  &__nav-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: $tap-min;
    height: $tap-min;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.7;
    }
  }
}

/* ───────── 二维码卡片（原型 .qr-card） ───────── */
.ck-qr-card {
  @include card;
  margin: $space-4 $space-4 0;
  padding: $space-6 $space-5;
  display: flex;
  flex-direction: column;
  align-items: center;

  &__name {
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
    text-align: center;
    margin-bottom: $space-2;
  }

  &__meta {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: $space-6;
  }

  &__meta-item {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  &__meta-sep {
    margin: 0 $space-1;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  /* 二维码容器：200×200 边框框（原型 .qr-code-wrap；2px 边框走 px） */
  &__qr {
    width: rpx(200);
    height: rpx(200);
    padding: $space-3;
    border: 2px solid $color-divider;
    border-radius: $radius-md;
    background: $color-surface;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: $space-5;
  }

  &__hint {
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  &__hint-main {
    @include text($fs-body, 1.4, $fw-medium, $color-text-secondary);
    margin-bottom: $space-1;
  }

  &__hint-sub {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }
}

/* ───────── 签到统计（原型 .stat-row / .stat-box） ───────── */
.ck-stats {
  display: flex;
  gap: $space-3;
  margin: $space-3 $space-4 0;
}

.ck-stat {
  flex: 1;
  @include card;
  padding: $space-4;
  display: flex;
  flex-direction: column;
  align-items: center;

  &--checked {
    background: rgba($color-success, 0.1);
  }

  &--unchecked {
    background: rgba($color-warning, 0.1);
  }

  &__num {
    @include text($fs-display, 1, $fw-bold, $color-text-title);
    margin-bottom: $space-1;
  }

  &--checked .ck-stat__num {
    color: $ck-checked-deep;
  }

  &--unchecked .ck-stat__num {
    color: $ck-unchecked-deep;
  }

  &__label {
    @include text($fs-body, 1.2, $fw-medium, $color-text-secondary);
  }
}

/* ───────── 操作按钮（原型 .action-btns；保存图片 + 刷新数据 等分一行） ───────── */
.ck-actions {
  display: flex;
  gap: $space-3;
  margin: $space-4 $space-4 0;

  &__col {
    flex: 1;
  }
}

/* ───────── 提示信息（原型 .tips-card） ───────── */
.ck-tips {
  display: flex;
  align-items: flex-start;
  gap: $space-2;
  margin: $space-3 $space-4 0;
  padding: $space-3 $space-4;
  border-radius: $radius-md;
  background: rgba($color-brand-primary, 0.06);

  &__icon {
    flex-shrink: 0;
    margin-top: rpx(2);
    color: $color-brand-primary;
    line-height: 1;
  }

  &__text {
    @include text($fs-caption, 1.6, $fw-regular, $color-brand-primary);
  }
}

/* ───────── 刷新时间（原型 .refresh-hint） ───────── */
.ck-refresh-hint {
  display: block;
  text-align: center;
  padding-top: $space-3;
  @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
}
</style>
