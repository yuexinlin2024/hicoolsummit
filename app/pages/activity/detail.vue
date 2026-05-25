<!--
  HICOOL 2026 · 活动详情页（US-035）

  原型基线：E:\AI\summit_html_codex\activity-detail.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏「详情」（非 tab 页，自日程/我的日程进入，保留返回箭头；
    原型右侧无功能的 更多·信息装饰图标不渲染——同「不臆造无功能控件」口径）；
  - 页面内 Tab：活动详情 / 报名观众（N）；切到报名观众隐藏底部操作栏；
  - 活动详情面板：头图(锁比例) → 时间/地点双列卡(地点含导航) → 活动介绍(标题=活动名+富文本默认折叠+展开/收起)
    → 嘉宾阵容(横排头像，超出 4 位「更多/收起」展开，点头像进嘉宾名片) → 活动议程(竖向时间轴，分类标签读议程分类库)；
  - 报名观众面板：搜索(姓名/公司) + 共 N 位 + 名片卡列表(身份徽标/单位职务/留言/邮件可达性)；
    嘉宾点卡进 audience-card、普通观众点卡进 contact-card（均后续 story，未建则优雅降级）；
  - 底部操作栏：分享 + 报名 CTA（状态同日程列表三层状态：报名中→立即报名；其余按报名/用户态置灰）；
    报名交互：未购票提示并跳购票页；已购票当前页提示成功并加入我的日程（乐观更新）。
  - 进入即由后端累计浏览量（getActivityDetail），前台【不展示】浏览量（业务规则）。

  三态：加载骨架 / 接口失败可重试 / —— 详情为单对象无「全量空」。
  第三方/端能力（保利威直播·分享、地图导航、邮件、交流意向/留言、活动管理）走后续适配层 / 对应 story，
  本期点击优雅降级为「敬请期待」轻提示，不阻塞主链路。

  【有意偏离原型·已决策】① 原型底部画了 4 项假底栏(纯导航脚手架)——非 tab 页不渲染(同登录/我的日程口径)；
  ② 原型底部操作栏含「活动管理」按钮(链向 activity-manage)，但活动管理是【活动负责人】专属入口(角色门控)，
     C 端详情页无负责人角色上下文、且属 Non-Goals 范畴——故仅渲染报名 CTA，不臆造越权管理入口(同「role-gated 入口归属另 story」)。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useActivityDetail } from '@/composables/useActivityDetail'
import { submitSignup } from '@/services/activity'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import { formatTabDay, formatTabWeekday } from '@/utils/scheduleDate'
import type { ActivityDetail, AudienceLite, Lang, Speaker } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  detail,
  audienceKeyword,
  audienceTotal,
  filteredAudiences,
  load,
  markSigned,
} = useActivityDetail()

// 页面内 Tab：活动详情 / 报名观众。
const activeTab = ref<'detail' | 'audience'>('detail')
// 活动介绍折叠态 / 嘉宾展开态（纯 UI 状态）。
const introExpanded = ref(false)
const speakersExpanded = ref(false)

const SPEAKER_LIMIT = 4

// 时间/地点信息行：由 date + 起止时间派生「8月18日 09:30-11:00」+ 星期。
const infoTime = computed(() => {
  const d = detail.value
  if (!d) return ''
  return `${formatTabDay(d.date, lang.value)} ${d.startTime}-${d.endTime}`
})
const infoWeekday = computed(() => (detail.value ? formatTabWeekday(detail.value.date, lang.value) : ''))

// 嘉宾：按 sortWeight 升序（无权重者置后）；折叠仅展示前 SPEAKER_LIMIT 位。
const sortedSpeakers = computed<Speaker[]>(() => {
  const list = detail.value?.speakers ?? []
  return list.slice().sort((a, b) => (a.sortWeight ?? 9999) - (b.sortWeight ?? 9999))
})
const visibleSpeakers = computed<Speaker[]>(() =>
  speakersExpanded.value ? sortedSpeakers.value : sortedSpeakers.value.slice(0, SPEAKER_LIMIT),
)
/** 折叠时被隐藏的嘉宾数（>0 才显示「更多」按钮）。 */
const speakerOverflow = computed(() => Math.max(0, sortedSpeakers.value.length - SPEAKER_LIMIT))

