<!--
  HICOOL 2026 · 我的页（US-071）

  原型基线：E:\AI\summit_html_codex\my.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「我的」（tabBar 根页，无返回箭头；原型右侧无功能 more/圆点装饰图标【不渲染】）；
  - 登录引导横幅（未登录）/ 用户信息卡（登录，→ 我的资料查看页 US-072）；
  - 角色提示条（登录态，按角色描述能力）；
  - 消息+通知双卡（联系记录待处理数 / 未读通知数，红/橙徽标）；
  - 展商卡（仅展商态）：我是展商 标签 + 公司名(→展商详情) + 展位信息(展馆/展位号) + 布展须知/展商活动 按钮；整卡 → 展商活动管理；
  - 功能列表组一：我的日程(§3.3.2 入口开关) / 我的门票 / 我的打卡(N/总数) / 峰会合作；
  - 功能列表组二：语言切换(中文/English) / 更多峰会 / 观众邀请(内部，按账号关联显隐) / 领奖核验(工作人员)；
  - 底部 Bottom Sheet：语言选择（带勾选）/ 更多峰会（关于峰会·隐私协议·联系我们）。

  业务行为（以 PRD/AC 为准）：
  - 单页多角色态由【真实数据】驱动（useMine）：未登录态走登录引导，登录态按 effectiveRoleCode 渲染观众/嘉宾/展商/工作人员；
    观众邀请入口 = staffLinked，领奖核验入口 = 工作人员，展商卡 = 已绑定展商主体（getMyExhibitor 派生）。
  - 我的日程入口按后台『我的日程模块开关』(§3.3.2) 显隐（默认开启）。
  - 布展须知（§3.10.1/§5.3.3，US-117）：H5 打开 URL / 其它端下载预览；未配置则按钮置灰并提示「主办方暂未上传布展须知」。
  - 语言切换：setLocale 即时切换并持久化（同步 uni 多端语言环境）。
  - 第三方/未建页跳转统一 navigateToLink 优雅降级（敬请期待轻提示）。
  - 三态：登录态拉取期骨架屏 / 失败可重试 ErrorState（功能菜单仍可用）。

  有意偏离原型（已决策，见进度日志）：
  - 原型「原型状态切换」chips 条是【demo 脚手架】（同假底栏），不渲染；多角色态改由真实登录态 + 后端驱动，
    并保留与原型同名的 dev 预览参数 ?state=guest|audience|speaker|exhibitor|staff（放 hash 段）供验证各态；
    ?sched=off 额外验证 §3.3.2「我的日程」入口关闭路径。
  - 原型顶栏右侧无功能 more/圆点装饰图标不渲染；非 tab 页假底栏由原生 tabBar 承载，不渲染。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useMine, type MinePreviewState } from '@/composables/useMine'
import { setLocale, type AppLocale } from '@/locale'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, vm, load } = useMine()

// dev 预览：?state=guest|audience|speaker|exhibitor|staff（仅预览各角色态，真实由登录态 + 后端驱动）。
const previewState = ref<MinePreviewState | undefined>(undefined)
const PREVIEW_STATES: MinePreviewState[] = ['guest', 'audience', 'speaker', 'exhibitor', 'staff']
// dev 预览：?sched=off 强制隐藏「我的日程」入口（验证 §3.3.2 后台开关关闭路径；真实由 overview.myScheduleEntryVisible 驱动）。
const scheduleOffPreview = ref(false)

/** 「我的日程」入口显隐：§3.3.2 后台开关 + dev 预览覆盖。 */
const showScheduleEntry = computed<boolean>(() => vm.value.myScheduleEntryVisible && !scheduleOffPreview.value)

/** 角色提示文案（仅登录态；roleKey 对齐 RoleCode，guest=嘉宾）。 */
const roleHint = computed<string>(() => {
  const key = vm.value.roleKey
  if (key === 'none') return ''
  return t(`mine.roleHint.${key}`)
})

/** 展位信息（展馆 + 展位号）合并展示文案。 */
const exhibitorLocation = computed<string>(() => {
  const ex = vm.value.exhibitor
  if (!ex) return ''
  const venue = pickText(ex.venueName, lang.value)
  const booth = ex.boothNo ? `${ex.boothNo}` : ''
  return [venue, booth].filter(Boolean).join(' · ')
})

