<!--
  HICOOL 2026 · 嘉宾名片页（US-053）

  原型基线：E:\AI\summit_html_codex\audience-card.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏「嘉宾名片」+ 返回（AppNavBar brand；原型右上『更多/圆圈』为无功能装饰图标，
    沿用同域 US-051/052 既有约定不渲染）；原型底部 4 项假底栏（非 tab 页）不渲染。
  - 头部：头像 / 姓名 / 公司 · 职务 / 标签（嘉宾角色徽标 + 身份标签）；
  - 名片说明条（数据驱动自 canExchange，原型为静态 demo 文案 → 按 contactCard noteEmail 口径派生 i18n）；
  - 个人简介 + 名片交换状态面板（仅嘉宾且已公开名片可见）+ 完整联系方式（仅同意后展示）；参与议程（议程卡）。
  - 底部操作：发邮件(主·渐变) + 交换名片(次·状态驱动)。1:1 原型 .bottom-action-bar（发邮件 primary / 交换名片 secondary）。

  名片交换（AC#2/#3）：
  - 仅嘉宾且已开启「公开我的名片」(visibilityScope='public') 才展示交换名片入口（canExchange，§US-072）。
  - 按钮态：未申请→「交换名片」(点开申请弹窗) / 待处理→「待对方处理」(禁用) /
    已同意→「查看联系方式」(滚动到联系方式+提示) / 已拒绝→「已拒绝」(禁用)。
  - 完整联系方式（邮箱/手机/微信）仅在 exchangeStatus='agreed' 时展示。
  - 申请弹窗复用 Modal（标题+申请说明 textarea+取消/发送），发送后乐观置 pending（真实状态由后端回传）。

  登录态门控（AC#3 / §3.8.7）：未登录→提示先登录(不拉数据)；对方关闭名片(private/disabled)→不可查看。
  状态顺序：加载骨架 / 未登录(请先登录) / 接口失败可重试 / 不可查看(对方关闭) / 正常。
  dev 预览：?state=none|pending|agreed|rejected 覆盖交换状态（放 HASH 段，仅预览）。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useAudienceCard } from '@/composables/useAudienceCard'
import { requestCardExchange, toggleFavorite } from '@/services/social'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { CardExchangeStatus, IdentityTagCode, Lang, LangText } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  card,
  tags,
  needLogin,
  blocked,
  exchangeStatus,
  canExchange,
  contactVisible,
  start,
  load,
  setFavorited,
  setExchangeStatus,
} = useAudienceCard()

const userId = ref('')

// 身份编码 → 双语 label（header 身份标签取值；§5.1.2 字典）。
const tagLabelMap = computed(() => {
  const map: Partial<Record<IdentityTagCode, LangText>> = {}
  for (const tag of tags.value) map[tag.code] = tag.label
  return map
})

/** header 标签：嘉宾角色徽标 + 身份标签（identityTags → 字典 label）。 */
const headerTags = computed<string[]>(() => {
  const c = card.value
  if (!c) return []
  const out: string[] = []
  if (c.isGuest) out.push(t('social.guestBadge'))
  for (const code of c.identityTags) {
    const label = tagLabelMap.value[code]
    if (label) out.push(pickText(label, lang.value))
  }
  return out
})

/** 公司 · 职务（原型 .profile-position）。 */
const positionText = computed(() => {
  const c = card.value
  if (!c) return ''
  return [pickText(c.company, lang.value), pickText(c.title, lang.value)].filter(Boolean).join(' · ')
})

const bioText = computed(() => (card.value?.bio ? pickText(card.value.bio, lang.value) : ''))
const agendaRefs = computed(() => card.value?.agendaRefs ?? [])

