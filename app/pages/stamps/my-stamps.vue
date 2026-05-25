<!--
  HICOOL 2026 · 展台集章页（US-042）

  原型基线：E:\AI\summit_html_codex\my-stamps.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「展台集章」（非 tab 页，自「我的」navigateTo 进入，保留返回箭头）；
    原型右侧无功能「more」装饰图标【不渲染】（同「不臆造无功能控件」口径）。
  - 进度英雄卡（品牌渐变）：进度环（已集/总数）+ 状态文案（已集 N 章 / 已集齐！）+ 提示。
  - 印章网格卡：total 个槽位，已集=配色圆 + 图标 + 绿色对勾徽标 + 展台名；未集=虚线圆「?」+「待收集」。
  - 活动规则卡：info 图标标题 + 有序规则列表（CMS 驱动，逐条多语言）。
  - 兑换区域（集齐后显示）：兑换码 + 二维码 + 提示；已领取 → 已领取横幅（含领取时间）+ 卡片置灰。
  - 扫码打卡按钮（橙色渐变，在内容流末尾，1:1 原型 .scan-btn）。

  业务行为（以 PRD/AC 为准）：
  - 数据走 useStamps（getStampProgress）；翻 VITE_USE_MOCK=false 即接真后端，签名不变。
  - 扫码打卡【按端适配】：小程序 / App 用 uni.scanCode 真实扫码 → 打卡（每展台仅一次，已打卡返回提示）；
    H5 无原生扫码能力 → 端能力降级提示（引导 App / 小程序，同保利威/保存图片/导航降级口径）。
  - 集齐生成兑换码 + 二维码（真实由后端在集齐时下发；本期乐观流程本地占位，同原型）；
    已领取展示「礼品已领取」与领取时间（由后端 / 工作人员核验 US-043 写回，本页只展示）。
  - 进度环以 conic-gradient + 径向 mask 成环（H5 准确；旧版小程序不支持 mask 时降级为实心扇形，数字仍居中可读）。
  - 三态：首屏骨架屏 / 接口失败可重试 ErrorState / 活动未开放空态 EmptyState。
  - dev 预览：?scene=full|redeemed|empty|error（放 hash 段）演示各边界态，真实数据由后端返回。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useStamps } from '@/composables/useStamps'
import { pickText } from '@/utils/lang'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  total,
  collected,
  booths,
  rules,
  allCollected,
  isEmpty,
  ratio,
  redeemed,
  redeemCode,
  redeemQr,
  redeemedAt,
  load,
  stamp,
} = useStamps()

// dev 预览：?scene=full|redeemed|empty|error（仅预览用，真实数据由后端返回）。
const previewScene = ref<string | undefined>(undefined)

/** 展台集章配色（原型 DEFAULT_COLORS，无对应全局 token → 组件内具名常量，沿用 quickNav 多彩取舍）。 */
const STAMP_COLORS = [
  { bg: '#eef2ff', color: '#4f46e5' },
  { bg: '#fdf2f8', color: '#ec4899' },
  { bg: '#ecfdf5', color: '#10b981' },
  { bg: '#fff7ed', color: '#f97316' },
  { bg: '#f5f3ff', color: '#7c3aed' },
]
/** 展台装饰图标（ri，按位置循环；工程内置完整 ri 字体可直接用）。 */
const STAMP_ICONS = ['ri-rocket-line', 'ri-cpu-line', 'ri-leaf-line', 'ri-flashlight-line', 'ri-medal-line']

/** 印章槽位视图模型：按 total 渲染，逐位映射 booth（不足则为未集占位）。 */
interface SlotVM {
  index: number
  stamped: boolean
  name: string
  bg: string
  iconColor: string
  icon: string
}
const slots = computed<SlotVM[]>(() =>
  Array.from({ length: total.value }, (_, i) => {
    const booth = booths.value[i]
    const palette = STAMP_COLORS[i % STAMP_COLORS.length]
    return {
      index: i,
      stamped: !!booth?.stamped,
      // 未集展台名不揭示（1:1 原型「待收集」占位），已集才显示展台名。
      name: booth?.stamped ? pickText(booth.name, lang.value) : t('myStamps.emptyStampName'),
      bg: palette.bg,
      iconColor: palette.color,
      icon: STAMP_ICONS[i % STAMP_ICONS.length],
    }
  }),
)

/** 进度状态文案：未集齐「已集 N 章」/ 集齐「已集齐！」。 */
const statusText = computed(() =>
  allCollected.value
    ? t('myStamps.progressDone')
    : t('myStamps.progressStatus', { count: collected.value }),
)