// 议程视图模型：分类名读议程分类库、关联嘉宾名拼接、描述可选。
interface AgendaVM {
  id: string
  startTime: string
  category: string
  title: string
  speakers: string
  desc: string
}
const agendaItems = computed<AgendaVM[]>(() => {
  const d = detail.value
  if (!d) return []
  const catMap = new Map(d.agendaCategories.map((c) => [c.id, c]))
  const spMap = new Map(d.speakers.map((s) => [s.id, s]))
  return d.agenda.map((a) => ({
    id: a.id,
    startTime: a.startTime,
    category: pickText(catMap.get(a.categoryId)?.name, lang.value),
    title: pickText(a.title, lang.value),
    speakers: a.speakerIds
      .map((id) => pickText(spMap.get(id)?.name, lang.value))
      .filter(Boolean)
      .join(' / '),
    desc: pickText(a.description, lang.value),
  }))
})

// 报名观众：搜索过滤后的列表（角标用总数，不随搜索变化）。
const shownAudiences = computed<AudienceLite[]>(() => filteredAudiences(lang.value))

/** 报名 CTA 状态：报名中且未报名→可点；其余按用户态/报名态置灰（复用 schedule.* 文案）。 */
const registerCta = computed<{ labelKey: string; enabled: boolean }>(() => {
  const d = detail.value
  if (!d) return { labelKey: 'schedule.register', enabled: false }
  if (d.userSignupStatus === 'signed') return { labelKey: 'schedule.registered', enabled: false }
  if (d.userSignupStatus === 'ended') return { labelKey: 'schedule.attended', enabled: false }
  if (d.signupStatus === 'open') return { labelKey: 'schedule.register', enabled: true }
  if (d.signupStatus === 'full') return { labelKey: 'schedule.signupFull', enabled: false }
  if (d.signupStatus === 'closed') return { labelKey: 'schedule.signupClosed', enabled: false }
  return { labelKey: 'schedule.signupNotStarted', enabled: false }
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

/** 报名：先校验购票 → 未购票提示并跳购票页；已购票成功并加入我的日程（乐观更新）。 */
async function handleRegister(d: ActivityDetail): Promise<void> {
  if (!registerCta.value.enabled) return
  try {
    const res = await submitSignup({ activityId: d.id })
    showToast(pickText(res.message, lang.value))
    if (res.needPurchase) {
      setTimeout(() => navigateToLink('/pages/ticket/ticket', t('schedule.comingSoon')), 900)
      return
    }
    if (res.success) markSigned()
  } catch (e) {
    showToast(e instanceof ApiError ? e.message : t('common.networkError'))
  }
}

/** 点嘉宾头像进嘉宾名片（仅已公开名片 isGuestCard；未建 US-053 则优雅降级）。 */
function goSpeaker(sp: Speaker): void {
  if (!sp.isGuestCard) {
    showToast(t('schedule.comingSoon'))
    return
  }
  navigateToLink(`/pages/social/audience-card?id=${sp.id}`, t('schedule.comingSoon'))
}

/** 点报名观众卡：嘉宾→audience-card、普通观众→contact-card（均后续 story，未建则降级）。 */
function goAudience(a: AudienceLite): void {
  const url = a.isGuest
    ? `/pages/social/audience-card?id=${a.userId}`
    : `/pages/social/contact-card?id=${a.userId}`
  navigateToLink(url, t('schedule.comingSoon'))
}

/** 留言：进交流意向表单（US-054 未建则降级）。 */
function goMessage(a: AudienceLite): void {
  navigateToLink(`/pages/social/chat-detail?to=${a.userId}`, t('schedule.comingSoon'))
}

/** 发邮件：无公开邮箱→提示；有邮箱→邮件能力按端适配，本期降级提示。 */
function sendEmail(a: AudienceLite): void {
  if (!a.email) {
    showToast(t('activityDetail.noEmail'))
    return
  }
  showToast(t('schedule.comingSoon'))
}

// 第三方/端能力（保利威分享、地图导航）待适配层；本期统一轻提示降级。
function comingSoon(): void {
  showToast(t('schedule.comingSoon'))
}

onLoad((query) => {
  const id = (query && query.id) || 'act_1'
  if (query && query.tab === 'audience') activeTab.value = 'audience'
  load(id)
})
</script>

<template>
  <view class="detail">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；无功能装饰图标不渲染） -->
    <AppNavBar :title="t('activityDetail.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="detail__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="3" avatar />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('activityDetail.loadError')"
      :retry-text="t('common.retry')"
      @retry="load((detail && detail.id) || 'act_1')"
    />

    <!-- 正常 -->
    <template v-else-if="detail">
      <!-- 页面内 Tab -->
      <view class="ptabs">
        <view
          class="ptabs__tab"
          :class="{ 'is-active': activeTab === 'detail' }"
          hover-class="ptabs__tab--press"
          :hover-stay-time="80"
          @tap="activeTab = 'detail'"
        >
          <text class="ptabs__label">{{ t('activityDetail.tabDetail') }}</text>
        </view>
        <view
          class="ptabs__tab"
          :class="{ 'is-active': activeTab === 'audience' }"
          hover-class="ptabs__tab--press"
          :hover-stay-time="80"
          @tap="activeTab = 'audience'"
        >
          <text class="ptabs__label">{{ t('activityDetail.tabAudience') }}（{{ audienceTotal }}）</text>
        </view>
      </view>

      <!-- ═══════════ 活动详情面板 ═══════════ -->
      <view v-show="activeTab === 'detail'" class="panel panel--detail">
        <!-- 活动头图（锁比例防 CLS） -->
        <view class="hero">
          <AppImage :src="detail.coverImage" ratio="343/180" radius="md" />
        </view>

        <!-- 时间 / 地点信息行 -->
        <view class="info-row">
          <view class="info-box">
            <view class="info-box__icon">
              <Icon name="schedule" :size="13" />
              <text class="info-box__icon-text">{{ t('activityDetail.timeLabel') }}</text>
            </view>
            <text class="info-box__main">{{ infoTime }}</text>
            <text class="info-box__sub">{{ infoWeekday }}</text>
          </view>
          <view class="info-box">
            <view class="info-box__icon">
              <Icon name="location" :size="13" />
              <text class="info-box__icon-text">{{ t('activityDetail.locationLabel') }}</text>
            </view>
            <view class="info-box__main info-box__main--loc">
              <text class="info-box__loc-text">{{ pickText(detail.location, lang) }}</text>
              <text class="info-box__nav" @tap="comingSoon">{{ t('schedule.nav') }} ↗</text>
            </view>
            <text class="info-box__sub">&nbsp;</text>
          </view>
        </view>

        <!-- 活动介绍 -->
        <view class="section">
          <view class="sec-head">
            <view class="sec-head__line" />
            <text class="sec-head__text">{{ t('activityDetail.sectionIntro') }}</text>
            <view class="sec-head__line" />
          </view>
          <text class="intro__title">{{ pickText(detail.title, lang) }}</text>
          <text class="intro__text" :class="{ 'is-expanded': introExpanded }">{{
            pickText(detail.intro, lang)
          }}</text>
          <view class="intro__toggle" @tap="introExpanded = !introExpanded">
            <text class="intro__toggle-text">{{
              introExpanded ? t('activityDetail.collapse') : t('activityDetail.expand')
            }}</text>
            <view class="intro__toggle-icon" :class="{ 'is-up': introExpanded }">
              <Icon name="arrowDown" :size="12" />
            </view>
          </view>
        </view>

        <!-- 嘉宾阵容 -->
        <view class="section">
          <view class="sec-head">
            <view class="sec-head__line" />
            <text class="sec-head__text">{{ t('activityDetail.sectionSpeakers') }}</text>
            <view class="sec-head__line" />
          </view>
          <view class="speakers">
            <view
              v-for="sp in visibleSpeakers"
              :key="sp.id"
              class="speaker"
              hover-class="speaker--press"
              :hover-stay-time="80"
              @tap="goSpeaker(sp)"
            >
              <Avatar :src="sp.avatar" :name="pickText(sp.name, lang)" :size="48" />
              <text class="speaker__name">{{ pickText(sp.name, lang) }}</text>
              <text class="speaker__org">{{ pickText(sp.company, lang) }}</text>
            </view>

            <!-- 更多 / 收起（仅嘉宾数超出 SPEAKER_LIMIT 时显示） -->
            <view
              v-if="speakerOverflow > 0"
              class="speaker speaker--more"
              hover-class="speaker--press"
              :hover-stay-time="80"
              @tap="speakersExpanded = !speakersExpanded"
            >
              <view class="speaker__more-avatar">
                <text class="speaker__more-sign">{{
                  speakersExpanded ? '↑' : '+' + speakerOverflow
                }}</text>
              </view>
              <text class="speaker__name speaker__name--more">{{
                speakersExpanded ? t('activityDetail.collapse') : t('activityDetail.speakerMore')
              }}</text>
            </view>
          </view>
          <text class="speakers__tip">{{ t('activityDetail.speakerTip') }}</text>
        </view>

        <!-- 活动议程 -->
        <view class="section">
          <view class="sec-head">
            <view class="sec-head__line" />
            <text class="sec-head__text">{{ t('activityDetail.sectionAgenda') }}</text>
            <view class="sec-head__line" />
          </view>
          <view class="agenda">
            <view v-for="ag in agendaItems" :key="ag.id" class="agenda__item">
              <view class="agenda__time-col">
                <text class="agenda__time">{{ ag.startTime }}</text>
                <view class="agenda__dot" />
              </view>
              <view class="agenda__content">
                <text v-if="ag.category" class="agenda__type">{{ ag.category }}</text>
                <text class="agenda__title">{{ ag.title }}</text>
                <view v-if="ag.speakers" class="agenda__speaker">
                  <Icon name="mine" :size="12" />
                  <text class="agenda__speaker-text">{{ ag.speakers }}</text>
                </view>
                <text v-if="ag.desc" class="agenda__desc">{{ ag.desc }}</text>
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- ═══════════ 报名观众面板 ═══════════ -->
      <view v-show="activeTab === 'audience'" class="panel panel--audience">
        <view class="aud-header">
          <view class="aud-search">
            <Icon name="search" :size="15" :color="'#9ca3af'" />
            <input
              v-model="audienceKeyword"
              class="aud-search__input"
              type="text"
              :placeholder="t('activityDetail.searchPlaceholder')"
              :maxlength="30"
              confirm-type="search"
            />
          </view>
          <text class="aud-count">{{
            t('activityDetail.audienceCount', { count: shownAudiences.length })
          }}</text>
        </view>

        <!-- 列表内空态：无任何报名观众 / 搜索无匹配 -->
        <EmptyState
          v-if="!shownAudiences.length"
          :text="audienceTotal === 0 ? t('activityDetail.audienceEmpty') : t('activityDetail.audienceNoMatch')"
        />

        <view v-else class="aud-list">
          <view v-for="a in shownAudiences" :key="a.userId" class="aud-card">
            <view
              class="aud-card__top"
              hover-class="aud-card__top--press"
              :hover-stay-time="80"
              @tap="goAudience(a)"
            >
              <view class="aud-card__main">
                <Avatar :src="a.avatar" :name="a.name" :size="44" />
                <view class="aud-card__info">
                  <view class="aud-card__name-row">
                    <text class="aud-card__name">{{ a.name }}</text>
                    <text
                      v-if="a.identity"
                      class="aud-badge"
                      :class="`aud-badge--${a.identity.code}`"
                      >{{ pickText(a.identity.label, lang) }}</text
                    >
                  </view>
                  <text class="aud-card__org"
                    >{{ pickText(a.title, lang) }} / {{ pickText(a.company, lang) }}</text
                  >
                </view>
                <view class="aud-card__arrow"><Icon name="arrowRight" :size="16" /></view>
              </view>
              <text v-if="a.intro" class="aud-card__msg">{{ pickText(a.intro, lang) }}</text>
            </view>
            <view class="aud-card__footer">
              <text class="aud-card__meta">{{
                a.email ? t('activityDetail.emailContact') : t('activityDetail.intentContact')
              }}</text>
              <view class="aud-card__actions">
                <view
                  class="aud-btn aud-btn--primary"
                  hover-class="aud-btn--press"
                  :hover-stay-time="80"
                  @tap="goMessage(a)"
                >
                  <text class="aud-btn__text">{{ t('activityDetail.message') }}</text>
                </view>
                <view
                  class="aud-btn aud-btn--secondary"
                  hover-class="aud-btn--press"
                  :hover-stay-time="80"
                  @tap="sendEmail(a)"
                >
                  <text class="aud-btn__text">{{ t('activityDetail.email') }}</text>
                </view>
              </view>
            </view>
          </view>
        </view>
      </view>

      <!-- 底部固定操作栏（仅活动详情 Tab 显示） -->
      <view v-show="activeTab === 'detail'" class="actions">
        <view
          class="actions__icon-btn"
          hover-class="actions__icon-btn--press"
          :hover-stay-time="80"
          @tap="comingSoon"
        >
          <Icon name="share" :size="20" />
          <text class="actions__icon-text">{{ t('schedule.share') }}</text>
        </view>
        <view class="actions__cta-wrap">
          <view
            class="actions__cta"
            :class="{ 'actions__cta--disabled': !registerCta.enabled }"
            :hover-class="registerCta.enabled ? 'actions__cta--press' : ''"
            :hover-stay-time="80"
            @tap="handleRegister(detail)"
          >
            <text class="actions__cta-text">{{ t(registerCta.labelKey) }}</text>
          </view>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.detail {
  min-height: 100vh;
  background: $color-surface;

  &__loading {
    padding: $space-4 $page-padding;
  }
}

/* ───────────── 页面内 Tab（白底 + 底部发丝线 + 选中下边框） ───────────── */
.ptabs {
  display: flex;
  background: $color-surface;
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
        color: $color-brand-primary;
        font-weight: $fw-bold;
      }
    }
  }

  &__label {
    @include text($fs-body, 1, $fw-medium, $color-text-secondary);
  }
}