/** 完整联系方式（仅同意后由 contactVisible 门控展示）。 */
const contactItems = computed<{ label: string; value: string }[]>(() => {
  const ct = card.value?.contact
  if (!ct) return []
  const items: { label: string; value: string }[] = []
  if (ct.email) items.push({ label: t('audienceCard.labelEmail'), value: ct.email })
  if (ct.mobile) items.push({ label: t('audienceCard.labelMobile'), value: ct.mobile })
  if (ct.wechat) items.push({ label: t('audienceCard.labelWechat'), value: ct.wechat })
  return items
})

/** 发邮件可用的邮箱（仅同意后可见）。 */
const email = computed(() => (contactVisible.value ? card.value?.contact?.email || '' : ''))

/** 名片说明条：是否已公开名片交换派生不同文案。 */
const noteText = computed(() =>
  canExchange.value ? t('audienceCard.notePublic') : t('audienceCard.noteNotPublic'),
)

/** 交换状态面板描述（未申请/待处理/已同意/已拒绝）。 */
const exchangeDesc = computed(() => {
  switch (exchangeStatus.value) {
    case 'pending':
      return t('audienceCard.descPending')
    case 'agreed':
      return t('audienceCard.descAgreed')
    case 'rejected':
      return t('audienceCard.descRejected')
    default:
      return t('audienceCard.descNone')
  }
})

/** 交换状态药丸（未申请无药丸）。 */
const exchangePill = computed<{ type: 'warning' | 'success' | 'error'; text: string } | null>(() => {
  switch (exchangeStatus.value) {
    case 'pending':
      return { type: 'warning', text: t('audienceCard.pillPending') }
    case 'agreed':
      return { type: 'success', text: t('audienceCard.pillAgreed') }
    case 'rejected':
      return { type: 'error', text: t('audienceCard.pillRejected') }
    default:
      return null
  }
})

/** 交换按钮文案（按钮态：交换名片/待对方处理/查看联系方式/已拒绝）。 */
const exchangeBtnText = computed(() => {
  switch (exchangeStatus.value) {
    case 'pending':
      return t('audienceCard.btnPending')
    case 'agreed':
      return t('audienceCard.btnViewContact')
    case 'rejected':
      return t('audienceCard.btnRejected')
    default:
      return t('audienceCard.btnExchange')
  }
})

