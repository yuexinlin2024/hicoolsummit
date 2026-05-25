<!--
  HICOOL 2026 · 礼品核验页（US-043 · 工作人员）

  原型基线：E:\AI\summit_html_codex\gift-verify.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「礼品核验」（非 tab 页，自「我的」navigateTo 进入，保留返回箭头）。
  - 工作人员标识条（琥珀色，盾牌图标 +「工作人员专用」）。
  - 输入卡：标签「请输入兑换码」+ 兑换码输入框 + 「查询」按钮 + 无效时页面内错误提示（原型 .error-hint）。
  - 结果区（查询命中后展示）：
    访客信息卡（头像首字 + 姓名 + 身份徽标 + 兑换码 + 集章进度）；
    打卡记录卡（展台名 + 时间，无记录显空文案）；
    操作区（已发放横幅 + 确认发放按钮，按状态置灰）。

  业务行为（以 PRD/AC 为准）：
  - 查询走 verifyGift（services/ticket）；无效兑换码 → 服务层抛 ApiError → 页面内错误提示（非原生弹窗）。
  - 满足条件（集齐 + 未发放）才可发放：deliverGift 成功后乐观写回 delivered + 时间，提示发放成功。
  - 「不足」（集章未集齐）/「已发放」点击确认 → 轻提示原因并禁止发放（防重）。
  - 「仅工作人员可见」：入口显隐与角色判定归「我的」页（US-071）+ 角色域（US-104）；本页 1:1 还原工作人员标识条，
    待角色数据接入后由入口与路由守卫收口（同其它就地管理页的角色门控分工）。
  - dev 预览：?code=HC-GIFT26|HC-DONE26|HC-PART26|<无效> 自动预填并查询，便于 agent-browser 验证各态。
    （HC-GIFT26 可发放 / HC-DONE26 已发放 / HC-PART26 不足 / 其余无效；放 hash 段，同 ?scene= 惯例。）
-->
<script setup lang="ts">
import { computed, reactive, ref, nextTick } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { verifyGift, deliverGift } from '@/services/ticket'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { GiftVerifyResult, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

/** 打卡记录配色（原型 RECORD_COLORS，无全局 token → 组件内具名常量，沿用 quickNav 多彩取舍）。 */
const RECORD_COLORS = [
  { bg: '#eef2ff', color: '#4f46e5' },
  { bg: '#fdf2f8', color: '#ec4899' },
  { bg: '#ecfdf5', color: '#10b981' },
  { bg: '#fff7ed', color: '#f97316' },
  { bg: '#f5f3ff', color: '#7c3aed' },
]
/** 记录装饰图标（ri，按位置循环；工程内置完整 ri 字体可直接用）。 */
const RECORD_ICONS = ['ri-rocket-line', 'ri-cpu-line', 'ri-leaf-line', 'ri-flashlight-line', 'ri-medal-line']

const codeInput = ref('')
const errorHint = ref('')
const result = ref<GiftVerifyResult | null>(null)
const querying = ref(false)
const delivering = ref(false)

/** 头像首字（原型 visitor-avatar，取姓名首字符）。 */
const avatarChar = computed(() => {
  const name = result.value?.userName ?? ''
  return name ? Array.from(name)[0] : ''
})

/** 集章是否集齐（不足则禁止发放）。 */
const isComplete = computed(
  () => !!result.value && result.value.progress.collected >= result.value.progress.total,
)

/** 是否可发放：集齐 + 未发放。 */
const canDeliver = computed(() => isComplete.value && !result.value?.delivered)

/** 打卡记录视图（注入配色 + 图标）。 */
interface RecordVM {
  name: string
  time: string
  bg: string
  iconColor: string
  icon: string
}
const records = computed<RecordVM[]>(() =>
  (result.value?.records ?? []).map((r, i) => {
    const palette = RECORD_COLORS[i % RECORD_COLORS.length]
    return {
      name: pickText(r.name, lang.value),
      time: r.time,
      bg: palette.bg,
      iconColor: palette.color,
      icon: RECORD_ICONS[i % RECORD_ICONS.length],
    }
  }),
)

// ── 轻提示（瞬时反馈，非表单错误）──
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = false
  nextTick(() => {
    toast.show = true
  })
}