/* ───────────── 面板 ───────────── */
.panel {
  &--detail {
    /* 留出底部固定操作栏 + 安全区 */
    padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(64)} + #{$space-6});
  }

  &--audience {
    padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-8});
  }
}

/* 头图 */
.hero {
  margin: $space-4 $space-4 0;
}

/* ───────────── 时间 / 地点信息行 ───────────── */
.info-row {
  display: flex;
  gap: $space-3;
  margin: $space-4 $space-4 0;
}

.info-box {
  flex: 1;
  min-width: 0;
  background: $color-bg-subtle;
  border-radius: $radius-sm;
  padding: $space-3;

  &__icon {
    display: flex;
    align-items: center;
    gap: $space-1;
    margin-bottom: $space-2;
    color: $color-brand-primary;
  }

  &__icon-text {
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }

  &__main {
    @include text($fs-caption, $lh-h3, $fw-bold, $color-text-title);
    margin-bottom: rpx(3);
  }

  &__main--loc {
    display: flex;
    align-items: center;
    gap: $space-1;
  }

  &__loc-text {
    @include text($fs-caption, $lh-h3, $fw-bold, $color-text-title);
    @include ellipsis;
    min-width: 0;
  }

  &__nav {
    flex-shrink: 0;
    @include text($fs-caption, 1, $fw-medium, $color-brand-primary);
  }

  &__sub {
    @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 内容分区 ───────────── */
.section {
  margin: $space-6 $space-4 0;
}

/* 居中分区标题 + 两侧短线（用 view 画线，跨端可靠） */
.sec-head {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: $space-3;
  margin-bottom: $space-3;

  &__line {
    width: rpx(30);
    height: $hairline-width;
    background: $color-divider;
  }

  &__text {
    @include text($fs-h3, 1, $fw-bold, $color-text-title);
  }
}

/* 活动介绍 */
.intro {
  &__title {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-body, $lh-h3, $fw-bold, $color-text-title);
  }

  &__text {
    display: block;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(3);

    &.is-expanded {
      -webkit-line-clamp: unset;
      overflow: visible;
    }
  }

  &__toggle {
    display: inline-flex;
    align-items: center;
    gap: $space-1;
    margin-top: $space-2;
    color: $color-brand-primary;
  }

  &__toggle-text {
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }

  &__toggle-icon {
    display: inline-flex;
    transition: transform $motion-fast $ease-standard;

    &.is-up {
      transform: rotate(180deg);
    }
  }
}

/* ───────────── 嘉宾阵容 ───────────── */
.speakers {
  display: flex;
  flex-wrap: wrap;
  gap: $space-4;

  &__tip {
    display: block;
    margin-top: $space-3;
    text-align: center;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-tertiary);
  }
}

