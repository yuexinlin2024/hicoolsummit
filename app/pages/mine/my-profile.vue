<!--
  HICOOL 2026 · 我的资料（查看）页 —— US-072
  1:1 还原 E:\AI\summit_html_codex\my-profile.html：
    品牌渐变顶栏（返回 + 标题「我的资料」+ 右侧「编辑」入口）→ 头部（头像/姓名/角色徽标）→ 8px 分隔
    → 信息表（身份/姓名/单位/职务/手机(脱敏)/邮箱/简介）。
  数据走 useMyProfile（getProfile + getIdentityTags），单对象两态（loading 骨架 / loadError 可重试）；
  onShow 重新拉取，使编辑页保存返回后即时反映最新资料。
  说明（有意取舍，见进度日志）：
   - 原型顶栏右侧除「编辑」外的两枚装饰图标（more/info）无功能 → 按既有口径不渲染，仅保留「编辑」功能入口。
   - 原型底部 4 项假底栏（导航脚手架）不渲染（非 tabBar 页，与登录/详情页一致）。
   - 「身份」行右侧箭头为原型内容元素（1:1 保留为视觉提示），编辑入口统一走顶栏「编辑」，故箭头不单独承载点击。
   - 身份行展示【身份标签】（§5.1.2 归一集合），与角色徽标（嘉宾/观众/…）区分：原型把「嘉宾」放进身份行是把角色当身份，
     本页角色徽标取 effectiveRoleCode、身份行取 identityTags（业务规则看 PRD，布局看原型）。
-->
<script setup lang="ts">
import { computed } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useMyProfile } from '@/composables/useMyProfile'
import { pickText } from '@/utils/lang'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, profile, tags, load } = useMyProfile()

/** 角色徽标文案（嘉宾/观众/展商/工作人员）——取 effectiveRoleCode（角色，非身份标签）。 */
const roleLabel = computed<string>(() => {
  const code = profile.value?.effectiveRoleCode
  return code ? t(`myProfile.roleLabel.${code}`) : ''
})

/** 身份行：身份标签编码 → 当前语言展示文案，多个以「 / 」连接；空则回退占位符。 */
const identityText = computed<string>(() => {
  const codes = profile.value?.identityTags || []
  const labels = codes
    .map((code) => {
      const tag = tags.value.find((it) => it.code === code)
      return tag ? pickText(tag.label, lang.value) : ''
    })
    .filter(Boolean)
  return labels.length ? labels.join(' / ') : t('myProfile.emptyValue')
})

/** 字段取值，空回退占位符（保持信息表结构稳定）。 */
function valueOf(v: string | undefined): string {
  return v && v.trim() ? v : t('myProfile.emptyValue')
}

function goEdit(): void {
  uni.navigateTo({ url: '/pages/mine/my-profile-edit' })
}

// 进入/返回本页均刷新（编辑保存后 navigateBack 回来即时反映）。
onShow(load)
</script>

<template>
  <view class="profile-view">
    <AppNavBar :title="t('myProfile.navTitle')">
      <template #right>
        <view
          class="profile-view__edit"
          hover-class="profile-view__edit--active"
          :hover-stay-time="80"
          @tap="goEdit"
        >
          <text class="profile-view__edit-text">{{ t('myProfile.edit') }}</text>
        </view>
      </template>
    </AppNavBar>

    <!-- 加载骨架 -->
    <view v-if="loading" class="profile-view__loading">
      <Skeleton :count="6" :rows="1" avatar />
    </view>

    <!-- 加载失败可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('myProfile.loadFailed')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <template v-else-if="profile">
      <!-- 头部：头像 / 姓名 / 角色徽标 -->
      <view class="profile-header">
        <Avatar :src="profile.avatar" :name="profile.name" :size="72" />
        <text class="profile-header__name">{{ valueOf(profile.name) }}</text>
        <text v-if="roleLabel" class="profile-header__badge">{{ roleLabel }}</text>
      </view>

      <view class="profile-view__divider" />

      <!-- 信息表 -->
      <view class="info-table">
        <view class="info-row">
          <text class="info-row__key">{{ t('myProfile.keyIdentity') }}</text>
          <text class="info-row__value">{{ identityText }}</text>
          <view class="info-row__arrow">
            <Icon name="arrowRight" :size="16" color="#d1d5db" />
          </view>
        </view>

        <view class="info-row">
          <text class="info-row__key">{{ t('myProfile.keyName') }}</text>
          <text class="info-row__value">{{ valueOf(profile.name) }}</text>
        </view>

        <view class="info-row">
          <text class="info-row__key">{{ t('myProfile.keyCompany') }}</text>
          <text class="info-row__value">{{ valueOf(profile.company) }}</text>
        </view>

        <view class="info-row">
          <text class="info-row__key">{{ t('myProfile.keyTitle') }}</text>
          <text class="info-row__value info-row__value--primary">{{ valueOf(profile.title) }}</text>
        </view>

        <view class="info-row">
          <text class="info-row__key">{{ t('myProfile.keyMobile') }}</text>
          <text class="info-row__value">{{ valueOf(profile.mobile) }}</text>
        </view>

        <view class="info-row">
          <text class="info-row__key">{{ t('myProfile.keyEmail') }}</text>
          <text class="info-row__value info-row__value--primary">{{ valueOf(profile.email) }}</text>
        </view>

        <view class="info-row info-row--top">
          <text class="info-row__key info-row__key--top">{{ t('myProfile.keyBio') }}</text>
          <text class="info-row__value info-row__value--bio">{{ valueOf(profile.bio) }}</text>
        </view>
      </view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.profile-view {
  min-height: 100vh;
  background: $color-bg-page;

  /* 顶栏右侧「编辑」入口（白字，品牌渐变上） */
  &__edit {
    display: flex;
    align-items: center;
    height: $tap-min;
    padding: 0 $space-1;
    transition: opacity $motion-fast $ease-standard;

    &--active {
      opacity: 0.6;
    }
  }

  &__edit-text {
    @include text($fs-body, 1, $fw-medium, $color-text-inverse);
  }

  &__loading {
    padding: $space-3 $space-4;
  }

  /* 8px 灰色分隔块（原型 .divider-block） */
  &__divider {
    height: rpx(8);
    background: #f3f4f6;
  }
}

/* ── 头部 ── */
.profile-header {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: rpx(32) 0 rpx(24);
  background: $color-surface;

  &__name {
    margin-top: $space-3;
    @include text($fs-h2, $lh-h2, $fw-bold, $color-text-title);
  }

  &__badge {
    margin-top: rpx(6);
    padding: rpx(3) $space-3;
    border-radius: rpx(12);
    background: rgba(79, 70, 229, 0.08);
    @include text($fs-caption, 1.4, $fw-regular, $color-brand-primary);
  }
}

/* ── 信息表 ── */
.info-table {
  background: $color-surface;
}

.info-row {
  display: flex;
  align-items: center;
  padding: rpx(14) rpx(20);
  border-top: $border-width solid #f3f4f6;

  &:first-child {
    border-top: none;
  }

  &--top {
    align-items: flex-start;
  }

  &__key {
    flex-shrink: 0;
    width: rpx(52);
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);

    &--top {
      padding-top: rpx(2);
    }
  }

  &__value {
    flex: 1;
    min-width: 0;
    @include text($fs-body, 1.5, $fw-medium, $color-text-title);

    &--primary {
      color: $color-brand-primary;
    }

    &--bio {
      color: $color-brand-primary;
      line-height: 1.6;
    }
  }

  &__arrow {
    display: flex;
    align-items: center;
    flex-shrink: 0;
    margin-left: $space-2;
  }
}
</style>
