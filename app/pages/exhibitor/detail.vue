<!--
  HICOOL 2026 · 展商详情页（US-061）

  原型基线：E:\AI\summit_html_codex\exhibitor-detail.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「详情」（非 tab 页，自展商列表/活动 navigateTo 进入，保留返回箭头；
    原型右上『三点菜单』为无功能装饰图标，按既有约定不渲染）；原型底部 4 项假底栏（非 tab 页）不渲染。
  - 头部卡：Logo（无图回退首字）+ 名称 + 分类标签 + 位置行（所在展馆：X  展位号：Y，无则隐藏）。
  - 双 Tab（展商信息 / 现场活动）：
      · 展商信息：企业视频（封面/占位 + 播放）→ 企业简介（默认 3 行折叠 + 展开/收起）→ 官网 →
        联系信息（二维码网格）→ 联系方式（联系人/电话/所在展馆/展位号）；各区块【有值才展示、无值隐藏】。
      · 现场活动：现场活动预览卡（封面/占位 + 已开启/已关闭状态 + 标题 + 简介 + 时间地点 + 现场图片 + 更多）；
        【无现场活动则隐藏「现场活动」Tab】（AC#2）。
  - 底部操作栏：收藏（乐观更新 + 轻提示）+ 发邮件（未配邮箱提示「展商暂未设置邮箱」）+ 留言（主，进交流意向）。
  - 可访问性门控（AC#3）：仅【审核通过 + 发布开启】可访问；否则渲染「不可访问」态（见 useExhibitorDetail.blocked）。

  状态顺序：加载骨架 / 接口失败可重试 / 不可访问（未审核或未发布）/ 正常 —— 详情为单对象无「全量空」。
  视频播放 / 官网跳转 / 发邮件属端能力：H5 直开/复制，其余端优雅降级（同 §3.8 端能力降级口径，不阻塞主链路）。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useExhibitorDetail } from '@/composables/useExhibitorDetail'
import { toggleExhibitorFollow } from '@/services/exhibitor'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatTabDay } from '@/utils/scheduleDate'
import { categoryLabel } from '@/data/exhibitor'
import type { ExhibitorActivity, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, detail, blocked, hasActivities, load, setFollowed } =
  useExhibitorDetail()

const exhibitorId = ref('')
/** 双 Tab：展商信息 / 现场活动。 */
const activeTab = ref<'info' | 'activity'>('info')
/** 企业简介折叠态（纯 UI）。 */
const introExpanded = ref(false)

/** 简介超过该字数才显示展开/收起（短简介不显示无用 toggle，对齐原型 INTRO_COLLAPSE_LENGTH 行为）。 */
const INTRO_TOGGLE_THRESHOLD = 54

const categoryText = computed(() =>
  detail.value ? pickText(categoryLabel(detail.value.category), lang.value) : '',
)

/** 头部位置行：所在展馆：X  展位号：Y（缺省项跳过；皆无则整行隐藏）。 */
const locationText = computed(() => {
  const d = detail.value
  if (!d) return ''
  const parts: string[] = []
  const venue = d.venueName ? pickText(d.venueName, lang.value) : ''
  if (venue) parts.push(t('exhibitorDetail.locationHall', { venue }))
  if (d.boothNo) parts.push(t('exhibitorDetail.locationBooth', { booth: d.boothNo }))
  return parts.join('  ')
})

const introText = computed(() =>
  detail.value?.intro ? pickText(detail.value.intro, lang.value) : '',
)
const introNeedsToggle = computed(() => introText.value.length > INTRO_TOGGLE_THRESHOLD)

