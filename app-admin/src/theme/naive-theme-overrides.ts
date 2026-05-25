/**
 * HICOOL 2026 · app-admin/ Naive UI 主题覆盖 —— 草案 v0.1
 * 决策 B：复用 app/ 同源品牌 token，仅通过 themeOverrides 注入主色/语义色/圆角/字体，
 *         不另起一套色板。详见 docs/design-system-spec.md §4。
 *
 * 用法（App.vue / main 入口）：
 *   <n-config-provider :theme-overrides="themeOverrides">
 *     <n-message-provider> <n-dialog-provider> ... </n-dialog-provider> </n-message-provider>
 *   </n-config-provider>
 */
import type { GlobalThemeOverrides } from 'naive-ui'
import { tokens } from './tokens'

export const themeOverrides: GlobalThemeOverrides = {
  common: {
    // 品牌主色及其交互态
    primaryColor: tokens.brandPrimary,
    primaryColorHover: tokens.brandPrimaryHover,
    primaryColorPressed: tokens.brandPrimaryPressed,
    primaryColorSuppl: tokens.brandPrimaryHover,

    // 语义色
    infoColor: tokens.info,
    infoColorHover: tokens.info,
    infoColorPressed: tokens.brandPrimaryPressed,
    successColor: tokens.success,
    successColorHover: tokens.success,
    warningColor: tokens.warning,
    warningColorHover: tokens.warning,
    errorColor: tokens.error,
    errorColorHover: tokens.error,

    // 文本
    textColorBase: tokens.textTitle,
    textColor1: tokens.textTitle,
    textColor2: tokens.textSecondary,
    textColor3: tokens.textTertiary,
    placeholderColor: tokens.textTertiary,

    // 表面 / 分割线
    bodyColor: tokens.bgPage,
    cardColor: tokens.surface,
    modalColor: tokens.surface,
    popoverColor: tokens.surface,
    dividerColor: tokens.divider,
    borderColor: tokens.divider,

    // 圆角 / 字体
    borderRadius: tokens.radiusBase,
    borderRadiusSmall: tokens.radiusSmall,
    fontFamily: tokens.fontFamily,
    fontSize: tokens.fontSize,
    fontSizeSmall: tokens.fontSizeSmall,
    fontSizeLarge: tokens.fontSizeLarge,
  },

  Button: {
    borderRadiusMedium: tokens.radiusBase,
    borderRadiusSmall: tokens.radiusSmall,
  },

  Card: {
    borderRadius: '12px', // 卡片与移动端 radius-md 对齐
    color: tokens.surface,
  },

  // 后台左侧菜单：选中态用品牌主色
  Menu: {
    itemTextColorActive: tokens.brandPrimary,
    itemTextColorActiveHover: tokens.brandPrimary,
    itemIconColorActive: tokens.brandPrimary,
    itemColorActive: 'rgba(79, 70, 229, 0.10)', // 主色 10% 底
    itemColorActiveHover: 'rgba(79, 70, 229, 0.14)',
  },

  DataTable: {
    thColor: tokens.bgSubtle,
    borderColor: tokens.divider,
  },
}

export default themeOverrides