/** 进度环 conic-gradient（数据驱动角度，内联；mask 成环见样式）。 */
const ringGradient = computed(() => {
  const deg = (ratio.value * 360).toFixed(2)
  return `conic-gradient(#ffffff ${deg}deg, rgba(255,255,255,0.22) ${deg}deg)`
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

/** 从扫码结果解析展台 id（支持 URL/前缀/裸 id）。 */
function parseBoothId(raw: string): string | null {
  if (!raw) return null
  const m = raw.match(/booth[/=:_-]?([a-zA-Z0-9]+)/i)
  return m ? m[1] : raw.trim()
}

/** 打卡并按结果提示。 */
async function doStamp(boothId: string): Promise<void> {
  const res = await stamp(boothId)
  if (res.status === 'ok') {
    showToast(
      res.justCompleted
        ? t('myStamps.checkInComplete')
        : t('myStamps.checkInSuccess', { name: res.boothName }),
    )
  } else if (res.status === 'already') {
    showToast(t('myStamps.alreadyStamped'))
  } else if (res.status === 'full') {
    showToast(t('myStamps.allCollected'))
  } else {
    showToast(t('myStamps.checkInError'))
  }
}

/** 扫码打卡入口（按端适配）。 */
function onScan(): void {
  if (allCollected.value) {
    showToast(t('myStamps.allCollected'))
    return
  }
  // #ifdef MP-WEIXIN || APP-PLUS
  uni.scanCode({
    scanType: ['qrCode'],
    success: (res) => {
      const boothId = parseBoothId(res.result)
      if (!boothId) {
        showToast(t('myStamps.checkInError'))
        return
      }
      void doStamp(boothId)
    },
    fail: () => {
      // 用户取消扫码：静默。
    },
  })
  // #endif
  // #ifndef MP-WEIXIN || APP-PLUS
  // H5 无原生扫码能力 → 端能力降级提示（引导 App / 小程序）。
  showToast(t('myStamps.scanH5Tip'))
  // #endif
}

onLoad((query) => {
  // dev 预览：?scene= 演示各边界态。
  const scene = query?.scene
  if (typeof scene === 'string' && scene) previewScene.value = scene
  load(previewScene.value)
})
</script>

<template>
  <view class="stamps">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；原型 more 装饰图标不渲染） -->
    <AppNavBar :title="t('myStamps.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="stamps__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('myStamps.loadError')"
      :retry-text="t('common.retry')"
      @retry="load(previewScene)"
    />

    <!-- 活动未开放：空态 -->
    <view v-else-if="isEmpty" class="stamps__empty">
      <EmptyState :text="t('myStamps.empty')" />
    </view>

    <!-- 正常 -->
    <template v-else>
      <!-- 进度英雄卡 -->
      <view class="hero">
        <view class="ring-wrap">
          <view class="ring" :style="{ background: ringGradient }" />
          <view class="ring-text">
            <text class="ring-text__num">{{ collected }}</text>
            <text class="ring-text__total">/{{ total }}</text>
          </view>
        </view>
        <text class="hero__status">{{ statusText }}</text>
        <text class="hero__hint">{{ t('myStamps.progressHint', { total }) }}</text>
      </view>

      <!-- 印章网格 -->
      <view class="card">
        <text class="card__title">{{ t('myStamps.stampsTitle') }}</text>
        <view class="grid">
          <view v-for="cell in slots" :key="cell.index" class="slot">
            <view
              v-if="cell.stamped"
              class="slot__circle slot__circle--filled"
              :style="{ background: cell.bg }"
            >
              <Icon :name="cell.icon" :size="28" :color="cell.iconColor" />
              <view class="slot__check">
                <Icon name="check" :size="10" color="#ffffff" />
              </view>
            </view>
            <view v-else class="slot__circle slot__circle--empty">
              <text class="slot__q">?</text>
            </view>
            <text class="slot__name" :class="{ 'slot__name--empty': !cell.stamped }">{{
              cell.name
            }}</text>
          </view>
        </view>
      </view>

      <!-- 活动规则 -->
      <view class="card">
        <view class="card__title card__title--icon">
          <Icon name="info" :size="16" color="#9ca3af" />
          <text>{{ t('myStamps.rulesTitle') }}</text>
        </view>
        <view class="rules">
          <view v-for="(rule, i) in rules" :key="i" class="rules__item">
            <text class="rules__no">{{ i + 1 }}.</text>
            <text class="rules__text">{{ pickText(rule, lang) }}</text>
          </view>
        </view>
      </view>

      <!-- 兑换区域（集齐后显示） -->
      <view v-if="allCollected" class="card redeem" :class="{ 'redeem--muted': redeemed }">
        <text class="card__title">{{ t('myStamps.redeemTitle') }}</text>
        <text class="redeem__code">{{ redeemCode }}</text>
        <view class="redeem__qr">
          <QrCode :content="redeemQr" :size="120" />
        </view>
        <text class="redeem__hint">{{ t('myStamps.redeemHint') }}</text>

        <!-- 已领取横幅 -->
        <view v-if="redeemed" class="redeemed">
          <Icon name="checkCircle" :size="20" color="#22c55e" />
          <view class="redeemed__body">
            <text class="redeemed__text">{{ t('myStamps.redeemedTitle') }}</text>
            <text v-if="redeemedAt" class="redeemed__time">{{ redeemedAt }}</text>
          </view>
        </view>
      </view>

      <!-- 扫码打卡按钮 -->
      <view
        class="scan-btn"
        hover-class="scan-btn--press"
        :hover-stay-time="80"
        @tap="onScan"
      >
        <Icon name="scan" :size="22" color="#ffffff" />
        <text class="scan-btn__text">{{ t('myStamps.scan') }}</text>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.stamps {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__loading {
    padding: rpx(14) rpx(14) 0;
  }

  &__empty {
    padding-top: $space-10;
  }
}

/* ───────────── 进度英雄卡 ───────────── */
.hero {
  margin: rpx(14);
  padding: $space-6;
  border-radius: $radius-lg;
  background: $gradient-brand;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.ring-wrap {
  position: relative;
  width: rpx(100);
  height: rpx(100);
  margin-bottom: $space-3;
}

.ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  /* conic 扇形 + 径向 mask 成环（内 84% 透出英雄渐变，外 16% ≈ 8px 环带）。
     旧版小程序不支持 mask 时退化为实心扇形，数字仍居中可读。 */
  -webkit-mask: radial-gradient(farthest-side, transparent 84%, #000 85%);
  mask: radial-gradient(farthest-side, transparent 84%, #000 85%);
}

.ring-text {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;

  &__num {
    @include text(rpx(28), 1, $fw-bold, $color-text-inverse);
  }

  &__total {
    @include text($fs-h3, 1, $fw-regular, $color-text-inverse);
    opacity: 0.85;
    margin-left: rpx(2);
  }
}

.hero {
  &__status {
    @include text($fs-h3, 1.3, $fw-semibold, $color-text-inverse);
    margin-bottom: $space-1;
  }

  &__hint {
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-inverse);
    opacity: 0.8;
  }
}

/* ───────────── 白色卡片 ───────────── */
.card {
  margin: rpx(14);
  padding: $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__title {
    display: block;
    margin-bottom: rpx(14);
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);

    &--icon {
      display: flex;
      align-items: center;
      gap: rpx(6);
    }
  }
}

/* ───────────── 印章网格 ───────────── */
.grid {
  display: flex;
  flex-wrap: wrap;
}

.slot {
  width: 20%;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: rpx(6);
  margin-bottom: rpx(10);
}

.slot__circle {
  position: relative;
  width: rpx(56);
  height: rpx(56);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;

  &--filled {
    box-shadow: 0 rpx(2) rpx(8) rgba(0, 0, 0, 0.1);
  }

  &--empty {
    border: rpx(2) dashed #d1d5db;
    background: transparent;
  }
}

.slot__q {
  @include text($fs-h2, 1, $fw-semibold, #d1d5db);
}

.slot__check {
  position: absolute;
  bottom: rpx(-2);
  right: rpx(-2);
  width: rpx(16);
  height: rpx(16);
  border-radius: 50%;
  background: #22c55e;
  border: $border-width solid $color-surface;
  display: flex;
  align-items: center;
  justify-content: center;
}

.slot__name {
  max-width: rpx(56);
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  @include text(rpx(10), 1.2, $fw-regular, $color-text-secondary);

  &--empty {
    color: #d1d5db;
  }
}

/* ───────────── 活动规则 ───────────── */
.rules {
  display: flex;
  flex-direction: column;
  gap: rpx(6);
}

.rules__item {
  display: flex;
  align-items: flex-start;
  gap: rpx(6);
}

.rules__no {
  flex-shrink: 0;
  @include text($fs-caption, 1.8, $fw-semibold, $color-text-tertiary);
}

.rules__text {
  flex: 1;
  @include text($fs-caption, 1.8, $fw-regular, $color-text-secondary);
}

/* ───────────── 兑换区域 ───────────── */
.redeem {
  display: flex;
  flex-direction: column;
  align-items: center;
  transition: opacity $motion-base $ease-standard;

  &--muted {
    opacity: 0.6;
  }

  &__code {
    @include text($fs-h3, 1, $fw-bold, $color-brand-primary);
    font-family: 'SF Mono', 'Fira Code', 'Consolas', monospace;
    letter-spacing: rpx(2);
    margin-bottom: $space-4;
  }

  &__qr {
    margin-bottom: $space-3;
  }

  &__hint {
    text-align: center;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }
}

.redeemed {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: $space-2;
  margin-top: $space-3;
  padding: rpx(14);
  width: 100%;
  border-radius: $radius-sm;
  background: #f0fdf4;
  border: $border-width solid #bbf7d0;

  &__body {
    display: flex;
    flex-direction: column;
  }

  &__text {
    @include text($fs-body, 1.4, $fw-semibold, #16a34a);
  }

  &__time {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
    margin-top: rpx(2);
  }
}

/* ───────────── 扫码打卡按钮（橙色渐变，组件内具名常量，沿用 quickNav 取舍） ───────────── */
$scan-from: #f59e0b;
$scan-to: #f97316;

.scan-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: $space-2;
  margin: rpx(14);
  padding: rpx(14);
  border-radius: $radius-md;
  background: linear-gradient(135deg, $scan-from 0%, $scan-to 100%);
  box-shadow: 0 rpx(4) rpx(14) rgba(249, 115, 22, 0.3);
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.97);
  }

  &__text {
    @include text($fs-h3, 1, $fw-bold, $color-text-inverse);
  }
}
</style>
