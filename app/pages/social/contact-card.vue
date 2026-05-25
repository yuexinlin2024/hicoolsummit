<!--
  HICOOL 2026 · 联系人名片页 / 商务连接（US-052）

  原型基线：E:\AI\summit_html_codex\contact-card.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏「联系人名片」+ 返回（AppNavBar brand；原型右上『更多/圆圈』为无功能装饰图标，
    沿用同域 US-051 既有约定不渲染）；原型底部 4 项假底栏（非 tab 页）不渲染。
  - 头部：头像 / 姓名 / 职务 · 公司 / 身份标签；
  - 名片说明条（数据驱动自「是否公开邮箱」，原型 demo 静态文案无对应字段→按 US-051 hintText 口径派生 i18n）；
  - 个人简介 + 联系信息卡（公司 / 邮箱，邮箱缺失显「未公开」）；关注方向标签；已报名活动（议程卡）。
  - 底部操作：收藏 + 留言 + 发邮件。
      ⚠【AC 与原型的有意调和】PRD §US-APP-902 / 本 story AC#2 明列「底部收藏-发邮件-留言」三项，
      但原型 .bottom-action-bar 仅含 留言(主)+发邮件(次) 两枚；同域 US-051 已确立原型右上装饰图标不渲染。
      故收藏(收藏属业务功能·契约 AudienceCard.favorited + toggleFavorite 存在)以【紧凑前导动作】并入底栏，
      保留原型 留言(主·渐变) + 发邮件(次) 两枚主按钮的视觉——布局沿用原型、业务功能以 AC/PRD 为准。
  - 登录态门控（AC#3 / §3.8.7）：未登录→提示先登录；对方关闭名片(private/disabled)→不可查看。
  - 留言 → 交流意向 chat-detail（US-054）；目标页未建则优雅降级为「敬请期待」轻提示，不阻塞主链路。

  状态顺序：加载骨架 / 未登录(请先登录) / 接口失败可重试 / 不可查看(对方关闭) / 正常。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useContactCard } from '@/composables/useContactCard'
import { toggleFavorite } from '@/services/social'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { IdentityTagCode, Lang, LangText } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, card, tags, needLogin, blocked, start, load, setFavorited } =
  useContactCard()

const userId = ref('')

// 身份编码 → 双语 label（header 身份标签取值；§5.1.2 字典）。
const tagLabelMap = computed(() => {
  const map: Partial<Record<IdentityTagCode, LangText>> = {}
  for (const tag of tags.value) map[tag.code] = tag.label
  return map
})

/** header 身份标签（identityTags → 字典 label）。 */
const headerTags = computed<string[]>(() => {
  const c = card.value
  if (!c) return []
  return c.identityTags
    .map((code) => {
      const label = tagLabelMap.value[code]
      return label ? pickText(label, lang.value) : ''
    })
    .filter(Boolean)
})

/** 职务 · 公司（原型 .profile-position）。 */
const positionText = computed(() => {
  const c = card.value
  if (!c) return ''
  return [pickText(c.title, lang.value), pickText(c.company, lang.value)].filter(Boolean).join(' · ')
})

const companyText = computed(() => (card.value ? pickText(card.value.company, lang.value) : ''))
const email = computed(() => card.value?.contact?.email || '')
const emailText = computed(() => email.value || t('contactCard.emailUndisclosed'))
const bioText = computed(() =>
  card.value?.bio ? pickText(card.value.bio, lang.value) : '',
)
const interests = computed<LangText[]>(() => card.value?.interests ?? [])
const agendaRefs = computed(() => card.value?.agendaRefs ?? [])

/** 名片说明条：公开邮箱与否派生不同文案（原型 demo 静态，本模型按可联系性派生）。 */
const noteText = computed(() =>
  email.value ? t('contactCard.noteEmail') : t('contactCard.noteNoEmail'),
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

/** 留言 → 交流意向 chat-detail（US-054 未建则降级提示）。 */
function goMessage(): void {
  if (!card.value) return
  navigateToLink(`/pages/social/chat-detail?targetUserId=${card.value.userId}`, t('social.comingSoon'))
}

/** 发邮件：无邮箱→提示「暂未公开邮箱」；H5 走 mailto，其余端复制邮箱降级（同 §3.8 端能力降级口径）。 */
function onEmail(): void {
  if (!email.value) {
    showToast(t('contactCard.emailUndisclosedToast'))
    return
  }
  // #ifdef H5
  window.location.href = `mailto:${email.value}`
  // #endif
  // #ifndef H5
  uni.setClipboardData({
    data: email.value,
    success: () => showToast(t('contactCard.emailCopied')),
    fail: () => showToast(t('common.networkError')),
  })
  // #endif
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
  userId.value = query?.userId || ''
  start(userId.value)
})
</script>

