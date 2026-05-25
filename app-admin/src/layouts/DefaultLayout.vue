<script setup lang="ts">
/**
 * 后台主布局：左侧可折叠菜单 + 顶栏（折叠开关/语言/用户·角色·登出）+ 内容区（面包屑 + RouterView）。
 * 菜单 = 工作台 + 菜单注册表（ADMIN_MENUS），经 auth.hasMenu 按权限范围过滤；标签走 i18n（语言切换即时生效）。
 */
import { computed, h, type Component } from 'vue'
import { RouterView, useRoute, useRouter } from 'vue-router'
import {
  NLayout,
  NLayoutHeader,
  NLayoutSider,
  NLayoutContent,
  NMenu,
  NBreadcrumb,
  NBreadcrumbItem,
  NDropdown,
  NButton,
  NIcon,
  NAvatar,
  NTag,
  NSpace,
  type MenuOption,
  type DropdownOption,
} from 'naive-ui'
import { useI18n } from 'vue-i18n'
import MenuFoldIcon from '~icons/ri/menu-fold-line'
import MenuUnfoldIcon from '~icons/ri/menu-unfold-line'
import DashboardIcon from '~icons/ri/dashboard-line'
import TranslateIcon from '~icons/ri/translate-2'
import LogoutIcon from '~icons/ri/logout-box-r-line'
import UserIcon from '~icons/ri/user-line'
import { useAppStore } from '@/stores/app'
import { useAuthStore } from '@/stores/auth'
import { useConfirm } from '@/composables/useConfirm'
import { ADMIN_MENUS } from '@/config/admin-menus'
import type { Locale } from '@/i18n'

const appStore = useAppStore()
const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const confirm = useConfirm()

function renderIcon(icon: Component): () => ReturnType<typeof h> {
  return () => h(NIcon, null, { default: () => h(icon) })
}

// 菜单 = 工作台（始终可见） + 注册表中 auth.hasMenu 命中的模块；标签走 i18n。
const menuOptions = computed<MenuOption[]>(() => {
  const options: MenuOption[] = [
    { key: 'dashboard', label: t('menu.dashboard'), icon: renderIcon(DashboardIcon) },
  ]
  for (const menu of ADMIN_MENUS) {
    if (authStore.hasMenu(menu.code)) {
      options.push({
        key: menu.code,
        label: t(menu.labelKey),
        icon: renderIcon(menu.icon),
      })
    }
  }
  return options
})

const activeKey = computed<string>(() => (route.name as string | undefined) ?? 'dashboard')

function onMenuSelect(key: string): void {
  if (key !== route.name) void router.push({ name: key })
}

// 运营角色显示名：优先前端 i18n（语言切换即时），回退后端 roleLabel。
const roleText = computed(() => {
  const code = authStore.role
  if (!code) return ''
  const key = `role.${code}`
  const translated = t(key)
  return translated === key ? authStore.roleLabel : translated
})

// 面包屑：取 matched 中带 titleKey 的路由。
const breadcrumbs = computed(() =>
  route.matched
    .filter((item) => item.meta.titleKey)
    .map((item) => t(item.meta.titleKey as string)),
)

const collapsed = computed(() => appStore.sidebarCollapsed)

// 语言下拉
const localeOptions: DropdownOption[] = [
  { label: '中文', key: 'zh' },
  { label: 'English', key: 'en' },
]

function onLocaleSelect(key: string): void {
  appStore.setLocale(key as Locale)
}

// 用户下拉
const userOptions = computed<DropdownOption[]>(() => [
  {
    label: t('topbar.logout'),
    key: 'logout',
    icon: renderIcon(LogoutIcon),
  },
])

async function onUserSelect(key: string): Promise<void> {
  if (key === 'logout') {
    const ok = await confirm({ title: t('topbar.logout'), content: t('topbar.logoutConfirm') })
    if (!ok) return
    authStore.logout()
    void router.replace({ name: 'login' })
  }
}

const userName = computed(() => authStore.user?.name ?? '')
</script>

<template>
  <NLayout has-sider class="admin-layout">
    <NLayoutSider
      bordered
      collapse-mode="width"
      :collapsed="collapsed"
      :collapsed-width="64"
      :width="224"
      :native-scrollbar="false"
    >
      <div class="admin-layout__brand">
        <span v-if="!collapsed" class="admin-layout__brand-text">HICOOL 2026</span>
        <span v-else class="admin-layout__brand-mark">HC</span>
      </div>
      <NMenu
        :collapsed="collapsed"
        :collapsed-width="64"
        :options="menuOptions"
        :value="activeKey"
        @update:value="onMenuSelect"
      />
    </NLayoutSider>

    <NLayout>
      <NLayoutHeader bordered class="admin-header">
        <div class="admin-header__left">
          <NButton quaternary circle @click="appStore.toggleSidebar">
            <template #icon>
              <NIcon :component="collapsed ? MenuUnfoldIcon : MenuFoldIcon" />
            </template>
          </NButton>
        </div>
        <div class="admin-header__right">
          <NSpace align="center" :size="12">
            <NDropdown trigger="click" :options="localeOptions" @select="onLocaleSelect">
              <NButton quaternary>
                <template #icon>
                  <NIcon :component="TranslateIcon" />
                </template>
                {{ appStore.locale === 'en' ? 'English' : '中文' }}
              </NButton>
            </NDropdown>
            <NTag v-if="roleText" size="small" :bordered="false" type="primary" round>
              {{ roleText }}
            </NTag>
            <NDropdown trigger="click" :options="userOptions" @select="onUserSelect">
              <div class="admin-header__user">
                <NAvatar round :size="28">
                  <NIcon :component="UserIcon" />
                </NAvatar>
                <span class="admin-header__user-name">{{ userName }}</span>
              </div>
            </NDropdown>
          </NSpace>
        </div>
      </NLayoutHeader>

      <NLayoutContent class="admin-content">
        <NBreadcrumb class="admin-content__crumb">
          <NBreadcrumbItem>{{ t('breadcrumb.home') }}</NBreadcrumbItem>
          <NBreadcrumbItem v-for="(crumb, idx) in breadcrumbs" :key="idx">
            {{ crumb }}
          </NBreadcrumbItem>
        </NBreadcrumb>
        <div class="admin-content__body">
          <RouterView />
        </div>
      </NLayoutContent>
    </NLayout>
  </NLayout>
</template>

<style scoped>
.admin-layout {
  height: 100vh;
}

.admin-layout__brand {
  height: var(--header-height);
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  color: var(--brand-primary);
  border-bottom: 1px solid var(--divider);
}

.admin-layout__brand-text {
  font-size: 16px;
}

.admin-layout__brand-mark {
  font-size: 16px;
}

.admin-header {
  height: var(--header-height);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 var(--space-4);
}

.admin-header__user {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  cursor: pointer;
}

.admin-header__user-name {
  font-size: 14px;
  color: var(--text-title);
}

.admin-content {
  padding: var(--space-4);
  background: var(--bg-page);
}

.admin-content__crumb {
  margin-bottom: var(--space-4);
}

.admin-content__body {
  min-height: calc(100vh - var(--header-height) - var(--space-8) - 32px);
}
</style>
