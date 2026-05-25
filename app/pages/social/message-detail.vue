<!--
  HICOOL 2026 · 联系详情页（US-056）

  原型基线：E:\AI\summit_html_codex\message-detail.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「联系详情」+ 返回（AppNavBar brand；原型右上『更多/三点』无功能装饰不渲染；
    原型底部 4 项假底栏（非 tab 页）不渲染）。
  - 说明条 → 记录卡（头像 / 姓名 + 身份标签 + 处理状态 / 公司 · 职务 / 联系类型·提交时间·来源·处理人）
    → 申请人信息（姓名/公司/职务/邮箱/手机/身份标签 + 申请说明）→ 处理进度时间轴。
  - 底部操作：拒绝 + 同意（仅 card_request 且待处理 pending；AC#2 嘉宾处理交换名片申请）。

  名片申请处理（AC#2/#3）：
  - 仅 category='card_request' 且 exchangeStatus='pending' 显示「拒绝/同意」（canProcess）；
    同意/拒绝 → respondCardExchange（US-050 后端）→ 乐观更新 + Toast + uni.$emit 通知列表 + 返回。
  - 留言记录（guest/audience）仅展示信息（标题改「联系人信息/留言内容」），无处理进度时间轴与操作（本期不支持会话式回复）。
  - 不展示在线/已读未读/输入中等 IM 语义（AC#3）。

  两态：加载骨架 / 接口失败可重试 / 记录不存在空态。
  dev 预览：?id=mc1(待处理) / mc2(已同意) / mc3(已拒绝) / m1(观众留言) / mg1(嘉宾留言)。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useMessageDetail } from '@/composables/useMessageDetail'
import { respondCardExchange } from '@/services/social'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { CardExchangeDecision, IdentityTagCode, Lang, LangText } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  record,
  tags,
  isCardRequest,
  exchangeStatus,
  canProcess,
  load,
  setExchangeStatus,
} = useMessageDetail()

const recordId = ref('')

type StatusType = 'default' | 'brand' | 'success' | 'warning' | 'error' | 'info'

const IDENTITY_TAG_TYPE: Record<IdentityTagCode, StatusType> = {
  entrepreneur: 'success',
  investor: 'info',
  government: 'brand',
  enterprise: 'warning',
  media: 'error',
  university: 'info',
  audience: 'default',
  other: 'default',
}

const tagLabelMap = computed(() => {
  const map: Partial<Record<IdentityTagCode, LangText>> = {}
  for (const tag of tags.value) map[tag.code] = tag.label
  return map
})

/** 记录头部身份徽标（取首个身份标签）。 */
const identityBadge = computed<{ type: StatusType; text: string } | null>(() => {
  const code = record.value?.fromIdentityTags?.[0]
  if (!code) return null
  const label = tagLabelMap.value[code]
  return label ? { type: IDENTITY_TAG_TYPE[code], text: pickText(label, lang.value) } : null
})

/** 身份标签明细（申请人信息「身份标签」，多项以 / 连接）。 */
const identityText = computed(() => {
  const codes = record.value?.fromIdentityTags ?? []
  return codes
    .map((c) => {
      const label = tagLabelMap.value[c]
      return label ? pickText(label, lang.value) : ''
    })
    .filter(Boolean)
    .join(' / ')
})

/** 公司 · 职务（原型 record-role）。 */
const roleText = computed(() => {
  const r = record.value
  if (!r) return ''
  return [pickText(r.fromCompany, lang.value), r.fromTitle ? pickText(r.fromTitle, lang.value) : '']
    .filter(Boolean)
    .join(' · ')
})

/** 渠道：名片申请 → 交换名片申请；其余 → 留言。 */
const channelLabel = computed(() =>
  isCardRequest.value ? t('messageRecord.channelCardRequest') : t('messageRecord.channelMessage'),
)

/** 处理人（已处理后显示；待处理显示「待处理」）。 */
const handlerText = computed(() => {
  const r = record.value
  return r?.handler ? pickText(r.handler, lang.value) : t('messageRecord.handlerPending')
})

/** 处理状态徽标：card_request 取交换态，其余取处理态。 */
const statusBadge = computed<{ type: StatusType; text: string }>(() => {
  const r = record.value
  if (!r) return { type: 'default', text: '' }
  if (r.category === 'card_request') {
    switch (r.exchangeStatus) {
      case 'agreed':
        return { type: 'success', text: t('messageRecord.exchangeAgreed') }
      case 'rejected':
        return { type: 'error', text: t('messageRecord.exchangeRejected') }
      default:
        return { type: 'warning', text: t('messageRecord.exchangePending') }
    }
  }
  switch (r.status) {
    case 'following':
      return { type: 'info', text: t('messageRecord.statusFollowing') }
    case 'done':
      return { type: 'success', text: t('messageRecord.statusDone') }
    case 'closed':
      return { type: 'default', text: t('messageRecord.statusClosed') }
    default:
      return { type: 'warning', text: t('messageRecord.statusPending') }
  }
})

