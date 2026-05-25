/**
 * HICOOL 2026 · app-admin/ 共享品牌 token —— 草案 v0.1
 * 决策 B：app-admin 与 app/ 共享同源品牌 token，组件层用 Naive UI。
 * 数值与 docs/design-system-spec.md §1 / app/uni.scss 保持一致（改动需两端同步）。
 */

export const tokens = {
  // 品牌
  brandPrimary: '#4f46e5',
  brandPrimaryHover: '#6366f1', // 主色提亮（hover）
  brandPrimaryPressed: '#4338ca', // 主色压暗（pressed/active）
  brandSecondary: '#7c3aed',
  brandAccent: '#2563eb',
  gradientBrand: 'linear-gradient(135deg, #4f46e5 0%, #7c3aed 50%, #2563eb 100%)',

  // 文本
  textTitle: '#111827',
  textSecondary: '#6b7280',
  textTertiary: '#9ca3af',
  textInverse: '#ffffff',

  // 表面 / 背景
  bgPage: '#f3f4f6',
  bgSubtle: '#f9fafb',
  surface: '#ffffff',
  divider: '#e5e7eb',

  // 语义
  success: '#10b981',
  warning: '#f59e0b',
  error: '#ef4444',
  info: '#2563eb',

  // 字体
  fontFamily:
    "system-ui, -apple-system, 'PingFang SC', 'Helvetica Neue', sans-serif",

  // 圆角（桌面密度：比移动端略小，避免过度圆润）
  radiusBase: '8px',
  radiusSmall: '6px',

  // 字号（桌面 px）
  fontSize: '14px',
  fontSizeSmall: '13px',
  fontSizeLarge: '16px',
} as const

export type Tokens = typeof tokens