.speaker {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: $space-1;
  width: rpx(56);
  transition: transform $motion-fast $ease-standard;

  &--press {
    transform: scale(0.96);
  }

  &__name {
    @include text($fs-caption, 1.3, $fw-semibold, $color-text-title);
    text-align: center;
    @include ellipsis;
    max-width: 100%;

    &--more {
      color: $color-brand-primary;
    }
  }

  &__org {
    @include text(rpx(10), 1.3, $fw-regular, $color-text-tertiary);
    text-align: center;
    @include ellipsis;
    max-width: 100%;
  }

  /* 更多按钮的圆形占位 */
  &__more-avatar {
    width: rpx(96);
    height: rpx(96);
    border-radius: $radius-pill;
    background: $color-bg-page;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__more-sign {
    @include text($fs-body, 1, $fw-bold, $color-text-secondary);
  }
}

/* ───────────── 活动议程（竖向时间轴） ───────────── */
.agenda {
  position: relative;
  padding: $space-1 0;

  /* 竖线：落在时间列右边缘 */
  &::before {
    content: '';
    position: absolute;
    left: rpx(54);
    top: $space-2;
    bottom: $space-2;
    width: rpx(2);
    background: $color-bg-page;
    z-index: 0;
  }

  &__item {
    display: flex;
    margin-bottom: $space-5;

    &:last-child {
      margin-bottom: 0;
    }
  }

  /* 时间列（右对齐）+ 叠在竖线上的圆点 */
  &__time-col {
    position: relative;
    width: rpx(54);
    flex-shrink: 0;
    padding-right: $space-3;
    text-align: right;
  }

  &__time {
    @include text($fs-caption, $lh-h3, $fw-bold, $color-brand-primary);
  }

  &__dot {
    position: absolute;
    right: rpx(-4);
    top: rpx(8);
    width: rpx(10);
    height: rpx(10);
    border-radius: $radius-pill;
    background: $color-brand-primary;
    z-index: 2;
  }

  &__content {
    flex: 1;
    min-width: 0;
    padding-left: $space-4;
  }

  &__type {
    display: inline-block;
    margin-bottom: $space-1;
    padding: rpx(1) $space-2;
    border-radius: $radius-sm;
    @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
    background: rgba($color-brand-primary, 0.08);
  }

  &__title {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-body, $lh-h3, $fw-semibold, $color-text-title);
  }

  &__speaker {
    display: flex;
    align-items: center;
    gap: $space-1;
    margin-bottom: $space-1;
    color: $color-text-tertiary;
  }

  &__speaker-text {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
    @include ellipsis;
    min-width: 0;
  }

  &__desc {
    display: block;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
  }
}