const websiteUrl = computed(() => detail.value?.website ?? '')
/** 官网展示文案：去除协议前缀（1:1 原型 replace(/^https?:\/\//,'')）。 */
const websiteDisplay = computed(() => websiteUrl.value.replace(/^https?:\/\//, ''))

const qrs = computed(() => detail.value?.qrs ?? [])

const email = computed(() => detail.value?.email ?? '')
const hasVideo = computed(() => !!(detail.value?.video || detail.value?.videoCover))
const videoCover = computed(() => detail.value?.videoCover ?? '')

/** 联系方式行（联系人/电话/所在展馆/展位号；有值才展示，电话高亮）。 */
interface ContactRow {
  key: string
  value: string
  tel: boolean
}
const contactRows = computed<ContactRow[]>(() => {
  const d = detail.value
  if (!d) return []
  const rows: ContactRow[] = []
  if (d.contactName) rows.push({ key: t('exhibitorDetail.contactName'), value: pickText(d.contactName, lang.value), tel: false })
  if (d.contactPhone) rows.push({ key: t('exhibitorDetail.contactPhone'), value: d.contactPhone, tel: true })
  const venue = d.venueName ? pickText(d.venueName, lang.value) : ''
  if (venue) rows.push({ key: t('exhibitorDetail.contactHall'), value: venue, tel: false })
  if (d.boothNo) rows.push({ key: t('exhibitorDetail.contactBooth'), value: d.boothNo, tel: false })
  return rows
})

const activities = computed<ExhibitorActivity[]>(() => detail.value?.activities ?? [])

/** 现场活动卡时间地点：8月18日 14:00 - 15:00。 */
function actTimeText(a: ExhibitorActivity): string {
  const [date, start] = a.startTime.split(' ')
  const end = a.endTime.split(' ')[1] ?? ''
  const day = formatTabDay(date ?? '', lang.value)
  const range = end ? `${start ?? ''} - ${end}` : (start ?? '')
  return `${day} ${range}`.trim()
}
/** 现场活动状态：open → 已开启（亮），其余（closed）→ 已关闭（灰）。 */
function actIsOn(a: ExhibitorActivity): boolean {
  return a.status === 'open'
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

function reload(): void {
  load(exhibitorId.value)
}

/** 播放企业视频：无视频→提示；H5 直开新窗，其余端优雅降级。 */
function playVideo(): void {
  const url = detail.value?.video
  if (!url) {
    showToast(t('exhibitorDetail.videoUnset'))
    return
  }
  // #ifdef H5
  window.open(url, '_blank')
  // #endif
  // #ifndef H5
  showToast(t('exhibitor.comingSoon'))
  // #endif
}

/** 打开官网：H5 直开新窗，其余端复制链接降级。 */
function openWebsite(): void {
  const url = websiteUrl.value
  if (!url) return
  // #ifdef H5
  window.open(url, '_blank')
  // #endif
  // #ifndef H5
  uni.setClipboardData({
    data: url,
    success: () => showToast(t('exhibitorDetail.emailCopied')),
    fail: () => showToast(t('common.networkError')),
  })
  // #endif
}

/** 发邮件：无邮箱→提示「展商暂未设置邮箱」；H5 走 mailto，其余端复制邮箱降级。 */
function onEmail(): void {
  if (!email.value) {
    showToast(t('exhibitorDetail.emailUnset'))
    return
  }
  // #ifdef H5
  window.location.href = `mailto:${email.value}`
  // #endif
  // #ifndef H5
  uni.setClipboardData({
    data: email.value,
    success: () => showToast(t('exhibitorDetail.emailCopied')),
    fail: () => showToast(t('common.networkError')),
  })
  // #endif
}

/** 留言 → 交流意向 chat-detail（US-054；未建则优雅降级）。 */
function goMessage(): void {
  if (!detail.value) return
  navigateToLink(`/pages/social/chat-detail?exhibitorId=${detail.value.id}`, t('exhibitor.comingSoon'))
}

/** 查看更多现场活动 → 展商频道（tab 页，navigateToLink 自动降级 switchTab）。 */
function goActivityList(): void {
  navigateToLink('/pages/exhibitor/exhibitor', t('exhibitor.comingSoon'))
}

/** 展位导航：地图导航属第三方/端能力（US-013 适配层），本期点击降级提示，不阻塞主链路。 */
function goNav(): void {
  showToast(t('exhibitor.comingSoon'))
}

/** 收藏 / 取消收藏（乐观更新，失败回滚）。 */
async function toggleFav(): Promise<void> {
  const d = detail.value
  if (!d) return
  const next = !d.isFollowed
  setFollowed(next)
  try {
    const res = await toggleExhibitorFollow(d.id, next)
    if (res.followed !== next) setFollowed(res.followed)
    showToast(next ? t('exhibitorDetail.favoriteAdded') : t('exhibitorDetail.favoriteRemoved'))
  } catch (e) {
    setFollowed(!next)
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

onLoad((query) => {
  exhibitorId.value = query?.id || ''
  load(exhibitorId.value)
})
</script>

<template>
  <view class="exd">
    <AppNavBar :title="t('exhibitorDetail.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="exd__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('exhibitorDetail.loadError')"
      :retry-text="t('common.retry')"
      @retry="reload"
    />

    <!-- 不可访问：未审核 / 未发布（AC#3） -->
    <EmptyState
      v-else-if="!detail || blocked"
      :text="t('exhibitorDetail.unavailable')"
      :desc="t('exhibitorDetail.unavailableDesc')"
    />

    <!-- 正常 -->
    <template v-else>
      <view class="exd__body">
        <!-- 头部卡 -->
        <view class="hero">
          <view class="hero__main">
            <view class="hero__logo">
              <AppImage
                v-if="detail.logo"
                class="hero__logo-img"
                :src="detail.logo"
                ratio="1/1"
                mode="aspectFill"
                radius="lg"
              />
              <text v-else class="hero__logo-fallback">{{ pickText(detail.name, lang).slice(0, 2) }}</text>
            </view>
            <view class="hero__info">
              <text class="hero__name">{{ pickText(detail.name, lang) }}</text>
              <view class="hero__meta">
                <text class="hero__tag">{{ categoryText }}</text>
              </view>
            </view>
          </view>
          <view v-if="locationText" class="hero__location">
            <text class="hero__location-icon"><Icon name="location" :size="7" /></text>
            <text class="hero__location-text">{{ locationText }}</text>
            <text
              class="hero__location-nav"
              hover-class="hero__location-nav--press"
              :hover-stay-time="80"
              @tap="goNav"
              >{{ t('exhibitor.nav') }}↗</text
            >
          </view>
        </view>

        <!-- 详情卡：双 Tab -->
        <view class="detail-card">
          <view class="ptabs">
            <view
              class="ptabs__tab"
              :class="{ 'is-active': activeTab === 'info' }"
              hover-class="ptabs__tab--press"
              :hover-stay-time="80"
              @tap="activeTab = 'info'"
            >
              <text class="ptabs__label">{{ t('exhibitorDetail.tabInfo') }}</text>
            </view>
            <view
              v-if="hasActivities"
              class="ptabs__tab"
              :class="{ 'is-active': activeTab === 'activity' }"
              hover-class="ptabs__tab--press"
              :hover-stay-time="80"
              @tap="activeTab = 'activity'"
            >
              <text class="ptabs__label">{{ t('exhibitorDetail.tabActivity') }}</text>
            </view>
          </view>

          <!-- ───────── 展商信息面板 ───────── -->
          <view v-show="activeTab === 'info'" class="panel">
            <!-- 企业视频 -->
            <view v-if="hasVideo" class="section">
              <view
                class="video"
                hover-class="video--press"
                :hover-stay-time="80"
                @tap="playVideo"
              >
                <AppImage
                  v-if="videoCover"
                  class="video__cover"
                  :src="videoCover"
                  ratio="16/9"
                  mode="aspectFill"
                  radius="none"
                />
                <view v-else class="video__fallback">
                  <text class="video__fallback-text">{{ t('exhibitorDetail.videoFallback') }}</text>
                </view>
                <view class="video__play">
                  <Icon name="play" :size="26" />
                </view>
              </view>
              <text class="video__caption">{{ t('exhibitorDetail.videoCaption') }}</text>
            </view>

            <!-- 企业简介 -->
            <view v-if="introText" class="section">
              <text class="section__title">{{ t('exhibitorDetail.sectionIntro') }}</text>
              <text class="intro__text" :class="{ 'is-expanded': introExpanded }">{{ introText }}</text>
              <view
                v-if="introNeedsToggle"
                class="intro__toggle"
                hover-class="intro__toggle--press"
                :hover-stay-time="80"
                @tap="introExpanded = !introExpanded"
              >
                <text class="intro__toggle-text">{{
                  introExpanded ? t('exhibitorDetail.collapse') : t('exhibitorDetail.expand')
                }}</text>
              </view>
            </view>

            <!-- 官网 -->
            <view v-if="websiteUrl" class="section">
              <text class="section__title">{{ t('exhibitorDetail.sectionWebsite') }}</text>
              <text
                class="website"
                hover-class="website--press"
                :hover-stay-time="80"
                @tap="openWebsite"
                >{{ websiteDisplay }}</text
              >
            </view>

            <!-- 联系信息（二维码网格） -->
            <view v-if="qrs.length" class="section">
              <text class="section__title">{{ t('exhibitorDetail.sectionQr') }}</text>
              <view class="qr-grid">
                <view v-for="(q, i) in qrs" :key="i" class="qr-item">
                  <view class="qr-item__preview">
                    <AppImage
                      v-if="q.image"
                      class="qr-item__img"
                      :src="q.image"
                      ratio="1/1"
                      mode="aspectFill"
                      radius="sm"
                    />
                    <QrCode v-else :content="`${pickText(q.label, 'zh')}-${detail.id}`" :size="120" />
                  </view>
                  <text class="qr-item__label">{{ pickText(q.label, lang) }}</text>
                </view>
              </view>
            </view>

            <!-- 联系方式 -->
            <view v-if="contactRows.length" class="section">
              <text class="section__title">{{ t('exhibitorDetail.sectionContact') }}</text>
              <view class="contact-list">
                <view v-for="(row, i) in contactRows" :key="i" class="contact-row">
                  <text class="contact-row__key">{{ row.key }}</text>
                  <text class="contact-row__val" :class="{ 'is-tel': row.tel }">{{ row.value }}</text>
                </view>
              </view>
            </view>
          </view>

          <!-- ───────── 现场活动面板 ───────── -->
          <view v-show="activeTab === 'activity'" class="panel">
            <view class="act-list">
              <view
                v-for="act in activities"
                :key="act.id"
                class="act-card"
                hover-class="act-card--press"
                :hover-stay-time="80"
                @tap="goActivityList"
              >
                <view class="act-card__cover">
                  <AppImage
                    v-if="act.cover"
                    class="act-card__cover-img"
                    :src="act.cover"
                    ratio=""
                    mode="aspectFill"
                    radius="none"
                  />
                  <text
                    class="act-card__status"
                    :class="actIsOn(act) ? 'is-on' : 'is-off'"
                    >{{ actIsOn(act) ? t('exhibitorDetail.activityOn') : t('exhibitorDetail.activityOff') }}</text
                  >
                </view>
                <view class="act-card__body">
                  <text class="act-card__title">{{ pickText(act.title, lang) }}</text>
                  <text v-if="act.summary" class="act-card__desc">{{ pickText(act.summary, lang) }}</text>
                  <view class="act-card__meta">
                    <view class="act-card__meta-item">
                      <text class="act-card__meta-icon"><Icon name="calendar" :size="6" /></text>
                      <text class="act-card__meta-text">{{ actTimeText(act) }}</text>
                    </view>
                    <view class="act-card__meta-item">
                      <text class="act-card__meta-icon"><Icon name="location" :size="6" /></text>
                      <text class="act-card__meta-text">{{ pickText(act.location, lang) }}</text>
                    </view>
                  </view>
                  <view v-if="act.images && act.images.length" class="act-card__gallery">
                    <view
                      v-for="(img, gi) in act.images.slice(0, 3)"
                      :key="gi"
                      class="act-card__gallery-item"
                    >
                      <AppImage :src="img" ratio="1/1" mode="aspectFill" radius="sm" />
                    </view>
                  </view>
                  <text class="act-card__more">{{ t('exhibitorDetail.activityMore') }}</text>
                </view>
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- 底部操作栏：收藏 + 发邮件 + 留言(主) -->
      <view class="exd__actions">
        <view
          class="exd__side"
          :class="{ 'is-on': detail.isFollowed }"
          hover-class="exd__side--press"
          :hover-stay-time="80"
          @tap="toggleFav"
        >
          <text class="exd__side-icon">
            <Icon :name="detail.isFollowed ? 'starFilled' : 'star'" :size="9" />
          </text>
          <text class="exd__side-text">{{
            detail.isFollowed ? t('exhibitorDetail.favorited') : t('exhibitorDetail.favorite')
          }}</text>
        </view>
        <view
          class="exd__side"
          hover-class="exd__side--press"
          :hover-stay-time="80"
          @tap="onEmail"
        >
          <text class="exd__side-icon"><Icon name="mail" :size="9" /></text>
          <text class="exd__side-text">{{ t('exhibitorDetail.email') }}</text>
        </view>
        <view
          class="exd__contact"
          hover-class="exd__contact--press"
          :hover-stay-time="80"
          @tap="goMessage"
        >
          <text>{{ t('exhibitorDetail.message') }}</text>
        </view>
      </view>

      <Toast v-model:visible="toast.show" :message="toast.msg" />
    </template>
  </view>
</template>

<style lang="scss" scoped>
.exd {
  min-height: 100vh;
  background: $color-bg-page;

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 正文留底部操作栏 + 安全区 */
  &__body {
    padding: $page-padding;
    padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(72)} + #{$space-6});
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

  /* 收藏 / 发邮件：紧凑次按钮 */
  &__side {
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: rpx(2);
    min-width: rpx(96);
    height: rpx(48);
    padding: 0 $space-2;
    border-radius: $radius-md;
    border: $border-width solid $color-divider;
    background: $color-surface;
    transition: opacity $motion-fast $ease-standard, background $motion-fast $ease-standard;

    &--press {
      opacity: 0.7;
    }

    &.is-on {
      border-color: rgba($color-brand-primary, 0.28);
      background: rgba($color-brand-primary, 0.06);

      .exd__side-icon,
      .exd__side-text {
        color: $color-brand-primary;
      }
    }
  }

  &__side-icon {
    display: inline-flex;
    color: $color-text-tertiary;
  }

  &__side-text {
    @include text($fs-caption, 1, $fw-medium, $color-text-secondary);
  }

  /* 留言（主，渐变） */
  &__contact {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    height: rpx(50);
    border-radius: $radius-pill;
    background: $gradient-brand;
    transition: opacity $motion-fast $ease-standard;
    @include text($fs-body, 1, $fw-semibold, $color-text-inverse);

    &--press {
      opacity: 0.85;
    }
  }
}

/* ───────────── 头部卡 ───────────── */
.hero {
  @include card;
  padding: $space-4;
  margin-bottom: $space-4;

  &__main {
    display: flex;
    align-items: center;
    gap: $space-3;
  }

  &__logo {
    width: rpx(164);
    height: rpx(164);
    flex-shrink: 0;
    border-radius: $radius-lg;
    background: $color-bg-subtle;
    border: $border-width solid $color-divider;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__logo-img {
    width: 100%;
    height: 100%;
  }

  &__logo-fallback {
    @include text($fs-h1, 1, $fw-bold, $color-brand-primary);
  }

  &__info {
    flex: 1;
    min-width: 0;
  }

  &__name {
    display: block;
    @include text($fs-h1, 1.25, $fw-bold, $color-text-title);
    margin-bottom: $space-2;
    word-break: break-word;
  }

  &__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: $space-2;
  }

  &__tag {
    padding: rpx(5) $space-3;
    border-radius: $radius-pill;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }

  &__location {
    display: flex;
    align-items: flex-start;
    gap: $space-1;
    margin-top: $space-3;
    padding-top: $space-3;
    border-top: $border-width solid $color-bg-subtle;
  }

  &__location-icon {
    display: inline-flex;
    flex-shrink: 0;
    margin-top: rpx(2);
    color: $color-brand-primary;
  }

  &__location-text {
    flex: 1;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
    word-break: break-word;
  }

  &__location-nav {
    flex-shrink: 0;
    margin-left: $space-1;
    @include text($fs-caption, 1.5, $fw-semibold, $color-brand-primary);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }
}

/* ───────────── 详情卡 + 双 Tab ───────────── */
.detail-card {
  @include card;
  padding: 0 $space-4;
}

.ptabs {
  display: flex;
  margin: 0 (-$space-4);
  padding: 0 $space-3;
  border-bottom: $hairline;

  &__tab {
    flex: 1;
    height: rpx(44);
    display: flex;
    align-items: center;
    justify-content: center;
    border-bottom: rpx(3) solid transparent;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }

    &.is-active {
      border-bottom-color: $color-brand-primary;

      .ptabs__label {
        color: $color-text-title;
        font-weight: $fw-bold;
      }
    }
  }

  &__label {
    @include text($fs-body, 1, $fw-medium, $color-text-secondary);
  }
}

.panel {
  padding-bottom: $space-2;
}

/* 分区：相邻区块间发丝线分隔（1:1 原型 .detail-section + .detail-section） */
.section {
  padding: $space-4 0;

  & + & {
    border-top: $border-width solid $color-bg-subtle;
  }

  &__title {
    display: block;
    margin-bottom: $space-3;
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
  }
}

/* ───────────── 企业视频 ───────────── */
.video {
  position: relative;
  width: 100%;
  aspect-ratio: 16 / 9;
  border-radius: $radius-lg;
  overflow: hidden;
  border: $border-width solid $color-divider;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.92;
  }

  &__cover {
    width: 100%;
    height: 100%;
  }

  &__fallback {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: $gradient-brand;
  }

  &__fallback-text {
    @include text($fs-h3, 1, $fw-bold, $color-text-inverse);
    letter-spacing: rpx(1);
  }

  &__play {
    position: absolute;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    width: rpx(124);
    height: rpx(124);
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.92);
    display: flex;
    align-items: center;
    justify-content: center;
    color: $color-brand-primary;
    box-shadow: $elev-2;
  }

  &__caption {
    display: block;
    margin-top: $space-2;
    text-align: center;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
  }
}

/* ───────────── 企业简介 ───────────── */
.intro {
  &__text {
    display: block;
    @include text($fs-body, 1.85, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(3);

    &.is-expanded {
      -webkit-line-clamp: unset;
      overflow: visible;
    }
  }

  &__toggle {
    display: inline-flex;
    align-items: center;
    margin-top: $space-2;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }

  &__toggle-text {
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }
}

/* ───────────── 官网 ───────────── */
.website {
  display: inline-block;
  @include text($fs-body, 1.5, $fw-regular, $color-brand-primary);
  text-decoration: underline;
  word-break: break-all;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.6;
  }
}

/* ───────────── 联系信息（二维码网格） ───────────── */
.qr-grid {
  display: flex;
  flex-wrap: wrap;
  gap: $space-3;
}

.qr-item {
  flex: 1;
  min-width: rpx(220);
  padding: $space-3;
  border-radius: $radius-lg;
  border: $border-width solid $color-divider;
  background: $color-bg-subtle;

  &__preview {
    width: 100%;
    aspect-ratio: 1 / 1;
    border-radius: $radius-md;
    overflow: hidden;
    background: $color-surface;
    border: $border-width solid $color-divider;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__img {
    width: 100%;
    height: 100%;
  }

  &__label {
    display: block;
    margin-top: $space-2;
    text-align: center;
    @include text($fs-caption, 1.4, $fw-semibold, $color-text-secondary);
  }
}

/* ───────────── 联系方式 ───────────── */
.contact-list {
  display: flex;
  flex-direction: column;
  gap: $space-2;
}

.contact-row {
  display: flex;
  align-items: flex-start;
  gap: $space-2;

  &__key {
    width: rpx(144);
    flex-shrink: 0;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-tertiary);
  }

  &__val {
    flex: 1;
    @include text($fs-body, 1.7, $fw-regular, $color-text-title);
    word-break: break-word;

    &.is-tel {
      color: $color-brand-primary;
    }
  }
}

/* ───────────── 现场活动卡 ───────────── */
.act-list {
  display: flex;
  flex-direction: column;
  gap: $space-3;
  padding: $space-4 0 $space-2;
}

.act-card {
  border-radius: $radius-lg;
  border: $border-width solid $color-divider;
  overflow: hidden;
  background: $color-surface;
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.99);
  }

  &__cover {
    position: relative;
    width: 100%;
    height: rpx(240);
    background: $gradient-brand;
    overflow: hidden;
  }

  &__cover-img {
    width: 100%;
    height: 100%;
  }

  &__status {
    position: absolute;
    top: $space-2;
    right: $space-2;
    min-width: rpx(112);
    padding: rpx(4) $space-2;
    border-radius: $radius-pill;
    text-align: center;
    @include text($fs-caption, 1, $fw-bold, $color-text-inverse);

    &.is-on {
      background: rgba($color-success, 0.92);
    }

    &.is-off {
      background: rgba($color-text-secondary, 0.92);
    }
  }

  &__body {
    padding: $space-3;
  }

  &__title {
    display: block;
    @include text($fs-body, 1.5, $fw-bold, $color-text-title);
    margin-bottom: $space-1;
  }

  &__desc {
    display: block;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
    margin-bottom: $space-2;
  }

  &__meta {
    display: flex;
    flex-wrap: wrap;
    gap: $space-2 $space-3;
  }

  &__meta-item {
    display: flex;
    align-items: center;
    gap: $space-1;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__meta-icon {
    display: inline-flex;
    color: $color-text-tertiary;
  }

  &__meta-text {
    color: $color-text-tertiary;
  }

  &__gallery {
    display: flex;
    gap: $space-2;
    margin-top: $space-2;
  }

  &__gallery-item {
    flex: 1;
    aspect-ratio: 1 / 1;
    border-radius: $radius-md;
    overflow: hidden;
    background: $color-bg-subtle;
  }

  &__more {
    display: block;
    margin-top: $space-2;
    text-align: right;
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }
}
</style>
