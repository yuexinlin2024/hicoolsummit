<!--
  HICOOL 2026 · 峰会观众列表页 / 商务连接（US-051）

  原型基线：E:\AI\summit_html_codex\audience-list.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏「商务连接」+ 返回（AppNavBar brand；原型右上『更多/圆圈』为无功能装饰图标，按既有约定不渲染）；
  - 搜索：公司/职务/姓名/关键词，跨 zh+en 客户端过滤（原型搜索框无 JS 行为，本期补真实搜索·业务行为看 PRD）；
  - 身份分类筛选：读【后台身份字典】getIdentityTags（§5.1.2 归一 8 项，不含与角色同名的『嘉宾』），全部 + 各身份单选；
  - 卡片：头像 / 姓名 + 身份标签 / 职务·公司 / 简介摘要 / 收藏 + 留言；
  - 仅展示已报名注册 + 已填姓名 + 允许对外展示名片者；按 card_visibility_scope 过滤：
      『仅报名可见』(signed_only) 仅对已登录峰会注册用户进入列表（§3.8.7，未登录隐藏）；private/disabled 不展示；
  - 点卡进名片：普通联系人 → contact-card（US-052），嘉宾 → audience-card（US-053）；
  - 留言 → 交流意向 chat-detail（US-054）。以上目标页未建则优雅降级为「敬请期待」轻提示，不阻塞主链路。

  三态：加载骨架 / 接口失败可重试 / 全量空态；身份+关键词过滤后为空显示列表内空态。
-->
<script setup lang="ts">
import { computed, nextTick, reactive } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useAudienceList, ALL_TAG } from '@/composables/useAudienceList'
import { toggleFavorite } from '@/services/social'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { AudienceCard, IdentityTagCode, Lang, LangText } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, tags, keyword, activeTag, filteredCards, isEmptyAll, load, setFavorited } =
  useAudienceList()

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

// 身份筛选 chips：全部 + 后台字典各身份（匹配 FilterChips 的 ChipOption{label,value}）。
const chipOptions = computed(() => [
  { label: t('social.filterAll'), value: ALL_TAG },
  ...tags.value.map((tag) => ({ label: pickText(tag.label, lang.value), value: tag.code })),
])

// 身份编码 → 多语言标签（卡片身份徽标取值）。
const tagLabelMap = computed(() => {
  const map: Partial<Record<IdentityTagCode, LangText>> = {}
  for (const tag of tags.value) map[tag.code] = tag.label
  return map
})

/** 卡片身份徽标文案：嘉宾态显示角色名「嘉宾」，否则取首个身份标签。 */
function badgeText(card: AudienceCard): string {
  if (card.isGuest) return t('social.guestBadge')
  const code = card.identityTags[0]
  const label = code ? tagLabelMap.value[code] : undefined
  return label ? pickText(label, lang.value) : ''
}

/** 卡片身份徽标语义色。 */
function badgeType(card: AudienceCard): StatusType {
  if (card.isGuest) return 'brand'
  const code = card.identityTags[0]
  return code ? IDENTITY_TAG_TYPE[code] : 'default'
}

/** 职务 / 公司（原型 card-position：『职务 / 公司』）。 */
function positionText(card: AudienceCard): string {
  return [pickText(card.title, lang.value), pickText(card.company, lang.value)]
    .filter(Boolean)
    .join(' / ')
}

