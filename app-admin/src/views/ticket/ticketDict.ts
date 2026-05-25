/**
 * 票种配置面板（US-087）的共享类型与工具（独立 .ts，避免从 .vue export 在 vue-tsc 下易碎）。
 * 提供空白票种构造、默认票面主题、角色选项 key 映射，供 TicketTypesPanel 复用。
 */
import type { AdminTicketTheme, AdminTicketType, TicketRoleCode } from '@/types'
import { emptyLangText } from '@/utils/lang'

/** 默认票面主题（新建票种初值；对齐品牌色 token）。 */
export function defaultTheme(): AdminTicketTheme {
  return {
    primary: '#4f46e5',
    gradient: ['#4f46e5', '#7c3aed'],
    textColor: '#ffffff',
    badgeColor: '#facc15',
  }
}

/** 空白票种（新增抽屉初值）。 */
export function blankTicketType(): AdminTicketType {
  return {
    id: '',
    name: emptyLangText(),
    code: '',
    supplierTicketCode: '',
    description: emptyLangText(),
    benefits: [],
    theme: defaultTheme(),
    defaultRoleCode: 'audience',
    enabled: true,
    sortOrder: 0,
  }
}

/** 深拷贝单个票种（编辑抽屉打开时隔离引用，避免直接改 store 列表项）。 */
export function cloneTicketType(item: AdminTicketType): AdminTicketType {
  return {
    ...item,
    name: { ...item.name },
    description: { ...item.description },
    benefits: item.benefits.map((b) => ({ ...b })),
    theme: { ...item.theme, gradient: [...item.theme.gradient] as [string, string] },
  }
}

/** 默认映射角色候选（i18n label key 见 ticket.roleOptions.*）。 */
export const ROLE_CODES: TicketRoleCode[] = ['audience', 'guest', 'exhibitor', 'staff']