/** 待处理/已拒绝/已撤回 → 按钮禁用。 */
const exchangeDisabled = computed(
  () =>
    exchangeStatus.value === 'pending' ||
    exchangeStatus.value === 'rejected' ||
    exchangeStatus.value === 'withdrawn',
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

function reload(): void {
  load(userId.value)
}

/** 未登录 → 去登录页（AC#3）。 */
function goLogin(): void {
  navigateToLink('/pages/auth/login', t('social.comingSoon'))
}

/** 滚动到完整联系方式（已同意后点「查看联系方式」）。 */
function viewContact(): void {
  showToast(t('audienceCard.contactShownToast'))
  // #ifdef H5
  const el = document.querySelector('#acContact')
  if (el) (el as HTMLElement).scrollIntoView({ block: 'center' })
  // #endif
}

/** 发邮件：仅同意后有邮箱→H5 mailto / 其余端复制；否则按是否可交换给出引导。 */
function onEmail(): void {
  if (!email.value) {
    showToast(
      canExchange.value
        ? t('audienceCard.emailNeedExchange')
        : t('audienceCard.emailUndisclosedToast'),
    )
    return
  }
  // #ifdef H5
  window.location.href = `mailto:${email.value}`
  // #endif
  // #ifndef H5
  uni.setClipboardData({
    data: email.value,
    success: () => showToast(t('audienceCard.emailCopied')),
    fail: () => showToast(t('common.networkError')),
  })
  // #endif
}

// ── 名片交换申请弹窗 ──
const dialogVisible = ref(false)
const requestMsg = ref('')

/** 交换按钮动作：未申请→开弹窗 / 已同意→看联系方式 / 其余（禁用）→无操作。 */
function onExchange(): void {
  if (exchangeDisabled.value) return
  if (exchangeStatus.value === 'agreed') {
    viewContact()
  } else {
    dialogVisible.value = true
  }
}

/** 发送交换名片申请（乐观置 pending；真实状态由后端回传）。 */
async function submitRequest(): Promise<void> {
  const c = card.value
  if (!c) return
  try {
    const res = await requestCardExchange({ targetUserId: c.userId })
    setExchangeStatus(res.status)
    dialogVisible.value = false
    requestMsg.value = ''
    showToast(t('audienceCard.requestSent'))
  } catch (e) {
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

/** 收藏 / 取消收藏（乐观更新，失败回滚）。 */
async function toggleFav(): Promise<void> {
  const c = card.value
  if (!c) return
  const next = !c.favorited
  setFavorited(next)
  try {
    const res = await toggleFavorite(c.userId, next)
    if (res.favorited !== next) setFavorited(res.favorited)
    showToast(next ? t('social.favoriteAdded') : t('social.favoriteRemoved'))
  } catch (e) {
    setFavorited(!next)
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

onLoad((query) => {
  userId.value = query?.userId || 'u_3001'
  start(userId.value, query?.state as CardExchangeStatus | undefined)
})
</script>

<template>
  <view class="ac">
    <AppNavBar :title="t('audienceCard.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="ac__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 未登录：提示先登录（AC#3） -->
    <EmptyState
      v-else-if="needLogin"
      icon="🔒"
      :text="t('audienceCard.loginRequired')"
      :action-text="t('audienceCard.loginCta')"
      @action="goLogin"
    />

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('audienceCard.loadError')"
      :retry-text="t('common.retry')"
      @retry="reload"
    />

    <!-- 不可查看：对方关闭名片 / 无数据（AC#3） -->
    <EmptyState
      v-else-if="!card || blocked"
      :text="t('audienceCard.unavailable')"
      :desc="t('audienceCard.unavailableDesc')"
    />

    <!-- 正常 -->
    <template v-else>
      <view class="ac__body">
        <!-- 头部 -->
        <view class="ac__header">
          <view class="ac__avatar">
            <Avatar :src="card.avatar" :name="card.name" :size="72" />
          </view>
          <text class="ac__name">{{ card.name }}</text>
          <text v-if="positionText" class="ac__position">{{ positionText }}</text>
          <view v-if="headerTags.length" class="ac__tags">
            <text v-for="(tg, i) in headerTags" :key="i" class="ac__tag">{{ tg }}</text>
          </view>
        </view>

        <!-- 名片说明条 -->
        <view class="ac__note">{{ noteText }}</view>

        <view class="ac__divider" />

        <!-- 个人简介 + 名片交换状态 + 完整联系方式 -->
        <view class="ac__section">
          <text class="ac__section-title">{{ t('audienceCard.sectionBio') }}</text>
          <text v-if="bioText" class="ac__bio">{{ bioText }}</text>

          <!-- 名片交换状态面板（仅可交换嘉宾） -->
          <view v-if="canExchange" class="ac__request">
            <view class="ac__request-head">
              <text class="ac__request-title">{{ t('audienceCard.exchangeTitle') }}</text>
              <StatusTag v-if="exchangePill" :type="exchangePill.type" :text="exchangePill.text" />
            </view>
            <text class="ac__request-desc">{{ exchangeDesc }}</text>
          </view>

          <!-- 完整联系方式（仅同意后展示） -->
          <view v-if="contactVisible && contactItems.length" id="acContact" class="ac__contact">
            <text class="ac__contact-title">{{ t('audienceCard.contactFull') }}</text>
            <view class="ac__contact-list">
              <view v-for="(it, i) in contactItems" :key="i" class="ac__contact-item">
                <text class="ac__contact-label">{{ it.label }}</text>
                <text class="ac__contact-value">{{ it.value }}</text>
              </view>
            </view>
          </view>
        </view>

        <!-- 参与议程 -->
        <template v-if="agendaRefs.length">
          <view class="ac__divider" />
          <view class="ac__section">
            <text class="ac__section-title">{{ t('audienceCard.sectionAgenda') }}</text>
            <view class="ac__agenda-list">
              <view v-for="(a, i) in agendaRefs" :key="i" class="ac__agenda">
                <view class="ac__agenda-top">
                  <text class="ac__agenda-name">{{ pickText(a.agendaTitle, lang) }}</text>
                  <text v-if="a.time" class="ac__agenda-time">{{ a.time }}</text>
                </view>
                <text v-if="a.meta" class="ac__agenda-meta">{{ pickText(a.meta, lang) }}</text>
              </view>
            </view>
          </view>
        </template>
      </view>

      <!-- 底部操作栏：发邮件(主) + 交换名片(次·仅可交换嘉宾) -->
      <view class="ac__actions">
        <view
          class="ac__btn ac__btn--primary"
          hover-class="ac__btn--press"
          :hover-stay-time="80"
          @tap="onEmail"
        >
          <text class="ac__btn-icon"><Icon name="mail" :size="9" /></text>
          <text>{{ t('audienceCard.btnEmail') }}</text>
        </view>
        <view
          v-if="canExchange"
          class="ac__btn ac__btn--secondary"
          :class="{ 'ac__btn--disabled': exchangeDisabled }"
          :hover-class="exchangeDisabled ? '' : 'ac__btn--press'"
          :hover-stay-time="80"
          @tap="onExchange"
        >
          <text class="ac__btn-icon"><Icon name="exchange" :size="9" /></text>
          <text>{{ exchangeBtnText }}</text>
        </view>
        <!-- 收藏：紧凑前导动作（同 US-052 contact-card 调和口径） -->
        <view class="ac__fav" hover-class="ac__fav--press" :hover-stay-time="80" @tap="toggleFav">
          <text class="ac__fav-icon" :class="{ 'is-on': card.favorited }">
            <Icon :name="card.favorited ? 'starFilled' : 'star'" :size="11" />
          </text>
        </view>
      </view>

      <!-- 交换名片申请弹窗 -->
      <Modal
        v-model:visible="dialogVisible"
        :title="t('audienceCard.dialogTitle')"
        :confirm-text="t('audienceCard.dialogConfirm')"
        :cancel-text="t('common.cancel')"
        show-cancel
        @confirm="submitRequest"
      >
        <view class="ac-dialog">
          <text class="ac-dialog__desc">{{ t('audienceCard.dialogDesc') }}</text>
          <textarea
            v-model="requestMsg"
            class="ac-dialog__textarea"
            :placeholder="t('audienceCard.dialogPlaceholder')"
            :maxlength="200"
            auto-height
          />
        </view>
      </Modal>

      <Toast v-model:visible="toast.show" :message="toast.msg" />
    </template>
  </view>
</template>

<style lang="scss" scoped>
.ac {
  min-height: 100vh;
  background: $color-bg-page;

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 正文留底部操作栏 + 安全区 */
  &__body {
    padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(68)} + #{$space-6});
  }

  /* ───────────── 头部 ───────────── */
  &__header {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: $space-6 $page-padding $space-5;
    background: $color-surface;
  }

  &__avatar {
    display: inline-flex;
  }

  &__name {
    margin-top: $space-3;
    @include text($fs-h2, 1.3, $fw-bold, $color-text-title);
  }

  &__position {
    margin-top: $space-1;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
  }

  &__tags {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: $space-2;
    margin-top: $space-3;
  }

  &__tag {
    padding: rpx(4) $space-3;
    border-radius: $radius-pill;
    background: rgba($color-brand-primary, 0.1);
    @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
  }

  /* ───────────── 名片说明条 ───────────── */
  &__note {
    margin: $space-3 $page-padding 0;
    padding: $space-3;
    border-radius: $radius-md;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.7, $fw-regular, $color-brand-primary);
  }

  /* ───────────── 分区 ───────────── */
  &__divider {
    height: rpx(8);
    background: $color-bg-page;
  }

  &__section {
    padding: $space-4 $page-padding;
    background: $color-surface;
  }

  &__section-title {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-caption, 1.5, $fw-medium, $color-text-tertiary);
  }

  &__bio {
    display: block;
    @include text($fs-body, 1.8, $fw-regular, $color-text-secondary);
  }

  /* 名片交换状态面板（原型 .request-panel） */
  &__request {
    margin-top: $space-3;
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-surface;
    border: $border-width solid $color-divider;
  }

  &__request-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
    margin-bottom: rpx(6);
  }

  &__request-title {
    @include text($fs-caption, 1.5, $fw-bold, $color-text-title);
  }

  &__request-desc {
    display: block;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-secondary);
  }

  /* 完整联系方式（原型 .contact-card） */
  &__contact {
    margin-top: $space-3;
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-bg-subtle;
    border: $border-width solid $color-divider;
  }

  &__contact-title {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-caption, 1.5, $fw-bold, $color-text-title);
  }

  &__contact-list {
    display: flex;
    flex-direction: column;
    gap: $space-2;
  }

  &__contact-label {
    display: block;
    margin-bottom: rpx(3);
    @include text($fs-caption, 1.4, $fw-medium, $color-text-tertiary);
  }

  &__contact-value {
    display: block;
    @include text($fs-body, 1.6, $fw-regular, $color-text-title);
    word-break: break-all;
  }

  /* 参与议程 */
  &__agenda-list {
    display: flex;
    flex-direction: column;
    gap: $space-2;
  }

  &__agenda {
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-bg-subtle;
    border: $border-width solid rgba($color-brand-primary, 0.12);
  }

  &__agenda-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
  }

  &__agenda-name {
    flex: 1;
    min-width: 0;
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
    @include ellipsis;
  }

  &__agenda-time {
    flex-shrink: 0;
    padding: rpx(3) $space-2;
    border-radius: $radius-sm;
    background: $color-brand-primary;
    @include text($fs-caption, 1.4, $fw-semibold, $color-text-inverse);
  }

  &__agenda-meta {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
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

  /* 发邮件(主) / 交换名片(次) */
  &__btn {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: $space-1;
    height: rpx(48);
    border-radius: $radius-md;
    transition: opacity $motion-fast $ease-standard;
    @include text($fs-body, 1, $fw-semibold);

    &--press {
      opacity: 0.85;
    }

    &--primary {
      background: $gradient-brand;
      color: $color-text-inverse;
    }

    &--secondary {
      background: $color-surface;
      border: $border-width solid $color-divider;
      color: $color-brand-primary;
    }

    /* 待对方处理 / 已拒绝 → 禁用态（原型 .is-disabled） */
    &--disabled {
      color: $color-text-tertiary;
      border-color: $color-divider;
      background: $color-bg-subtle;
    }
  }

  &__btn-icon {
    display: inline-flex;
  }

  /* 收藏：紧凑前导动作 */
  &__fav {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(56);
    height: rpx(48);
    border-radius: $radius-md;
    border: $border-width solid $color-divider;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }

  &__fav-icon {
    display: inline-flex;
    color: $color-text-tertiary;

    &.is-on {
      color: $color-brand-primary;
    }
  }
}

/* 交换名片申请弹窗内容（Modal 默认插槽） */
.ac-dialog {
  &__desc {
    display: block;
    margin-bottom: $space-3;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-secondary);
  }

  &__textarea {
    width: 100%;
    box-sizing: border-box;
    min-height: rpx(96);
    padding: $space-3;
    border-radius: $radius-md;
    border: $border-width solid $color-divider;
    background: $color-bg-subtle;
    @include text($fs-body, 1.6, $fw-regular, $color-text-title);
  }
}
</style>