/** 布展须知是否已配置（决定按钮置灰与点击行为）。 */
const hasHandbook = computed<boolean>(() => !!pickText(vm.value.exhibitor?.setupGuideDoc, lang.value))

// ── 轻提示（瞬时反馈，非表单错误）──
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = false
  nextTick(() => {
    toast.show = true
  })
}

// ── Bottom Sheet ──
const langSheetVisible = ref(false)
const moreSheetVisible = ref(false)

function selectLang(value: AppLocale): void {
  setLocale(value)
  langSheetVisible.value = false
}

// ── 导航（统一 navigateToLink 优雅降级：navigateTo → switchTab → 敬请期待）──
function goLogin(): void {
  navigateToLink('/pages/auth/login', t('mine.comingSoon'))
}
function goProfile(): void {
  // 进「我的资料」查看页（US-072）；查看页再「编辑」进编辑页（my→view→edit 规范流）。
  // 注：原型 my.html 用户卡直链 my-profile-edit，本工程改为先进查看页，使标题为「我的资料」的
  //     查看页（my-profile.html）可达且形成 查看→编辑 自然流（业务流看 PRD、布局看原型）。
  navigateToLink('/pages/mine/my-profile', t('mine.comingSoon'))
}
function goMessageList(): void {
  navigateToLink('/pages/social/message-list', t('mine.comingSoon'))
}
function goNoticeList(): void {
  navigateToLink('/pages/notice/notification-list', t('mine.comingSoon'))
}
function goExhibitorDetail(): void {
  const id = vm.value.exhibitor?.exhibitorId
  navigateToLink(`/pages/exhibitor/detail${id ? `?id=${id}` : ''}`, t('mine.comingSoon'))
}
function goExhibitorManage(): void {
  navigateToLink('/pages/exhibitor/exhibitor-manage', t('mine.comingSoon'))
}
function goMySchedule(): void {
  navigateToLink('/pages/schedule/my-schedule', t('mine.comingSoon'))
}
function goMyTicket(): void {
  navigateToLink('/pages/ticket/my-ticket', t('mine.comingSoon'))
}
function goMyStamps(): void {
  navigateToLink('/pages/stamps/my-stamps', t('mine.comingSoon'))
}
function goCooperation(): void {
  navigateToLink('/pages/cooperation/cooperation', t('mine.comingSoon'))
}
function goInvite(): void {
  navigateToLink('/pages/invite/audience-invite', t('mine.comingSoon'))
}
function goVerify(): void {
  navigateToLink('/pages/staff/gift-verify', t('mine.comingSoon'))
}
function goPrivacy(): void {
  moreSheetVisible.value = false
  navigateToLink('/pages/auth/privacy', t('mine.comingSoon'))
}
function onAbout(): void {
  moreSheetVisible.value = false
  showToast(t('mine.comingSoon'))
}
function onContact(): void {
  moreSheetVisible.value = false
  showToast(t('mine.comingSoon'))
}

/** 布展须知：H5 打开 URL；其它端下载后预览；未配置则置灰提示（§3.10.1/§5.3.3）。 */
function openHandbook(): void {
  const url = pickText(vm.value.exhibitor?.setupGuideDoc, lang.value)
  if (!url) {
    showToast(t('mine.handbookMissing'))
    return
  }
  // #ifdef H5
  window.open(url, '_blank')
  // #endif
  // #ifndef H5
  uni.downloadFile({
    url,
    success: (r) => {
      uni.openDocument({ filePath: r.tempFilePath, fail: () => showToast(t('mine.comingSoon')) })
    },
    fail: () => showToast(t('mine.comingSoon')),
  })
  // #endif
}

onLoad((query) => {
  const s = query?.state
  if (typeof s === 'string' && (PREVIEW_STATES as string[]).includes(s)) {
    previewState.value = s as MinePreviewState
  }
  if (query?.sched === 'off') scheduleOffPreview.value = true
})

// tabBar 根页：每次显示都刷新（登录态 / 计数可能在离开期间变化）。
onShow(() => {
  load(previewState.value)
})
</script>

