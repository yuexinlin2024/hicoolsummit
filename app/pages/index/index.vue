<!--
  HICOOL 2026 · 首页（US-024 骨架与三阶段渲染 + 底部导航）

  原型基线：E:\AI\summit_html_codex\index_招募.html（默认），同一骨架覆盖 index_宣传.html
  与 index_冲刺.html 的阶段差异 —— 模块显隐 / 文案 / 图片 / 数据 / 跳转按 overrides[stage] 优先。

  本 story 仅搭【骨架 + 底部导航】：
   - 拉取 cms 首页配置（useHomeConfig），按当前 stage 解析模块（utils/homeModule）；
   - 按 sortOrder 渲染模块（流式模块带分区分隔条；悬浮模块走 overlay 槽）；
   - 三态齐备：加载骨架屏 / 接口失败可重试错误态 / 无模块空态；
   - 底部导航复用原生 tabBar（固定 4 项「首页/日程/展商/我的」，无中间悬浮门票入口）；
     日程 Tab 后台开关由 scheduleTabVisible 派生（见下方说明）。

  各模块 1:1 真实实现见子 story（US-025~029 / US-116），在 HomeModuleHost 中分发替换。
  custom 导航：本页无顶栏（原型 .top-nav 为 display:none），Hero 直接顶到状态栏下。
  dev 预览三阶段：?stage=promotion|recruitment|sprint 覆盖后台 stage（仅预览用）。
-->
<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useHomeConfig } from '@/composables/useHomeConfig'
import { toOperatingStage } from '@/utils/homeModule'
import type { HomeModuleType, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, modules, scheduleTabVisible, load, setStage } = useHomeConfig()

// 状态栏安全区高度（custom 导航需自绘留白；H5 一般为 0）。
const statusBarHeight = ref(0)
try {
  statusBarHeight.value = uni.getSystemInfoSync().statusBarHeight || 0
} catch {
  /* 取不到则按 0 处理 */
}

// 悬浮模块（assistantFab / ticketNotify）走 overlay，不进流式内容（不加分隔条）。
const OVERLAY_TYPES: HomeModuleType[] = ['assistantFab', 'ticketNotify']
// Hero 与快捷入口前不加分隔条（原型 hero→快捷入口间无分隔，其后每个分区前有 8px 灰带）。
const NO_DIVIDER_BEFORE: HomeModuleType[] = ['hero', 'quickNav']

const flowModules = computed(() => modules.value.filter((m) => !OVERLAY_TYPES.includes(m.type)))
const overlayModules = computed(() => modules.value.filter((m) => OVERLAY_TYPES.includes(m.type)))

const isEmpty = computed(
  () => !loading.value && !loadError.value && flowModules.value.length === 0,
)

function showDivider(type: HomeModuleType): boolean {
  return !NO_DIVIDER_BEFORE.includes(type)
}

onLoad((query) => {
  const previewStage = toOperatingStage(query?.stage)
  if (previewStage) setStage(previewStage)
  load()
})
</script>

<template>
  <view class="home">
    <!-- 状态栏安全区留白（品牌色，与 Hero 衔接） -->
    <view class="home__statusbar" :style="{ height: statusBarHeight + 'px' }" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="home__loading">
      <view class="home__loading-hero" />
      <view class="home__loading-body">
        <Skeleton variant="card" :count="3" />
      </view>
    </view>

    <!-- 接口失败：可重试错误态 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('home.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 无模块：空态 -->
    <EmptyState v-else-if="isEmpty" :text="t('home.empty')" />

    <!-- 正常：按 sortOrder 渲染流式模块（分区间 8px 灰带分隔） -->
    <view v-else class="home__content">
      <template v-for="(m, i) in flowModules" :key="`${m.type}-${i}`">
        <view v-if="showDivider(m.type)" class="home__divider" />
        <HomeModuleHost :module="m" :lang="lang" />
      </template>

      <!-- 悬浮模块槽（assistantFab / ticketNotify）：US-029 / US-116 落地 -->
      <view class="home__overlays">
        <HomeModuleHost v-for="m in overlayModules" :key="m.type" :module="m" :lang="lang" />
      </view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.home {
  min-height: 100vh;
  background: $color-surface;
  /* 末尾留出原生 tabBar + 安全区高度，避免内容被底部导航遮挡 */
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$tabbar-height} + #{$space-4});

  &__statusbar {
    width: 100%;
    background: $gradient-brand;
  }

  &__loading-hero {
    height: rpx(200);
    background: $gradient-brand;
  }

  &__loading-body {
    padding: $space-5 $page-padding;
  }

  &__divider {
    height: rpx(8);
    background: $color-bg-page;
  }
}
</style>