/* ───────────── 报名观众面板 ───────────── */
.aud-header {
  padding: $space-4 $space-4 $space-2;
}

.aud-search {
  display: flex;
  align-items: center;
  gap: $space-2;
  background: $color-bg-page;
  border-radius: $radius-sm;
  padding: rpx(9) $space-3;
  margin-bottom: $space-2;

  &__input {
    flex: 1;
    min-width: 0;
    @include text($fs-caption, 1.5, $fw-regular, $color-text-title);
    background: transparent;
  }
}

.aud-count {
  display: block;
  text-align: center;
  @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
}

.aud-list {
  padding: 0 $space-4;
  display: flex;
  flex-direction: column;
  gap: $space-3;
}

.aud-card {
  background: $color-surface;
  border-radius: $radius-md;
  border: $border-width solid $color-divider;
  box-shadow: $elev-1;
  overflow: hidden;

  &__top {
    display: block;
    padding: $space-3;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.7;
    }
  }

  &__main {
    display: flex;
    align-items: center;
  }

  &__info {
    flex: 1;
    min-width: 0;
    margin-left: $space-2;
  }

  &__name-row {
    display: flex;
    align-items: center;
    gap: $space-2;
  }

  &__name {
    @include text($fs-h3, 1.3, $fw-bold, $color-text-title);
    @include ellipsis;
    min-width: 0;
  }

  &__org {
    display: block;
    margin-top: rpx(3);
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
    @include ellipsis;
  }

  &__arrow {
    flex-shrink: 0;
    color: $color-divider;
  }

  &__msg {
    display: block;
    margin-top: $space-2;
    @include text($fs-caption, $lh-body, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
  }

  &__footer {
    border-top: $border-width solid $color-divider;
    background: $color-bg-subtle;
    padding: $space-2 $space-3;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: $space-2;
  }

  &__meta {
    @include text($fs-caption, 1.5, $fw-medium, $color-text-secondary);
    @include ellipsis;
    min-width: 0;
  }

  &__actions {
    display: flex;
    gap: $space-2;
    flex-shrink: 0;
  }
}

