<!--
  HICOOL 2026 · 备用/兼容成功页（US-037）

  原型基线：E:\AI\summit_html_codex\register-success.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「备用成功页」（非 tab 页，保留返回箭头；
    原型右侧无功能的 更多·分享 装饰图标不渲染——同「不臆造无功能控件」口径，与 US-035/036 一致）；
  - 成功区：绿色对勾圆 + 标题「报名已处理」+ 说明（明确本页仅兼容/备用，默认主流程不跳转）；
  - 备用成功态示例信息卡：卡片标题 + 时间行（clock）+ 地点行（location）；
  - 操作卡：「查看我的日程」主按钮 + 兼容说明 hint。

  业务行为（以 PRD/AC 为准）：
  - AC#2「标注为备用/兼容成功页，非主流程默认跳转」：标准报名成功在原页面直接提示「报名成功并加入我的日程」
    （见 US-036），不强跳本页；本页仅保留兼容，内容为静态示例（原型即如此），故无数据加载/三态。
  - 「查看我的日程」走 navigateToLink → 我的日程页（US-034）；未注册时优雅降级提示。

  【有意偏离原型·已决策】原型底部 4 项假底栏（纯导航脚手架）不渲染——本页为 navigateTo 进入的非 tab 页，
  原生 tabBar 仅在 tab 页显示（与登录/注册/详情等非 tab 页一致，见 Codebase Patterns「不渲染假底栏」）。
-->
<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { navigateToLink } from '@/utils/nav'

const { t } = useI18n()

const successColor = computed(() => '#10b981')

function onViewSchedule(): void {
  navigateToLink('/pages/schedule/my-schedule', t('schedule.comingSoon'))
}
</script>

<template>
  <view class="rs">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；无功能装饰图标不渲染） -->
    <AppNavBar :title="t('registerSuccess.navTitle')" />

    <!-- 成功区 -->
    <view class="rs-success">
      <view class="rs-success__circle">
        <Icon name="check" :size="36" :color="successColor" />
      </view>
      <text class="rs-success__title">{{ t('registerSuccess.title') }}</text>
      <text class="rs-success__subtitle">{{ t('registerSuccess.subtitle') }}</text>
    </view>

    <!-- 备用成功态示例信息卡 -->
    <view class="rs-info">
      <text class="rs-info__title">{{ t('registerSuccess.cardTitle') }}</text>
      <view class="rs-info__row">
        <Icon name="clock" :size="15" color="#4f46e5" />
        <text class="rs-info__text">{{ t('registerSuccess.exampleTime') }}</text>
      </view>
      <view class="rs-info__row">
        <Icon name="location" :size="15" color="#4f46e5" />
        <text class="rs-info__text">{{ t('registerSuccess.exampleLocation') }}</text>
      </view>
    </view>

    <!-- 操作卡 -->
    <view class="rs-action">
      <AppButton type="primary" size="lg" block gradient @click="onViewSchedule">
        {{ t('registerSuccess.viewSchedule') }}
      </AppButton>
      <text class="rs-action__hint">{{ t('registerSuccess.hint') }}</text>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.rs {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-8});
}

/* ───────────── 成功区 ───────────── */
.rs-success {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: $space-12 $space-4 0;

  &__circle {
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(72);
    height: rpx(72);
    border-radius: $radius-pill;
    background: rgba($color-success, 0.12);
  }

  &__title {
    margin-top: $space-4;
    @include text($fs-h1, $lh-h2, $fw-bold, $color-text-title);
  }

  &__subtitle {
    margin-top: $space-2;
    padding: 0 $space-6;
    text-align: center;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 示例信息卡 ───────────── */
.rs-info {
  margin: $space-6 rpx(14) 0;
  padding: $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__title {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  &__row {
    display: flex;
    align-items: center;
    gap: $space-2;
    margin-top: $space-2;
  }

  &__text {
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 操作卡 ───────────── */
.rs-action {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin: $space-3 rpx(14) 0;
  padding: $space-5;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__hint {
    margin-top: $space-3;
    text-align: center;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
  }
}
</style>