<template>
  <view class="mine">
    <!-- 顶部品牌标题栏（tabBar 根页：无返回；右侧无功能装饰图标不渲染） -->
    <AppNavBar :title="t('mine.navTitle')" :show-back="false" />

    <view class="mine__body">
      <!-- 顶部身份区：加载骨架 / 失败可重试 / 未登录引导 / 登录身份卡 -->
      <view v-if="loading" class="mine__top-loading">
        <Skeleton variant="card" :count="1" />
      </view>

      <ErrorState
        v-else-if="loadError"
        :text="t('mine.loadError')"
        :retry-text="t('common.retry')"
        @retry="load(previewState)"
      />

      <!-- 未登录：登录引导横幅 -->
      <view v-else-if="!vm.loggedIn" class="login-banner">
        <view class="login-banner__text">
          <text class="login-banner__title">{{ t('mine.loginTitle') }}</text>
          <text class="login-banner__sub">{{ t('mine.loginSub') }}</text>
        </view>
        <view class="login-banner__btn" hover-class="is-pressed" :hover-stay-time="80" @tap="goLogin">
          <text class="login-banner__btn-text">{{ t('mine.loginBtn') }}</text>
        </view>
      </view>

      <!-- 登录：用户信息卡 + 角色提示 + 消息/通知双卡 -->
      <template v-else>
        <view class="user-card" hover-class="is-pressed" :hover-stay-time="80" @tap="goProfile">
          <Avatar :src="vm.avatar" :name="vm.name" :size="52" />
          <view class="user-card__info">
            <text class="user-card__name">{{ vm.name }}</text>
            <text class="user-card__org">{{ vm.org || t('mine.orgFallback') }}</text>
          </view>
          <Icon name="arrowRight" :size="18" color="#d1d5db" />
        </view>

        <view v-if="roleHint" class="role-hint">
          <text class="role-hint__text">{{ roleHint }}</text>
        </view>

        <view class="notice-grid">
          <view class="notice-card" hover-class="is-pressed" :hover-stay-time="80" @tap="goMessageList">
            <view class="notice-card__header">
              <Icon name="message" :size="18" :color="'#4f46e5'" />
              <text class="notice-card__label">{{ t('mine.message') }}</text>
              <text v-if="vm.messagePending > 0" class="notice-card__badge notice-card__badge--red">
                {{ vm.messagePending }}
              </text>
            </view>
            <text class="notice-card__sub">
              {{ vm.messagePending > 0 ? t('mine.messageSub', { count: vm.messagePending }) : t('mine.messageEmpty') }}
            </text>
          </view>

          <view class="notice-card" hover-class="is-pressed" :hover-stay-time="80" @tap="goNoticeList">
            <view class="notice-card__header">
              <Icon name="notification" :size="18" :color="'#f59e0b'" />
              <text class="notice-card__label">{{ t('mine.notice') }}</text>
              <text v-if="vm.noticeUnread > 0" class="notice-card__badge notice-card__badge--orange">
                {{ vm.noticeUnread }}
              </text>
            </view>
            <text class="notice-card__sub">
              {{ vm.noticeUnread > 0 ? t('mine.noticeSub', { count: vm.noticeUnread }) : t('mine.noticeEmpty') }}
            </text>
          </view>
        </view>
      </template>

      <!-- 展商卡（仅展商态）：整卡 → 展商活动管理；公司名 → 展商详情；按钮各自动作 -->
      <view
        v-if="vm.exhibitor"
        class="exhibitor-card"
        hover-class="is-pressed"
        :hover-stay-time="80"
        @tap="goExhibitorManage"
      >
        <view class="exhibitor-card__top">
          <text class="exhibitor-card__tag">{{ t('mine.exhibitorTag') }}</text>
        </view>
        <text class="exhibitor-card__name" @tap.stop="goExhibitorDetail">
          {{ pickText(vm.exhibitor?.name, lang) }}
        </text>
        <view v-if="exhibitorLocation" class="exhibitor-card__loc">
          <Icon name="location" :size="12" color="#6b7280" />
          <text class="exhibitor-card__loc-text">{{ exhibitorLocation }}</text>
        </view>
        <view class="exhibitor-card__btns">
          <view
            class="ex-btn ex-btn--handbook"
            :class="{ 'ex-btn--disabled': !hasHandbook }"
            hover-class="is-pressed"
            :hover-stay-time="80"
            @tap.stop="openHandbook"
          >
            <Icon name="fileText" :size="14" :color="hasHandbook ? '#3b82f6' : '#9ca3af'" />
            <text class="ex-btn__text">{{ t('mine.handbook') }}</text>
          </view>
          <view
            class="ex-btn ex-btn--activity"
            hover-class="is-pressed"
            :hover-stay-time="80"
            @tap.stop="goExhibitorManage"
          >
            <Icon name="edit" :size="14" :color="'#059669'" />
            <text class="ex-btn__text ex-btn__text--green">{{ t('mine.exhibitorActivity') }}</text>
          </view>
        </view>
      </view>

      <!-- 功能列表组一 -->
      <view class="list-group">
        <view
          v-if="showScheduleEntry"
          class="list-item"
          hover-class="is-pressed"
          :hover-stay-time="80"
          @tap="goMySchedule"
        >
          <view class="list-item__icon list-item__icon--green">
            <Icon name="calendar" :size="17" :color="'#10b981'" />
          </view>
          <text class="list-item__text">{{ t('mine.mySchedule') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>

        <view class="list-item" hover-class="is-pressed" :hover-stay-time="80" @tap="goMyTicket">
          <view class="list-item__icon list-item__icon--indigo">
            <Icon name="ticket" :size="17" :color="'#6366f1'" />
          </view>
          <text class="list-item__text">{{ t('mine.myTicket') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>

        <view class="list-item" hover-class="is-pressed" :hover-stay-time="80" @tap="goMyStamps">
          <view class="list-item__icon list-item__icon--orange">
            <Icon name="checkCircle" :size="17" :color="'#f59e0b'" />
          </view>
          <text class="list-item__text">{{ t('mine.myStamps') }}</text>
          <text v-if="vm.stampTotal > 0" class="list-item__count">
            {{ vm.stampCollected }}/{{ vm.stampTotal }}
          </text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>

        <view class="list-item" hover-class="is-pressed" :hover-stay-time="80" @tap="goCooperation">
          <view class="list-item__icon list-item__icon--blue">
            <Icon name="users" :size="17" :color="'#4f46e5'" />
          </view>
          <text class="list-item__text">{{ t('mine.cooperation') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>
      </view>

      <!-- 功能列表组二 -->
      <view class="list-group">
        <view class="list-item" hover-class="is-pressed" :hover-stay-time="80" @tap="langSheetVisible = true">
          <view class="list-item__icon list-item__icon--indigo">
            <Icon name="translate" :size="17" :color="'#4f46e5'" />
          </view>
          <text class="list-item__text">{{ t('mine.language') }}</text>
          <text class="list-item__count">{{ lang === 'en' ? t('mine.langEn') : t('mine.langZh') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>

        <view class="list-item" hover-class="is-pressed" :hover-stay-time="80" @tap="moreSheetVisible = true">
          <view class="list-item__icon list-item__icon--gray">
            <Icon name="apps" :size="17" :color="'#6b7280'" />
          </view>
          <text class="list-item__text">{{ t('mine.moreSummit') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>

        <view
          v-if="vm.inviteVisible"
          class="list-item"
          hover-class="is-pressed"
          :hover-stay-time="80"
          @tap="goInvite"
        >
          <view class="list-item__icon list-item__icon--orange">
            <Icon name="mail" :size="17" :color="'#f59e0b'" />
          </view>
          <text class="list-item__text">{{ t('mine.invite') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>

        <view
          v-if="vm.verifyVisible"
          class="list-item"
          hover-class="is-pressed"
          :hover-stay-time="80"
          @tap="goVerify"
        >
          <view class="list-item__icon list-item__icon--gold">
            <Icon name="award" :size="17" :color="'#f59e0b'" />
          </view>
          <text class="list-item__text">{{ t('mine.verify') }}</text>
          <Icon name="arrowRight" :size="16" color="#e5e7eb" />
        </view>
      </view>
    </view>

    <!-- 语言选择 Bottom Sheet（带勾选） -->
    <view class="sheet" :class="{ 'is-visible': langSheetVisible }">
      <view class="sheet__mask" @tap="langSheetVisible = false" />
      <view class="sheet__panel">
        <view class="sheet__handle" />
        <text class="sheet__title">{{ t('mine.langSheetTitle') }}</text>
        <view
          class="sheet__item"
          :class="{ 'is-active': lang === 'zh' }"
          hover-class="sheet__item--hover"
          :hover-stay-time="80"
          @tap="selectLang('zh')"
        >
          <text class="sheet__item-label">{{ t('mine.langZh') }}</text>
          <Icon v-if="lang === 'zh'" name="check" :size="18" :color="'#4f46e5'" />
        </view>
        <view
          class="sheet__item"
          :class="{ 'is-active': lang === 'en' }"
          hover-class="sheet__item--hover"
          :hover-stay-time="80"
          @tap="selectLang('en')"
        >
          <text class="sheet__item-label">{{ t('mine.langEn') }}</text>
          <Icon v-if="lang === 'en'" name="check" :size="18" :color="'#4f46e5'" />
        </view>
      </view>
    </view>

    <!-- 更多峰会 Bottom Sheet -->
    <view class="sheet" :class="{ 'is-visible': moreSheetVisible }">
      <view class="sheet__mask" @tap="moreSheetVisible = false" />
      <view class="sheet__panel">
        <view class="sheet__handle" />
        <text class="sheet__title">{{ t('mine.moreSheetTitle') }}</text>
        <view class="sheet__item" hover-class="sheet__item--hover" :hover-stay-time="80" @tap="onAbout">
          <text class="sheet__item-label">{{ t('mine.about') }}</text>
          <Icon name="arrowRight" :size="18" color="#9ca3af" />
        </view>
        <view class="sheet__item" hover-class="sheet__item--hover" :hover-stay-time="80" @tap="goPrivacy">
          <text class="sheet__item-label">{{ t('mine.privacy') }}</text>
          <Icon name="arrowRight" :size="18" color="#9ca3af" />
        </view>
        <view class="sheet__item" hover-class="sheet__item--hover" :hover-stay-time="80" @tap="onContact">
          <text class="sheet__item-label">{{ t('mine.contact') }}</text>
          <Icon name="arrowRight" :size="18" color="#9ca3af" />
        </view>
      </view>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.mine {
  min-height: 100vh;
  background: $color-bg-page;

  &__body {
    width: 100%;
    max-width: $page-max-width;
    margin: 0 auto;
    box-sizing: border-box;
    padding: 0 rpx(14) calc(env(safe-area-inset-bottom) + #{$tabbar-height} + #{$space-4});
  }

  &__top-loading {
    padding-top: rpx(14);
  }
}

/* ── 登录引导横幅 ── */
.login-banner {
  margin-top: rpx(12);
  padding: $space-3 $space-4;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-3;
  border-radius: $radius-md;
  border: $border-width solid rgba(79, 70, 229, 0.15);
  background: linear-gradient(135deg, rgba(79, 70, 229, 0.08), rgba(37, 99, 235, 0.08));

  &__text {
    display: flex;
    flex-direction: column;
    gap: rpx(2);
  }

  &__title {
    @include text($fs-body, $lh-h3, $fw-semibold, $color-brand-primary);
  }

  &__sub {
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }

  &__btn {
    flex-shrink: 0;
    padding: $space-2 $space-5;
    border-radius: $radius-pill;
    background: linear-gradient(135deg, #4f46e5, #2563eb);
    @include pressable;
  }

  &__btn-text {
    @include text($fs-body, 1.4, $fw-semibold, $color-text-inverse);
  }
}

/* ── 用户信息卡 ── */
.user-card {
  margin-top: rpx(14);
  padding: $space-4;
  display: flex;
  align-items: center;
  @include card;
  @include pressable;

  &__info {
    flex: 1;
    margin-left: $space-3;
    min-width: 0;
  }

  &__name {
    display: block;
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
    @include ellipsis;
  }

  &__org {
    display: block;
    margin-top: rpx(3);
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-secondary);
    @include ellipsis;
  }
}

/* ── 角色提示条 ── */
.role-hint {
  margin-top: rpx(12);
  padding: rpx(10) $space-3;
  border-radius: $radius-sm;
  background: #eef2ff;

  &__text {
    @include text($fs-caption, $lh-body, $fw-regular, $color-brand-primary);
  }
}

/* ── 消息 / 通知双卡 ── */
.notice-grid {
  margin-top: rpx(12);
  display: flex;
  gap: $space-3;
}

.notice-card {
  flex: 1;
  min-width: 0;
  padding: rpx(14);
  @include card;
  @include pressable;

  &__header {
    display: flex;
    align-items: center;
    gap: rpx(6);
  }

  &__label {
    @include text($fs-body, $lh-h3, $fw-semibold, $color-text-title);
  }

  &__badge {
    min-width: rpx(16);
    padding: 0 rpx(5);
    border-radius: $radius-sm;
    text-align: center;
    @include text($fs-caption, 1.4, $fw-bold, $color-text-inverse);

    &--red {
      background: $color-error;
    }

    &--orange {
      background: $color-warning;
    }
  }

  &__sub {
    display: block;
    margin-top: rpx(6);
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }
}

/* ── 展商卡 ── */
.exhibitor-card {
  margin-top: rpx(12);
  padding: rpx(14);
  @include card;
  @include pressable;

  &__top {
    display: flex;
    align-items: center;
    margin-bottom: rpx(6);
  }

  &__tag {
    padding: rpx(3) $space-2;
    border-radius: $radius-pill;
    background: rgba(79, 70, 229, 0.08);
    @include text($fs-caption, 1.4, $fw-bold, $color-brand-primary);
  }

  &__name {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-body, $lh-h3, $fw-bold, $color-text-title);
  }

  &__loc {
    display: flex;
    align-items: center;
    gap: rpx(3);
    margin-bottom: $space-2;
  }

  &__loc-text {
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-secondary);
  }

  &__btns {
    display: flex;
    gap: $space-2;
  }
}

.ex-btn {
  display: flex;
  align-items: center;
  gap: $space-1;
  padding: rpx(5) $space-3;
  border-radius: $radius-sm;
  @include pressable;

  &__text {
    @include text($fs-caption, 1.4, $fw-semibold, #3b82f6);

    &--green {
      color: #059669;
    }
  }

  &--handbook {
    background: #eff6ff;
  }

  &--activity {
    background: #ecfdf5;
  }

  &--disabled {
    background: $color-bg-subtle;

    .ex-btn__text {
      color: $color-text-tertiary;
    }
  }
}

/* ── 功能列表组 ── */
.list-group {
  margin-top: rpx(12);
  overflow: hidden;
  @include card;
}

.list-item {
  display: flex;
  align-items: center;
  padding: rpx(14) $space-4;
  transition: background $motion-fast $ease-standard;

  & + & {
    border-top: $border-width solid #f3f4f6;
  }

  &.is-pressed {
    background: $color-bg-subtle;
  }

  &__icon {
    width: rpx(32);
    height: rpx(32);
    margin-right: $space-3;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: $radius-sm;

    &--blue {
      background: rgba(79, 70, 229, 0.1);
    }
    &--green {
      background: rgba(16, 185, 129, 0.1);
    }
    &--orange {
      background: rgba(245, 158, 11, 0.1);
    }
    &--indigo {
      background: rgba(99, 102, 241, 0.1);
    }
    &--gray {
      background: rgba(107, 114, 128, 0.1);
    }
    &--gold {
      background: rgba(251, 191, 36, 0.12);
    }
  }

  &__text {
    flex: 1;
    min-width: 0;
    @include text($fs-body, $lh-h3, $fw-medium, $color-text-title);
  }

  &__count {
    margin-right: rpx(6);
    @include text($fs-body, 1.4, $fw-regular, $color-text-tertiary);
  }
}

/* ── Bottom Sheet（v-show 同构：.is-visible 控显隐 + CSS 过渡，小程序无 <transition>） ── */
.sheet {
  position: fixed;
  inset: 0;
  z-index: $z-modal;
  visibility: hidden;
  pointer-events: none;

  &.is-visible {
    visibility: visible;
    pointer-events: auto;

    .sheet__mask {
      opacity: 1;
    }
    .sheet__panel {
      transform: translateX(-50%) translateY(0);
    }
  }

  &__mask {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.4);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  &__panel {
    position: absolute;
    left: 50%;
    bottom: 0;
    width: 100%;
    max-width: $page-max-width;
    padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-4});
    border-radius: $radius-lg $radius-lg 0 0;
    background: $color-surface;
    box-shadow: $elev-2;
    transform: translateX(-50%) translateY(100%);
    transition: transform $motion-base $ease-enter;
  }

  &__handle {
    width: rpx(36);
    height: rpx(4);
    margin: rpx(10) auto rpx(16);
    border-radius: rpx(2);
    background: $color-divider;
  }

  &__title {
    display: block;
    padding: 0 $space-5 $space-3;
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  &__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: rpx(14) $space-5;
    border-top: $border-width solid #f3f4f6;

    &--hover {
      background: $color-bg-subtle;
    }

    &.is-active .sheet__item-label {
      color: $color-brand-primary;
      font-weight: $fw-semibold;
    }
  }

  &__item-label {
    @include text($fs-body, $lh-h3, $fw-regular, $color-text-title);
  }
}
</style>
