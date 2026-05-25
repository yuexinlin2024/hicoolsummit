/** 合作域 baseline mock（4 入口配置 + 统一提交）。 */
import type {
  CooperationEntry,
  CooperationSubmitParams,
  CooperationSubmitResult,
} from '@/types'
import { clone, failIfErrorScenario, isScenario } from './_shared'

/**
 * 合作入口配置（默认后台配置 = cooperation.html 原型四入口文案/排序）。
 * 文案为 CMS 驱动的默认值（zh/en），icon 走 Icon.vue 语义名（briefcase/users/target/star）。
 * link 指向各申请页（US-066/067），未建时由 navigateToLink 优雅降级为「敬请期待」。
 */
const entries: CooperationEntry[] = [
  {
    type: 'become_exhibitor',
    title: { zh: '成为峰会展商', en: 'Become an Exhibitor' },
    desc: { zh: '申请展位，展示您的产品与服务', en: 'Apply for a booth to showcase your products and services' },
    icon: 'briefcase',
    link: '/pages/cooperation/exhibitor',
    visible: true,
    sortOrder: 1,
  },
  {
    type: 'roadshow',
    title: { zh: '参加项目路演', en: 'Join the Roadshow' },
    desc: { zh: '展示项目，对接投资人与合作伙伴', en: 'Pitch your project to investors and partners' },
    icon: 'users',
    link: '/pages/cooperation/roadshow',
    visible: true,
    sortOrder: 2,
  },
  {
    type: 'product',
    title: { zh: '发布新产品', en: 'Launch a New Product' },
    desc: { zh: '在峰会上发布新产品，获取曝光', en: 'Debut your new product at the summit for exposure' },
    icon: 'target',
    link: '/pages/cooperation/product',
    visible: true,
    sortOrder: 3,
  },
  {
    type: 'sponsor',
    title: { zh: '成为合作伙伴', en: 'Become a Partner' },
    desc: { zh: '赞助峰会，提升品牌影响力', en: 'Sponsor the summit to boost your brand influence' },
    icon: 'star',
    link: '/pages/cooperation/sponsor',
    visible: true,
    sortOrder: 4,
  },
]

export function cooperationEntriesMock(): CooperationEntry[] {
  failIfErrorScenario('合作入口加载失败，请稍后重试')
  if (isScenario('empty')) return []
  return clone(entries)
    .filter((e) => e.visible)
    .sort((a, b) => a.sortOrder - b.sortOrder)
}

export function submitCooperationMock(_params: CooperationSubmitParams): CooperationSubmitResult {
  return { success: true, message: { zh: '提交成功，我们会尽快与您联系。', en: 'Submitted, we will contact you soon.' } }
}