/** 当前时间戳（YYYY-MM-DD HH:mm:ss，发放时间回显）。 */
function nowStr(): string {
  const d = new Date()
  const p = (n: number): string => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`
}

/** 输入时清错（同登录/注册页惯例）。 */
function onInput(): void {
  if (errorHint.value) errorHint.value = ''
}

/** 查询兑换码：命中渲染结果，无效页面内提示。 */
async function onQuery(): Promise<void> {
  const code = codeInput.value.trim()
  errorHint.value = ''
  if (!code) {
    showToast(t('giftVerify.codeRequired'))
    return
  }
  if (querying.value) return
  querying.value = true
  try {
    result.value = await verifyGift(code)
  } catch (e) {
    result.value = null
    errorHint.value = e instanceof ApiError ? e.message : t('giftVerify.queryError')
  } finally {
    querying.value = false
  }
}

/** 确认发放礼品：仅集齐 + 未发放可发；不足/已发放给出提示并禁止（防重）。 */
async function onConfirm(): Promise<void> {
  const r = result.value
  if (!r) return
  if (r.delivered) {
    showToast(t('giftVerify.alreadyDelivered'))
    return
  }
  if (r.progress.collected < r.progress.total) {
    showToast(t('giftVerify.notEnough'))
    return
  }
  if (delivering.value) return
  delivering.value = true
  try {
    const res = await deliverGift(r.redeemCode)
    if (res.delivered) {
      // 乐观写回（不可变新对象）：标记已发放 + 记录发放时间。
      result.value = { ...r, delivered: true, deliveredAt: nowStr() }
      showToast(t('giftVerify.deliverSuccess'))
    } else {
      showToast(t('giftVerify.alreadyDelivered'))
    }
  } catch (e) {
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  } finally {
    delivering.value = false
  }
}

onLoad((query) => {
  // dev 预览：?code= 预填并自动查询，便于 agent-browser 验证各态。
  const code = query?.code
  if (typeof code === 'string' && code) {
    codeInput.value = code
    void onQuery()
  }
})
</script>

<template>
  <view class="gift">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头） -->
    <AppNavBar :title="t('giftVerify.navTitle')" />

    <!-- 工作人员标识条 -->
    <view class="staff-badge">
      <Icon name="ri-shield-check-line" :size="16" color="#92400e" />
      <text class="staff-badge__text">{{ t('giftVerify.staffOnly') }}</text>
    </view>

    <!-- 输入卡 -->
    <view class="card input-card">
      <text class="input-card__label">{{ t('giftVerify.inputLabel') }}</text>
      <input
        class="code-input"
        :class="{ 'code-input--error': !!errorHint }"
        type="text"
        :placeholder="t('giftVerify.codePlaceholder')"
        :maxlength="20"
        v-model="codeInput"
        confirm-type="search"
        @input="onInput"
        @confirm="onQuery"
      />
      <view
        class="query-btn"
        hover-class="query-btn--press"
        :hover-stay-time="80"
        @tap="onQuery"
      >
        <text class="query-btn__text">{{ t('giftVerify.query') }}</text>
      </view>
      <text v-if="errorHint" class="error-hint">{{ errorHint }}</text>
    </view>

    <!-- 结果区 -->
    <template v-if="result">
      <!-- 访客信息卡 -->
      <view class="card">
        <view class="visitor">
          <view class="visitor__avatar">
            <text class="visitor__avatar-char">{{ avatarChar }}</text>
          </view>
          <view class="visitor__meta">
            <text class="visitor__name">{{ result.userName }}</text>
            <text v-if="result.badge" class="visitor__badge">{{ pickText(result.badge, lang) }}</text>
          </view>
        </view>
        <view class="info-row">
          <text class="info-row__label">{{ t('giftVerify.fieldCode') }}</text>
          <text class="info-row__value info-row__value--code">{{ result.redeemCode }}</text>
        </view>
        <view class="info-row info-row--last">
          <text class="info-row__label">{{ t('giftVerify.fieldProgress') }}</text>
          <view
            class="info-row__value info-row__value--progress"
            :class="{ 'info-row__value--complete': isComplete }"
          >
            <Icon v-if="isComplete" name="check" :size="14" color="#10b981" />
            <text>{{
              isComplete
                ? t('giftVerify.progressDone', {
                    collected: result.progress.collected,
                    total: result.progress.total,
                  })
                : t('giftVerify.progressPartial', {
                    collected: result.progress.collected,
                    total: result.progress.total,
                  })
            }}</text>
          </view>
        </view>
      </view>

      <!-- 打卡记录卡 -->
      <view class="card">
        <text class="card__title">{{ t('giftVerify.recordsTitle') }}</text>
        <view v-if="records.length" class="records">
          <view
            v-for="(rec, i) in records"
            :key="i"
            class="record"
            :class="{ 'record--last': i === records.length - 1 }"
          >
            <view class="record__icon" :style="{ background: rec.bg }">
              <Icon :name="rec.icon" :size="14" :color="rec.iconColor" />
            </view>
            <text class="record__name">{{ rec.name }}</text>
            <text class="record__time">{{ rec.time }}</text>
          </view>
        </view>
        <text v-else class="records__empty">{{ t('giftVerify.recordsEmpty') }}</text>
      </view>

      <!-- 操作区 -->
      <view class="action">
        <!-- 已发放横幅 -->
        <view v-if="result.delivered" class="redeemed">
          <Icon name="checkCircle" :size="20" color="#10b981" />
          <view class="redeemed__body">
            <text class="redeemed__text">{{ t('giftVerify.delivered') }}</text>
            <text v-if="result.deliveredAt" class="redeemed__time">{{ result.deliveredAt }}</text>
          </view>
        </view>

        <view
          class="confirm-btn"
          :class="{ 'confirm-btn--disabled': !canDeliver }"
          hover-class="confirm-btn--press"
          :hover-stay-time="80"
          @tap="onConfirm"
        >
          <text class="confirm-btn__text">{{
            result.delivered ? t('giftVerify.delivered') : t('giftVerify.confirm')
          }}</text>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.gift {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});
}

/* ───────────── 工作人员标识条（琥珀，原型 .staff-badge 非 token 一次性配色） ───────────── */
.staff-badge {
  display: flex;
  align-items: center;
  gap: $space-2;
  padding: rpx(10) rpx(14);
  background: #fef3c7;
  border-left: rpx(3) solid #f59e0b;

  &__text {
    @include text($fs-caption, 1.4, $fw-medium, #92400e);
  }
}

/* ───────────── 白色卡片 ───────────── */
.card {
  margin: rpx(14) rpx(14) 0;
  padding: $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__title {
    display: block;
    margin-bottom: rpx(14);
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
  }
}

/* ───────────── 输入卡 ───────────── */
.input-card__label {
  display: block;
  margin-bottom: $space-3;
  @include text($fs-body, 1.4, $fw-bold, $color-text-title);
}

.code-input {
  width: 100%;
  height: rpx(48);
  border: rpx(2) solid #d1d5db;
  border-radius: $radius-sm;
  text-align: center;
  letter-spacing: rpx(2);
  background: $color-surface;
  @include text($fs-h3, 1, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard;

  &--error {
    border-color: $color-error;
  }
}

.query-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  height: rpx(48);
  margin-top: $space-3;
  border-radius: $radius-sm;
  background: $gradient-brand;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.85;
  }

  &__text {
    @include text($fs-body, 1, $fw-semibold, $color-text-inverse);
  }
}

.error-hint {
  display: block;
  margin-top: $space-2;
  text-align: center;
  @include text($fs-caption, $lh-caption, $fw-regular, $color-error);
}

/* ───────────── 访客信息 ───────────── */
.visitor {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding-bottom: rpx(14);
  border-bottom: $border-width solid $color-divider;

  &__avatar {
    flex-shrink: 0;
    width: rpx(48);
    height: rpx(48);
    border-radius: 50%;
    background: $gradient-brand;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__avatar-char {
    @include text($fs-h3, 1, $fw-bold, $color-text-inverse);
  }

  &__meta {
    display: flex;
    align-items: center;
  }

  &__name {
    @include text($fs-body, 1.3, $fw-bold, $color-text-title);
  }

  &__badge {
    margin-left: $space-2;
    padding: rpx(2) $space-2;
    border-radius: $radius-sm;
    background: rgba($color-brand-primary, 0.1);
    @include text(rpx(11), 1.4, $fw-semibold, $color-brand-primary);
  }
}

.info-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: $space-3 0;
  border-bottom: $border-width solid $color-bg-page;

  &--last {
    padding-bottom: 0;
    border-bottom: none;
  }

  &__label {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  &__value {
    @include text($fs-body, 1.4, $fw-medium, $color-text-title);

    &--code {
      font-family: 'SF Mono', 'Fira Code', 'Consolas', monospace;
      letter-spacing: rpx(1);
      color: $color-brand-primary;
      font-weight: $fw-semibold;
    }

    &--progress {
      display: flex;
      align-items: center;
      gap: rpx(4);
    }

    &--complete {
      color: #10b981;
      font-weight: $fw-semibold;
    }
  }
}

/* ───────────── 打卡记录 ───────────── */
.records {
  display: flex;
  flex-direction: column;
}

.record {
  display: flex;
  align-items: center;
  gap: $space-2;
  padding: rpx(10) 0;
  border-bottom: $border-width solid $color-bg-page;

  &--last {
    border-bottom: none;
    padding-bottom: rpx(4);
  }

  &__icon {
    flex-shrink: 0;
    width: rpx(28);
    height: rpx(28);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__name {
    flex: 1;
    @include text($fs-body, 1.4, $fw-medium, $color-text-title);
  }

  &__time {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
    white-space: nowrap;
  }
}

.records__empty {
  display: block;
  text-align: center;
  padding: $space-4 0;
  @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
}

/* ───────────── 操作区 ───────────── */
.action {
  margin: rpx(14);
}

.redeemed {
  display: flex;
  align-items: center;
  gap: $space-2;
  margin-bottom: $space-3;
  padding: rpx(14);
  border-radius: $radius-sm;
  background: #ecfdf5;
  border: $border-width solid #a7f3d0;

  &__body {
    display: flex;
    flex-direction: column;
  }

  &__text {
    @include text($fs-body, 1.4, $fw-semibold, #065f46);
  }

  &__time {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
    margin-top: rpx(2);
  }
}

.confirm-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  height: rpx(48);
  border-radius: $radius-sm;
  background: $gradient-brand;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.85;
  }

  &--disabled {
    background: #d1d5db;

    .confirm-btn__text {
      color: $color-text-inverse;
    }
  }

  &__text {
    @include text($fs-body, 1, $fw-semibold, $color-text-inverse);
  }
}
</style>
