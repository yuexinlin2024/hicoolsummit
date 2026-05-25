<script setup lang="ts">
/**
 * 模块占位页：菜单框架已就绪，对应运营模块由后续 story（US-084~099）替换为真实页面。
 * 模块名取当前路由 meta.titleKey（i18n），保证语言切换即时生效。
 */
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { NCard, NResult } from 'naive-ui'
import { useI18n } from 'vue-i18n'

const route = useRoute()
const { t } = useI18n()

const moduleName = computed(() =>
  route.meta.titleKey ? t(route.meta.titleKey as string) : '',
)
</script>

<template>
  <NCard class="module-placeholder">
    <NResult
      status="info"
      :title="moduleName ? `${moduleName} · ${t('placeholder.title')}` : t('placeholder.title')"
      :description="t('placeholder.desc')"
    />
  </NCard>
</template>

<style scoped>
.module-placeholder {
  border-radius: var(--radius-md);
}
</style>