<template>
  <view class="cc">
    <AppNavBar :title="t('contactCard.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="cc__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 未登录：提示先登录（AC#3） -->
    <EmptyState
      v-else-if="needLogin"
      icon="🔒"
      :text="t('contactCard.loginRequired')"
      :action-text="t('contactCard.loginCta')"
      @action="goLogin"
    />

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('contactCard.loadError')"
      :retry-text="t('common.retry')"
      @retry="reload"
    />

    <!-- 不可查看：对方关闭名片 / 无数据（AC#3） -->
    <EmptyState
      v-else-if="!card || blocked"
      :text="t('contactCard.unavailable')"
      :desc="t('contactCard.unavailableDesc')"
    />

    <!-- 正常 -->
    <template v-else>
      <view class="cc__body">
        <!-- 头部 -->
        <view class="cc__header">
          <view class="cc__avatar">
            <Avatar :src="card.avatar" :name="card.name" :size="72" />
          </view>
          <text class="cc__name">{{ card.name }}</text>
          <text v-if="positionText" class="cc__position">{{ positionText }}</text>
          <view v-if="headerTags.length" class="cc__tags">
            <text v-for="(tg, i) in headerTags" :key="i" class="cc__tag">{{ tg }}</text>
          </view>
        </view>

        <!-- 名片说明条 -->
        <view class="cc__note">{{ noteText }}</view>

        <view class="cc__divider" />

        <!-- 个人简介 + 联系信息 -->
        <view class="cc__section">
          <text class="cc__section-title">{{ t('contactCard.sectionBio') }}</text>
          <text v-if="bioText" class="cc__bio">{{ bioText }}</text>

          <view class="cc__info">
            <text class="cc__info-title">{{ t('contactCard.contactInfo') }}</text>
            <view class="cc__info-grid">
              <view class="cc__info-item">
                <text class="cc__info-label">{{ t('contactCard.labelCompany') }}</text>
                <text class="cc__info-value">{{ companyText }}</text>
              </view>
              <view class="cc__info-item">
                <text class="cc__info-label">{{ t('contactCard.labelEmail') }}</text>
                <text class="cc__info-value" :class="{ 'is-muted': !email }">{{ emailText }}</text>
              </view>
            </view>
          </view>
        </view>

        <!-- 关注方向 -->
        <template v-if="interests.length">
          <view class="cc__divider" />
          <view class="cc__section">
            <text class="cc__section-title">{{ t('contactCard.sectionInterests') }}</text>
            <view class="cc__interests">
              <text v-for="(it, i) in interests" :key="i" class="cc__interest">{{
                pickText(it, lang)
              }}</text>
            </view>
          </view>
        </template>

        <!-- 已报名活动 -->
        <template v-if="agendaRefs.length">
          <view class="cc__divider" />
          <view class="cc__section">
            <text class="cc__section-title">{{ t('contactCard.sectionAgenda') }}</text>
            <view class="cc__agenda-list">
              <view v-for="(a, i) in agendaRefs" :key="i" class="cc__agenda">
                <view class="cc__agenda-top">
                  <text class="cc__agenda-name">{{ pickText(a.agendaTitle, lang) }}</text>
                  <text v-if="a.time" class="cc__agenda-time">{{ a.time }}</text>
                </view>
                <text v-if="a.meta" class="cc__agenda-meta">{{ pickText(a.meta, lang) }}</text>
              </view>
            </view>
          </view>
        </template>
      </view>

      <!-- 底部操作栏：收藏 + 留言(主) + 发邮件(次) -->
      <view class="cc__actions">
        <view
          class="cc__fav"
          hover-class="cc__fav--press"
          :hover-stay-time="80"
          @tap="toggleFav"
        >
          <text class="cc__fav-icon" :class="{ 'is-on': card.favorited }">
            <Icon :name="card.favorited ? 'starFilled' : 'star'" :size="11" />
          </text>
          <text class="cc__fav-text">{{
            card.favorited ? t('social.favorited') : t('social.favorite')
          }}</text>
        </view>
        <view
          class="cc__btn cc__btn--primary"
          hover-class="cc__btn--press"
          :hover-stay-time="80"
          @tap="goMessage"
        >
          <text class="cc__btn-icon"><Icon name="message" :size="9" /></text>
          <text>{{ t('social.message') }}</text>
        </view>
        <view
          class="cc__btn cc__btn--secondary"
          hover-class="cc__btn--press"
          :hover-stay-time="80"
          @tap="onEmail"
        >
          <text class="cc__btn-icon"><Icon name="mail" :size="9" /></text>
          <text>{{ t('contactCard.btnEmail') }}</text>
        </view>
      </view>

      <Toast v-model:visible="toast.show" :message="toast.msg" />
    </template>
  </view>
</template>

<style lang="scss" scoped>
.cc {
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

  /* 联系信息卡 */
  &__info {
    margin-top: $space-3;
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-bg-subtle;
    border: $border-width solid $color-divider;
  }

  &__info-title {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-caption, 1.5, $fw-bold, $color-text-title);
  }

  &__info-grid {
    display: flex;
    flex-direction: column;
    gap: $space-2;
  }

  &__info-label {
    display: block;
    margin-bottom: rpx(3);
    @include text($fs-caption, 1.4, $fw-medium, $color-text-tertiary);
  }

  &__info-value {
    display: block;
    @include text($fs-body, 1.6, $fw-regular, $color-text-title);
    word-break: break-all;

    &.is-muted {
      color: $color-text-tertiary;
    }
  }

  /* 关注方向 */
  &__interests {
    display: flex;
    flex-wrap: wrap;
    gap: $space-2;
  }

  &__interest {
    padding: rpx(6) $space-3;
    border-radius: $radius-pill;
    background: rgba($color-brand-primary, 0.06);
    @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
  }

  /* 已报名活动 */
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

  /* 收藏：紧凑前导动作 */
  &__fav {
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: rpx(2);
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

  &__fav-text {
    @include text($fs-caption, 1, $fw-medium, $color-text-secondary);
  }

  /* 留言(主) / 发邮件(次) */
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
  }

  &__btn-icon {
    display: inline-flex;
  }
}
</style>
