<!--
  HICOOL 2026 · 联系记录列表页（US-056）

  原型基线：E:\AI\summit_html_codex\message-list.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「联系记录」+ 返回（AppNavBar brand·非 tab 页保留返回；
    原型右上『更多/三点』为无功能装饰图标，沿用同域 US-051/052/053 既有约定不渲染；
    原型底部 4 项假底栏（非 tab 页）不渲染）。
  - 说明条 notice-bar → 搜索 → 分类 Tab（全部/嘉宾/观众/名片申请，对应 MessageCategory）→ 统计 → 记录列表。
  - 记录项（AC#4，§3.9.1）：头像 / 姓名 + 身份标签 / 最新留言摘要 / 时间 / 处理状态 / 联系方式类型；
    名片申请项额外展示渠道「交换名片申请」+ 来源；处理状态：card_request 取交换态(待处理/已同意/已拒绝)，留言取处理态。
  - 不展示在线/已读未读/输入中等 IM 语义（AC#3）；未读以小圆点提示（read-tracking 业务可视化，进详情乐观置已读）。
  - 点记录 → 联系详情 message-detail（同时本地置已读）；详情同意/拒绝结果经 uni.$emit 回传同步本列表。

  三态：加载骨架 / 接口失败可重试 / 全量空态；分类+关键词过滤后为空显示列表内空态。
  默认分类【全部】：原型默认选中『名片申请』为 demo 数据所致（仅有名片申请项），联系记录收件箱默认全部更合理
  （布局元素看原型·业务行为看 PRD，同 US-051 修正原型 demo 驱动的选中态）。
-->
<script setup lang="ts">
import { computed } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useMessageList, ALL_CATEGORY } from '@/composables/useMessageList'
import { pickText } from '@/utils/lang'
import type {
  CardExchangeStatus,
  ContactMethodType,
  IdentityTagCode,
  Lang,
  LangText,
  MessageRecord,
} from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  tags,
  keyword,
  activeTab,
  filteredRecords,
  isEmptyAll,
  load,
  markRead,
  applyExchangeResult,
} = useMessageList()

type StatusType = 'default' | 'brand' | 'success' | 'warning' | 'error' | 'info'

/** 身份编码 → 标签语义色（对齐原型 identity-badge 多彩配色，业务字典看 PRD §5.1.2）。 */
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

const EN_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

// 分类 Tab（全部 + 嘉宾/观众/名片申请，匹配 Tabs 组件 TabItem{key,label}）。
const categoryTabs = computed(() => [
  { key: ALL_CATEGORY, label: t('messageRecord.tabAll') },
  { key: 'guest', label: t('messageRecord.tabGuest') },
  { key: 'audience', label: t('messageRecord.tabAudience') },
  { key: 'card_request', label: t('messageRecord.tabCardRequest') },
])

// 身份编码 → 多语言标签（记录身份徽标取值）。
const tagLabelMap = computed(() => {
  const map: Partial<Record<IdentityTagCode, LangText>> = {}
  for (const tag of tags.value) map[tag.code] = tag.label
  return map
})

/** 记录身份徽标文案（取首个身份标签经字典映射）。 */
function badgeText(r: MessageRecord): string {
  const code = r.fromIdentityTags?.[0]
  const label = code ? tagLabelMap.value[code] : undefined
  return label ? pickText(label, lang.value) : ''
}

/** 记录身份徽标语义色。 */
function badgeType(r: MessageRecord): StatusType {
  const code = r.fromIdentityTags?.[0]
  return code ? IDENTITY_TAG_TYPE[code] : 'default'
}

/** 渠道：名片申请 → 交换名片申请；其余 → 留言。 */
function channelLabel(r: MessageRecord): string {
  return r.category === 'card_request'
    ? t('messageRecord.channelCardRequest')
    : t('messageRecord.channelMessage')
}

/** 联系方式类型展示（§3.9.1）。 */
const CONTACT_TYPE_KEY: Record<ContactMethodType, string> = {
  mobile: 'messageRecord.contactTypeMobile',
  email: 'messageRecord.contactTypeEmail',
  wechat: 'messageRecord.contactTypeWechat',
}
function contactTypeLabel(r: MessageRecord): string {
  return r.contactType ? t(CONTACT_TYPE_KEY[r.contactType]) : ''
}

/** 处理状态徽标：card_request 取交换态，其余取处理态。 */
function statusBadge(r: MessageRecord): { type: StatusType; text: string } {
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
}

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
  if (recTs === todayTs) return `${t('messageRecord.today')}${hm}`
  if (recTs === todayTs - dayMs) return `${t('messageRecord.yesterday')}${hm}`
  const enMonth = EN_MONTHS[m - 1] ?? String(m)
  if (y === now.getFullYear()) {
    return lang.value === 'en' ? `${enMonth} ${d}` : `${m}月${d}日`
  }
  return lang.value === 'en' ? `${enMonth} ${d}, ${y}` : `${y}年${m}月${d}日`
}

/** 点记录 → 联系详情（先本地置已读，列表 keep-alive 故返回时保留）。 */
function goDetail(r: MessageRecord): void {
  markRead(r.id)
  uni.navigateTo({ url: `/pages/social/message-detail?id=${r.id}` })
}

/** 详情同意/拒绝结果回传同步本列表。 */
function onProcessed(payload: { id: string; status: CardExchangeStatus }): void {
  applyExchangeResult(payload.id, payload.status)
}

