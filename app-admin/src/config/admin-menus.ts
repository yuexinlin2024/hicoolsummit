/**
 * 后台菜单注册表（前端权威的「展示层」目录：码 → 路由 / 图标 / i18n 标签）。
 *
 * - 菜单【码】与后端 `App\Domain\Admin\AdminMenu` 常量一一对应（决定显隐 / 按钮权限 / 路由 name / 权限码前缀）；
 * - 菜单【标签】走前端 i18n（labelKey），保证语言切换即时生效，不依赖后端 `permissions.menus[].label`
 *   （后端标签仅作未登记码的兜底）；后端 `permissions` 只决定【哪些】菜单 / 按钮可见。
 * - 定义顺序 = 左侧菜单排序，对齐后端 AdminMenu::MENUS。
 */
import type { Component } from 'vue'
import HomeIcon from '~icons/ri/home-4-line'
import ActivityIcon from '~icons/ri/calendar-event-line'
import TicketIcon from '~icons/ri/ticket-2-line'
import ExhibitorIcon from '~icons/ri/store-2-line'
import CooperationIcon from '~icons/ri/briefcase-line'
import SocialIcon from '~icons/ri/contacts-line'
import InviteIcon from '~icons/ri/mail-send-line'
import NotifyIcon from '~icons/ri/notification-3-line'
import VenueIcon from '~icons/ri/map-pin-line'
import StatsIcon from '~icons/ri/bar-chart-box-line'
import SystemIcon from '~icons/ri/shield-keyhole-line'

/** 后台菜单码（= 后端 AdminMenu 常量 = 路由 name = 权限码前缀）。 */
export const ADMIN_MENU = {
  CMS: 'cms',
  ACTIVITY: 'activity',
  TICKET: 'ticket',
  EXHIBITOR: 'exhibitor',
  COOPERATION: 'cooperation',
  SOCIAL: 'social',
  INVITE: 'invite',
  NOTIFY: 'notify',
  VENUE: 'venue',
  STATS: 'stats',
  SYSTEM: 'system',
} as const

export type AdminMenuCode = (typeof ADMIN_MENU)[keyof typeof ADMIN_MENU]

export interface AdminMenuEntry {
  /** 菜单码（= 路由 name = 权限码前缀） */
  code: AdminMenuCode
  /** 左侧菜单 / 面包屑 i18n key */
  labelKey: string
  /** 菜单图标 */
  icon: Component
}

/** 菜单注册表（定义顺序 = 左侧菜单排序）。后续 US-084~099 用真实页面替换各码对应路由的 component。 */
export const ADMIN_MENUS: AdminMenuEntry[] = [
  { code: ADMIN_MENU.CMS, labelKey: 'menu.cms', icon: HomeIcon },
  { code: ADMIN_MENU.ACTIVITY, labelKey: 'menu.activity', icon: ActivityIcon },
  { code: ADMIN_MENU.TICKET, labelKey: 'menu.ticket', icon: TicketIcon },
  { code: ADMIN_MENU.EXHIBITOR, labelKey: 'menu.exhibitor', icon: ExhibitorIcon },
  { code: ADMIN_MENU.COOPERATION, labelKey: 'menu.cooperation', icon: CooperationIcon },
  { code: ADMIN_MENU.SOCIAL, labelKey: 'menu.social', icon: SocialIcon },
  { code: ADMIN_MENU.INVITE, labelKey: 'menu.invite', icon: InviteIcon },
  { code: ADMIN_MENU.NOTIFY, labelKey: 'menu.notify', icon: NotifyIcon },
  { code: ADMIN_MENU.VENUE, labelKey: 'menu.venue', icon: VenueIcon },
  { code: ADMIN_MENU.STATS, labelKey: 'menu.stats', icon: StatsIcon },
  { code: ADMIN_MENU.SYSTEM, labelKey: 'menu.system', icon: SystemIcon },
]

/** 各菜单可用操作码（与后端 AdminMenu::MENUS 的 actions 对齐），供 mock 构造权限范围。 */
export const MENU_ACTIONS: Record<AdminMenuCode, string[]> = {
  cms: ['view', 'save'],
  activity: ['view', 'save', 'delete'],
  ticket: ['view', 'save'],
  exhibitor: ['view', 'audit', 'sync', 'bind'],
  cooperation: ['view', 'audit', 'assign', 'save'],
  social: ['view', 'handle', 'save'],
  invite: ['view', 'relate', 'export'],
  notify: ['view', 'send'],
  venue: ['view', 'save'],
  stats: ['view', 'export'],
  system: ['view', 'manage'],
}

/** 组合「菜单.操作」为全限定权限码（如 ticket + save → ticket.save），与后端 AdminMenu::qualify 一致。 */
export function qualify(menu: string, action: string): string {
  return `${menu}.${action}`
}