/* 报名观众卡片操作按钮 */
.aud-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: rpx(32);
  padding: rpx(6) $space-4;
  border-radius: $radius-sm;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &--primary {
    background: rgba($color-brand-secondary, 0.12);
  }

  &--secondary {
    background: rgba($color-brand-primary, 0.08);
    border: $border-width solid rgba($color-brand-primary, 0.16);
  }

  &__text {
    @include text($fs-caption, 1, $fw-semibold, $color-brand-primary);
  }
}

/* 身份徽标（原型多彩；无对应全局 token → 组件内集中具名，沿用 quickNav 配色取舍口径） */
.aud-badge {
  flex-shrink: 0;
  padding: rpx(1) $space-2;
  border-radius: $radius-sm;
  @include text($fs-caption, 1.5, $fw-medium);

  $badge-entrepreneur: #059669;
  $badge-investor: #2563eb;
  $badge-media: #db2777;
  $badge-audience: #4f46e5;
  $badge-government: #d97706;
  $badge-enterprise: #0891b2;
  $badge-university: #7c3aed;
  $badge-other: #6b7280;

  &--entrepreneur {
    color: $badge-entrepreneur;
    background: rgba($badge-entrepreneur, 0.1);
  }
  &--investor {
    color: $badge-investor;
    background: rgba($badge-investor, 0.1);
  }
  &--media {
    color: $badge-media;
    background: rgba($badge-media, 0.1);
  }
  &--audience {
    color: $badge-audience;
    background: rgba($badge-audience, 0.1);
  }
  &--government {
    color: $badge-government;
    background: rgba($badge-government, 0.1);
  }
  &--enterprise {
    color: $badge-enterprise;
    background: rgba($badge-enterprise, 0.1);
  }
  &--university {
    color: $badge-university;
    background: rgba($badge-university, 0.1);
  }
  &--other {
    color: $badge-other;
    background: rgba($badge-other, 0.1);
  }
}

/* ───────────── 底部固定操作栏 ───────────── */
.actions {
  position: fixed;
  bottom: 0;
  left: 50%;
  transform: translateX(-50%);
  width: 100%;
  max-width: $page-max-width;
  background: $color-surface;
  box-shadow: 0 -1px 8px rgba(0, 0, 0, 0.06);
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-2 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-2});
  z-index: $z-header;

  &__icon-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: rpx(3);
    flex-shrink: 0;
    min-width: rpx(40);
    color: $color-text-secondary;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }

  &__icon-text {
    @include text(rpx(10), 1, $fw-regular, $color-text-secondary);
  }

  &__cta-wrap {
    flex: 1;
  }

  &__cta {
    height: rpx(42);
    border-radius: $radius-btn;
    background: $gradient-brand;
    box-shadow: $elev-1;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: transform $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
      opacity: 0.92;
    }

    /* 不可报名：灰底（报名未开始/已截止/名额已满/已报名/已结束） */
    &--disabled {
      background: $color-bg-page;
      box-shadow: none;

      .actions__cta-text {
        color: $color-text-secondary;
      }
    }
  }

  &__cta-text {
    @include text($fs-body, 1, $fw-semibold, $color-text-inverse);
  }
}
</style>