/** 底部状态提示（数据驱动自 isGuest + 可见范围；原型其余提示文案为 demo 静态，本模型无对应字段）。 */
function hintText(card: AudienceCard): string {
  return card.isGuest && card.visibilityScope === 'public'
    ? t('social.guestCardPublic')
    : t('social.canConnect')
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

/** 点卡进名片：嘉宾 → audience-card；普通联系人 → contact-card（未建则降级提示）。 */
function goCard(card: AudienceCard): void {
  const page = card.isGuest ? 'audience-card' : 'contact-card'
  navigateToLink(`/pages/social/${page}?userId=${card.userId}`, t('social.comingSoon'))
}

/** 留言 → 交流意向 chat-detail（US-054 未建则降级提示）。 */
function goMessage(card: AudienceCard): void {
  navigateToLink(`/pages/social/chat-detail?targetUserId=${card.userId}`, t('social.comingSoon'))
}

/** 收藏 / 取消收藏（乐观更新，失败回滚）。 */
async function toggleFav(card: AudienceCard): Promise<void> {
  const next = !card.favorited
  setFavorited(card.userId, next)
  try {
    const res = await toggleFavorite(card.userId, next)
    if (res.favorited !== next) setFavorited(card.userId, res.favorited)
    showToast(next ? t('social.favoriteAdded') : t('social.favoriteRemoved'))
  } catch (e) {
    setFavorited(card.userId, !next)
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

onLoad(() => {
  load()
})
</script>

<template>
  <view class="aud">
    <AppNavBar :title="t('social.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="aud__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('social.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 全量空态 -->
    <EmptyState v-else-if="isEmptyAll" :text="t('social.empty')" />

    <!-- 正常 -->
    <template v-else>
      <!-- 搜索 -->
      <view class="aud__search-bar">
        <view class="aud__search">
          <text class="aud__search-icon"><Icon name="search" :size="8" /></text>
          <input
            v-model="keyword"
            class="aud__search-input"
            type="text"
            :placeholder="t('social.searchPlaceholder')"
            placeholder-class="aud__search-ph"
            confirm-type="search"
          />
        </view>
      </view>

      <!-- 身份分类筛选 -->
      <view class="aud__tabs">
        <FilterChips v-model="activeTag" :options="chipOptions" />
      </view>

      <!-- 卡片列表 -->
      <view class="aud__list">
        <EmptyState v-if="!filteredCards.length" :text="t('social.noMatch')" />

        <view
          v-for="card in filteredCards"
          :key="card.userId"
          class="aud-card"
          hover-class="aud-card--press"
          :hover-stay-time="80"
          @tap="goCard(card)"
        >
          <view class="aud-card__top">
            <view class="aud-card__main">
              <Avatar :src="card.avatar" :name="card.name" :size="22" />
              <view class="aud-card__info">
                <view class="aud-card__name-row">
                  <text class="aud-card__name">{{ card.name }}</text>
                  <StatusTag :type="badgeType(card)" :text="badgeText(card)" />
                </view>
                <text class="aud-card__position">{{ positionText(card) }}</text>
              </view>
              <text class="aud-card__arrow"><Icon name="arrowRight" :size="8" /></text>
            </view>
            <text v-if="card.bio" class="aud-card__bio">{{ pickText(card.bio, lang) }}</text>
          </view>

          <view class="aud-card__footer">
            <text class="aud-card__hint">{{ hintText(card) }}</text>
            <view class="aud-card__actions">
              <view
                class="aud-card__action"
                hover-class="aud-card__action--press"
                :hover-stay-time="80"
                @tap.stop="toggleFav(card)"
              >
                <text class="aud-card__action-icon" :class="{ 'is-on': card.favorited }">
                  <Icon :name="card.favorited ? 'starFilled' : 'star'" :size="7" />
                </text>
                <text class="aud-card__action-text">{{
                  card.favorited ? t('social.favorited') : t('social.favorite')
                }}</text>
              </view>
              <view
                class="aud-card__action"
                hover-class="aud-card__action--press"
                :hover-stay-time="80"
                @tap.stop="goMessage(card)"
              >
                <text class="aud-card__action-icon"><Icon name="mail" :size="7" /></text>
                <text class="aud-card__action-text">{{ t('social.message') }}</text>
              </view>
            </view>
          </view>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.aud {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-4});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 搜索行（原型 .search-bar，白底） */
  &__search-bar {
    padding: $space-3 $space-4;
    background: $color-surface;
  }

  &__search {
    display: flex;
    align-items: center;
    gap: $space-2;
    height: rpx(72);
    padding: 0 $space-3;
    border-radius: $radius-md;
    background: $color-bg-page;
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

  /* 身份分类筛选（原型 .category-tabs，白底 + 底部发丝线） */
  &__tabs {
    padding: $space-2 $space-4 $space-3;
    background: $color-surface;
    border-bottom: $border-width solid $color-bg-subtle;
  }

  &__list {
    padding: $space-3 $space-4 0;
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }
}

/* ───────────── 观众卡片 ───────────── */
.aud-card {
  @include card;
  overflow: hidden;
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.99);
  }

  &__top {
    padding: $space-4 $space-4 0;
  }

  &__main {
    display: flex;
    align-items: center;
  }

  &__info {
    flex: 1;
    min-width: 0;
    margin-left: $space-3;
  }

  &__name-row {
    display: flex;
    align-items: center;
    gap: $space-2;
  }

  &__name {
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
    @include ellipsis;
    flex-shrink: 1;
    min-width: 0;
  }

  &__position {
    display: block;
    margin-top: rpx(6);
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
    @include ellipsis;
  }

  &__arrow {
    flex-shrink: 0;
    margin-left: $space-2;
    display: inline-flex;
    color: $color-divider;
  }

  &__bio {
    display: block;
    margin-top: $space-3;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
  }

  /* 底部：状态提示 + 收藏/留言 */
  &__footer {
    margin-top: $space-3;
    padding: $space-3 $space-4;
    border-top: $border-width solid $color-bg-subtle;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
  }

  &__hint {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
    @include ellipsis;
    flex: 1;
    min-width: 0;
  }

  &__actions {
    flex-shrink: 0;
    display: flex;
    gap: $space-2;
  }

  &__action {
    display: flex;
    align-items: center;
    gap: $space-1;
    padding: rpx(8) $space-3;
    border-radius: $radius-sm;
    border: $border-width solid $color-divider;
    background: $color-surface;
    transition: opacity $motion-fast $ease-standard;
    @include text($fs-caption, 1, $fw-medium, $color-text-secondary);

    &--press {
      opacity: 0.7;
    }
  }

  &__action-icon {
    display: inline-flex;
    color: $color-text-tertiary;

    /* 已收藏：品牌强调色高亮 */
    &.is-on {
      color: $color-brand-primary;
    }
  }

  &__action-text {
    color: inherit;
  }
}
</style>
