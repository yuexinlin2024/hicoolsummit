<!--
  HICOOL 2026 · HomeModuleHost —— 首页模块分发器（US-024 骨架 / US-025 起逐步落地）

  首页按已解析模块列表（合并阶段覆盖 + 过滤显隐 + 排序，见 utils/homeModule）逐个渲染，
  本组件按 module.type 分发到对应模块组件。uni-app 多端（含微信小程序）下用 v-if 链分发
  比动态 <component :is> 更稳；判别联合在 v-if 条件下收窄 module.data 到对应类型。

  已落地：hero / quickNav（US-025）、highlights / impact（US-026）、summitFormat / guests（US-027）、
          media / sponsors / partners（US-028）、assistantFab 浮球（US-029）、ticketNotify 横幅（US-116）。
  首页 11 模块已全部落地；v-if 链穷尽判别联合后，v-else 仅作防御性兜底（不访问 module.*，见 US-028 教训）。
  各子 story 的真实模块组件均已替换占位（lang 已透传，便于多语言取值）。
-->
<template>
  <!-- Hero 头图（US-025） -->
  <HomeHero v-if="module.type === 'hero'" :data="module.data" :lang="lang" />

  <!-- 快捷入口（US-025） -->
  <HomeQuickNav v-else-if="module.type === 'quickNav'" :data="module.data" :lang="lang" />

  <!-- 峰会亮点（US-026） -->
  <HomeHighlights v-else-if="module.type === 'highlights'" :data="module.data" :lang="lang" />

  <!-- 峰会影响力（US-026） -->
  <HomeImpact v-else-if="module.type === 'impact'" :data="module.data" :lang="lang" />

  <!-- 峰会活动（US-027） -->
  <HomeSummitFormat
    v-else-if="module.type === 'summitFormat'"
    :data="module.data"
    :lang="lang"
  />

  <!-- 峰会嘉宾（US-027） -->
  <HomeGuests v-else-if="module.type === 'guests'" :data="module.data" :lang="lang" />

  <!-- 媒体报道（US-028） -->
  <HomeMedia v-else-if="module.type === 'media'" :data="module.data" :lang="lang" />

  <!-- 荣誉赞助（US-028） -->
  <HomeSponsors v-else-if="module.type === 'sponsors'" :data="module.data" :lang="lang" />

  <!-- 合作伙伴（US-028） -->
  <HomePartners v-else-if="module.type === 'partners'" :data="module.data" :lang="lang" />

  <!-- AI 助手浮球（US-029；悬浮模块，由 index.vue 的 home__overlays 槽渲染） -->
  <HomeAssistantFab
    v-else-if="module.type === 'assistantFab'"
    :data="module.data"
    :lang="lang"
  />

  <!-- 领票通知横幅（US-116；悬浮模块，由 index.vue 的 home__overlays 槽渲染） -->
  <HomeTicketNotify
    v-else-if="module.type === 'ticketNotify'"
    :data="module.data"
    :lang="lang"
  />

  <!--
    防御性兜底：v-if 链已穷尽全部 11 个 module.type（module 在此收窄为 never）；
    保留 v-else 仅兜底未知运行时类型，不访问 module.*（见 US-028 教训）。
  -->
  <view v-else />
</template>

<script setup lang="ts">
import HomeHero from './HomeHero.vue'
import HomeQuickNav from './HomeQuickNav.vue'
import HomeHighlights from './HomeHighlights.vue'
import HomeImpact from './HomeImpact.vue'
import HomeSummitFormat from './HomeSummitFormat.vue'
import HomeGuests from './HomeGuests.vue'
import HomeMedia from './HomeMedia.vue'
import HomeSponsors from './HomeSponsors.vue'
import HomePartners from './HomePartners.vue'
import HomeAssistantFab from './HomeAssistantFab.vue'
import HomeTicketNotify from './HomeTicketNotify.vue'
import type { HomeModule, Lang } from '@/types'

interface Props {
  module: HomeModule
  /** 当前语言，透传给模块组件做 pickText。 */
  lang: Lang
}

defineProps<Props>()
</script>