const emailVal = computed(() => record.value?.contact?.email || '')
const mobileVal = computed(() => record.value?.contact?.mobile || '')
const wechatVal = computed(() => record.value?.contact?.wechat || '')
const fullContentText = computed(() => {
  const r = record.value
  if (!r) return ''
  return r.fullContent ? pickText(r.fullContent, lang.value) : pickText(r.summary, lang.value)
})

/** 申请说明 / 留言内容 标签（按记录类型）。 */
const noteLabel = computed(() =>
  isCardRequest.value ? t('messageRecord.noteApplicant') : t('messageRecord.noteMessage'),
)
/** 申请人信息 / 联系人信息 标题。 */
const sectionTitle = computed(() =>
  isCardRequest.value ? t('messageRecord.sectionApplicant') : t('messageRecord.sectionContact'),
)
/** 说明条文案（名片申请 / 留言）。 */
const tipText = computed(() =>
  isCardRequest.value ? t('messageRecord.detailTip') : t('messageRecord.detailTipMessage'),
)

/** 处理进度时间轴（仅 card_request）。 */
interface TimelineItem {
  gray: boolean
  title: string
  lines: string[]
}
const timeline = computed<TimelineItem[]>(() => {
  const r = record.value
  if (!r || !isCardRequest.value) return []
  const items: TimelineItem[] = [
    {
      gray: false,
      title: t('messageRecord.tlReceivedTitle'),
      lines: [r.createdAt, t('messageRecord.tlReceivedDesc')],
    },
  ]
  if (exchangeStatus.value === 'agreed') {
    items.push({
      gray: false,
      title: t('messageRecord.tlAgreedTitle'),
      lines: [r.resolvedAt || '', t('messageRecord.tlAgreedDesc')].filter(Boolean),
    })
  } else if (exchangeStatus.value === 'rejected') {
    items.push({
      gray: false,
      title: t('messageRecord.tlRejectedTitle'),
      lines: [r.resolvedAt || '', t('messageRecord.tlRejectedDesc')].filter(Boolean),
    })
  } else {
    items.push({
      gray: true,
      title: t('messageRecord.tlPendingTitle'),
      lines: [t('messageRecord.tlPendingAgree'), t('messageRecord.tlPendingReject')],
    })
  }
  return items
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

function reload(): void {
  load(recordId.value)
}

/** 同意/拒绝：处理交换名片申请 → 乐观更新 + Toast + 通知列表 + 返回。 */
async function respond(decision: CardExchangeDecision): Promise<void> {
  const r = record.value
  if (!r || !canProcess.value) return
  try {
    const res = await respondCardExchange({ id: r.id, decision })
    setExchangeStatus(res.status)
    uni.$emit('message:processed', { id: r.id, status: res.status })
    showToast(
      decision === 'agree' ? t('messageRecord.approveSuccess') : t('messageRecord.rejectSuccess'),
    )
    setTimeout(() => {
      uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/mine/mine' }) })
    }, 1200)
  } catch (e) {
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

onLoad((query) => {
  recordId.value = (query?.id as string) || 'mc1'
  load(recordId.value)
})
</script>

<template>
  <view class="md">
    <AppNavBar :title="t('messageRecord.detailNavTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="md__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('messageRecord.detailLoadError')"
      :retry-text="t('common.retry')"
      @retry="reload"
    />

    <!-- 记录不存在 -->
    <EmptyState v-else-if="!record" :text="t('messageRecord.detailEmpty')" />

    <!-- 正常 -->
    <template v-else>
      <view class="md__body">
        <!-- 说明条 -->
        <view class="md__tip">{{ tipText }}</view>

        <!-- 记录卡 -->
        <view class="record-card">
          <view class="record-card__head">
            <Avatar :name="record.fromName" :size="48" />
            <view class="record-card__info">
              <view class="record-card__name-row">
                <text class="record-card__name">{{ record.fromName }}</text>
                <StatusTag v-if="identityBadge" :type="identityBadge.type" :text="identityBadge.text" />
                <StatusTag :type="statusBadge.type" :text="statusBadge.text" />
              </view>
              <text v-if="roleText" class="record-card__role">{{ roleText }}</text>
            </view>
          </view>

          <view class="record-card__meta">
            <view class="meta-cell">
              <text class="meta-cell__label">{{ t('messageRecord.metaContactType') }}</text>
              <text class="meta-cell__value">{{ channelLabel }}</text>
            </view>
            <view class="meta-cell">
              <text class="meta-cell__label">{{ t('messageRecord.metaCreatedAt') }}</text>
              <text class="meta-cell__value">{{ record.createdAt }}</text>
            </view>
            <view v-if="record.source" class="meta-cell">
              <text class="meta-cell__label">{{ t('messageRecord.metaSource') }}</text>
              <text class="meta-cell__value">{{ pickText(record.source, lang) }}</text>
            </view>
            <view class="meta-cell">
              <text class="meta-cell__label">{{ t('messageRecord.metaHandler') }}</text>
              <text class="meta-cell__value">{{ handlerText }}</text>
            </view>
          </view>
        </view>

        <!-- 申请人信息 / 联系人信息 -->
        <view class="section-card">
          <text class="section-card__title">{{ sectionTitle }}</text>
          <view class="detail-grid">
            <view class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelName') }}</text>
              <text class="detail-item__value">{{ record.fromName }}</text>
            </view>
            <view class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelCompany') }}</text>
              <text class="detail-item__value">{{ pickText(record.fromCompany, lang) }}</text>
            </view>
            <view v-if="record.fromTitle" class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelTitle') }}</text>
              <text class="detail-item__value">{{ pickText(record.fromTitle, lang) }}</text>
            </view>
            <view v-if="emailVal" class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelEmail') }}</text>
              <text class="detail-item__value">{{ emailVal }}</text>
            </view>
            <view v-if="mobileVal" class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelMobile') }}</text>
              <text class="detail-item__value">{{ mobileVal }}</text>
            </view>
            <view v-if="wechatVal" class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelWechat') }}</text>
              <text class="detail-item__value">{{ wechatVal }}</text>
            </view>
            <view v-if="identityText" class="detail-item">
              <text class="detail-item__label">{{ t('messageRecord.labelIdentity') }}</text>
              <text class="detail-item__value">{{ identityText }}</text>
            </view>
            <view v-if="fullContentText" class="detail-item detail-item--full">
              <text class="detail-item__label">{{ noteLabel }}</text>
              <view class="message-box">{{ fullContentText }}</view>
            </view>
          </view>
        </view>

        <!-- 处理进度（仅名片申请） -->
        <view v-if="isCardRequest" class="section-card">
          <text class="section-card__title">{{ t('messageRecord.sectionProgress') }}</text>
          <view class="timeline">
            <view v-for="(it, i) in timeline" :key="i" class="timeline-item">
              <view class="timeline-dot" :class="{ 'timeline-dot--gray': it.gray }" />
              <view class="timeline-content">
                <text class="timeline-content__title">{{ it.title }}</text>
                <text v-for="(ln, j) in it.lines" :key="j" class="timeline-content__line">{{
                  ln
                }}</text>
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- 底部操作：拒绝 + 同意（仅 card_request 待处理） -->
      <view v-if="canProcess" class="md__actions">
        <view
          class="md__btn md__btn--secondary"
          hover-class="md__btn--press"
          :hover-stay-time="80"
          @tap="respond('reject')"
        >
          <text>{{ t('messageRecord.btnReject') }}</text>
        </view>
        <view
          class="md__btn md__btn--primary"
          hover-class="md__btn--press"
          :hover-stay-time="80"
          @tap="respond('agree')"
        >
          <text>{{ t('messageRecord.btnApprove') }}</text>
        </view>
      </view>

      <Toast v-model:visible="toast.show" :message="toast.msg" />
    </template>
  </view>
</template>

<style lang="scss" scoped>
.md {
  min-height: 100vh;
  background: $color-bg-page;

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 正文留底部操作栏 + 安全区（仅待处理才有操作栏，按最大高度留白防遮挡） */
  &__body {
    padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(68)} + #{$space-6});
  }

  /* 说明条（原型 .page-tip） */
  &__tip {
    margin: $space-3 $page-padding 0;
    padding: $space-3;
    border-radius: $radius-md;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.7, $fw-regular, $color-brand-primary);
  }

  /* ───────────── 底部操作栏 ───────────── */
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

/* ───────────── 记录卡（原型 .record-card） ───────────── */
.record-card {
  @include card;
  margin: $space-3 $page-padding 0;
  padding: $space-4;

  &__head {
    display: flex;
    align-items: center;
    gap: $space-3;
  }

  &__info {
    flex: 1;
    min-width: 0;
  }

  &__name-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: $space-2;
  }

  &__name {
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
  }

  &__role {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
  }

  &__meta {
    margin-top: $space-3;
    display: flex;
    flex-wrap: wrap;
  }
}

.meta-cell {
  width: 50%;
  box-sizing: border-box;
  margin-top: $space-3;

  &:nth-child(odd) {
    padding-right: $space-2;
  }

  &__label {
    display: block;
    margin-bottom: rpx(4);
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__value {
    display: block;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-title);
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

.detail-grid {
  display: flex;
  flex-wrap: wrap;
}

.detail-item {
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
}

.message-box {
  margin-top: rpx(4);
  padding: $space-3;
  border-radius: $radius-md;
  background: rgba($color-brand-primary, 0.05);
  @include text($fs-caption, 1.8, $fw-regular, $color-text-secondary);
}

/* ───────────── 处理进度时间轴 ───────────── */
.timeline {
  display: flex;
  flex-direction: column;
  gap: $space-4;
}

.timeline-item {
  display: flex;
  gap: $space-3;
  align-items: flex-start;
}

.timeline-dot {
  flex-shrink: 0;
  width: rpx(16);
  height: rpx(16);
  margin-top: rpx(8);
  border-radius: $radius-pill;
  background: $color-brand-primary;

  &--gray {
    background: $color-divider;
  }
}

.timeline-content {
  flex: 1;
  min-width: 0;

  &__title {
    display: block;
    margin-bottom: rpx(4);
    @include text($fs-caption, 1.5, $fw-semibold, $color-text-title);
  }

  &__line {
    display: block;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-tertiary);
  }
}
</style>
