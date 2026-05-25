<script setup lang="ts">
import { computed } from 'vue'
import { NCard, NGrid, NGi, NStatistic, NSpace, NTag, NButton, NEmpty } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { ADMIN_MENUS } from '@/config/admin-menus'

const { t } = useI18n()
const authStore = useAuthStore()

const userName = computed(() => authStore.user?.name ?? '')

const roleText = computed(() => {
  const code = authStore.role
  if (!code) return '-'
  const key = `role.${code}`
  const translated = t(key)
  return translated === key ? authStore.roleLabel || '-' : translated
})

/** 可见模块（菜单级权限驱动）。 */
const visibleMenus = computed(() =>
  ADMIN_MENUS.filter((menu) => authStore.hasMenu(menu.code)).map((menu) => ({
    code: menu.code,
    label: t(menu.labelKey),
  })),
)

const envName = computed(() => import.meta.env.VITE_APP_ENV || 'development')

/** 按钮级权限演示：每个按钮按其全限定权限码 canAction 决定可用 / 禁用。 */
const demoButtons: { code: string; labelKey: string }[] = [
  { code: 'cms.save', labelKey: 'dashboard.demoSaveCms' },
  { code: 'exhibitor.audit', labelKey: 'dashboard.demoAuditExhibitor' },
  { code: 'invite.export', labelKey: 'dashboard.demoExportInvite' },
  { code: 'system.manage', labelKey: 'dashboard.demoManageSystem' },
]
</script>

<template>
  <NSpace vertical :size="16">
    <NCard :title="t('dashboard.welcome', { name: userName })">
      <NSpace align="center" :size="12">
        <span class="dashboard__hint">{{ t('dashboard.ready') }}</span>
        <NTag type="primary" :bordered="false" round size="small">{{ roleText }}</NTag>
      </NSpace>
    </NCard>

    <NGrid :cols="3" :x-gap="16" responsive="screen">
      <NGi>
        <NCard>
          <NStatistic :label="t('dashboard.statRole')" :value="roleText" />
        </NCard>
      </NGi>
      <NGi>
        <NCard>
          <NStatistic :label="t('dashboard.statMenu')" :value="visibleMenus.length" />
        </NCard>
      </NGi>
      <NGi>
        <NCard>
          <NStatistic :label="t('dashboard.statEnv')" :value="envName" />
        </NCard>
      </NGi>
    </NGrid>

    <NCard :title="t('dashboard.permMenus')">
      <NSpace v-if="visibleMenus.length" :size="8" wrap>
        <NTag v-for="menu in visibleMenus" :key="menu.code" :bordered="false" round>
          {{ menu.label }}
        </NTag>
      </NSpace>
      <NEmpty v-else :description="t('common.empty')" />
    </NCard>

    <NCard :title="t('dashboard.permActions')">
      <p class="dashboard__hint dashboard__hint--mb">{{ t('dashboard.permActionsHint') }}</p>
      <NSpace :size="12" wrap>
        <NButton
          v-for="btn in demoButtons"
          :key="btn.code"
          type="primary"
          :disabled="!authStore.canAction(btn.code)"
        >
          {{ t(btn.labelKey) }}
        </NButton>
      </NSpace>
    </NCard>
  </NSpace>
</template>

<style scoped>
.dashboard__hint {
  margin: 0;
  color: var(--text-secondary);
}

.dashboard__hint--mb {
  margin-bottom: var(--space-4);
}
</style>