onLoad(() => {
  uni.$off('message:processed', onProcessed)
  uni.$on('message:processed', onProcessed)
  load()
})

onUnload(() => {
  uni.$off('message:processed', onProcessed)
})
</script>

<template>
  <view class="mlist">
    <AppNavBar :title="t('messageRecord.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="mlist__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('messageRecord.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 全量空态 -->
    <EmptyState v-else-if="isEmptyAll" :text="t('messageRecord.empty')" />

    <!-- 正常 -->
    <template v-else>
      <!-- 说明条 -->
      <view class="mlist__notice">{{ t('messageRecord.notice') }}</view>

      <!-- 搜索 -->
      <view class="mlist__search-bar">
        <view class="mlist__search">
          <text class="mlist__search-icon"><Icon name="search" :size="8" /></text>
          <input
            v-model="keyword"
            class="mlist__search-input"
            type="text"
            :placeholder="t('messageRecord.searchPlaceholder')"
            placeholder-class="mlist__search-ph"
            confirm-type="search"
          />
        </view>
      </view>

      <!-- 分类 Tab -->
      <Tabs v-model="activeTab" :tabs="categoryTabs" />

      <!-- 统计 -->
      <view class="mlist__meta">{{ t('messageRecord.sectionMeta', { count: filteredRecords.length }) }}</view>

      <!-- 记录列表 -->
      <view class="mlist__list">
        <EmptyState v-if="!filteredRecords.length" :text="t('messageRecord.noMatch')" />

        <view
          v-for="r in filteredRecords"
          :key="r.id"
          class="msg-item"
          hover-class="msg-item--press"
          :hover-stay-time="80"
          @tap="goDetail(r)"
        >
          <Avatar :name="r.fromName" :size="48" />
          <view class="msg-item__info">
            <view class="msg-item__row1">
              <view class="msg-item__name-wrap">
                <view v-if="!r.read" class="msg-item__dot" />
                <text class="msg-item__name">{{ r.fromName }}</text>
                <StatusTag v-if="badgeText(r)" :type="badgeType(r)" :text="badgeText(r)" />
              </view>
              <text class="msg-item__time">{{ formatTime(r.createdAt) }}</text>
            </view>

            <text class="msg-item__preview">{{ pickText(r.summary, lang) }}</text>

            <view class="msg-item__meta">
              <view class="msg-item__meta-left">
                <text class="msg-item__channel">{{ channelLabel(r) }}</text>
                <text v-if="contactTypeLabel(r)" class="msg-item__sub">{{
                  t('messageRecord.contactTypePrefix') + contactTypeLabel(r)
                }}</text>
                <text v-if="r.source" class="msg-item__sub">{{
                  t('messageRecord.sourcePrefix') + pickText(r.source, lang)
                }}</text>
              </view>
              <StatusTag :type="statusBadge(r).type" :text="statusBadge(r).text" />
            </view>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.mlist {
  min-height: 100vh;
  background: $color-surface;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 说明条（原型 .notice-bar，浅品牌底） */
  &__notice {
    margin: $space-3 $space-4 0;
    padding: $space-3;
    border-radius: $radius-md;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.6, $fw-regular, $color-brand-primary);
  }

  /* 搜索行（原型 .search-bar，白底） */
  &__search-bar {
    padding: $space-3 $space-4 0;
    background: $color-surface;
  }

  &__search {
    display: flex;
    align-items: center;
    gap: $space-2;
    height: rpx(76);
    padding: 0 $space-3;
    border-radius: $radius-pill;
    background: $color-bg-subtle;
  }

  &__search-icon {
    display: inline-flex;
    flex-shrink: 0;
    color: $color-text-tertiary;
  }

  &__search-input {
    flex: 1;
    min-width: 0;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-title);
  }

  &__search-ph {
    color: $color-text-tertiary;
  }

  /* 统计（原型 .section-meta） */
  &__meta {
    padding: $space-3 $space-4 $space-2;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
  }

  &__list {
    display: flex;
    flex-direction: column;
  }
}

/* ───────────── 记录项（原型 .msg-item） ───────────── */
.msg-item {
  display: flex;
  align-items: flex-start;
  padding: $space-4 $space-4;
  border-bottom: $border-width solid $color-bg-subtle;
  background: $color-surface;
  transition: background-color $motion-fast $ease-standard;

  &--press {
    background: $color-bg-subtle;
  }

  &__info {
    flex: 1;
    min-width: 0;
    margin-left: $space-3;
  }

  &__row1 {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
  }

  &__name-wrap {
    display: flex;
    align-items: center;
    gap: $space-2;
    min-width: 0;
  }

  /* 未读小圆点（read-tracking 业务可视化；进详情乐观置已读后消失） */
  &__dot {
    flex-shrink: 0;
    width: rpx(12);
    height: rpx(12);
    border-radius: $radius-pill;
    background: $color-error;
  }

  &__name {
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
    @include ellipsis;
    flex-shrink: 1;
    min-width: 0;
  }

  &__time {
    flex-shrink: 0;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__preview {
    display: block;
    margin-top: rpx(6);
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
  }

  &__meta {
    margin-top: $space-2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
  }

  &__meta-left {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: $space-2;
    min-width: 0;
  }

  /* 渠道标签（原型 .channel-badge） */
  &__channel {
    padding: rpx(2) $space-2;
    border-radius: $radius-pill;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.4, $fw-regular, $color-brand-primary);
  }

  &__sub {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }
}
</style>
