<!--
  HICOOL 2026 · 隐私政策页 —— US-021
  1:1 还原 E:\AI\summit_html_codex\privacy.html（渐变顶栏「隐私政策」+ 八章正文）。
  从注册页（register-phone / register-email）的《隐私政策》链接 navigateTo 进入，AppNavBar 返回退回注册页。
  正文走共享组件 LegalContent + 静态数据 privacyDoc（@/data/legal）。
-->
<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { privacyDoc } from '@/data/legal'

const { t } = useI18n()
</script>

<template>
  <view class="legal-page">
    <AppNavBar :title="t('legal.privacyTitle')" />
    <LegalContent :sections="privacyDoc" />
  </view>
</template>

<style lang="scss" scoped>
.legal-page {
  min-height: 100vh;
  background: $color-surface;
}
</style>
