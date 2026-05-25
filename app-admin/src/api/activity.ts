/**
 * 活动域字典 api（后台 · US-086 分舞台 / 议程分类管理）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端活动域写接口（hc_stage / hc_agenda_category）：
 *  - 元信息  ：GET      /admin/activity/dict/meta
 *  - 分舞台  ：GET/PUT  /admin/activity/stages
 *  - 议程分类：GET/PUT  /admin/activity/agenda-categories
 * mock 用进程内可变 store 模拟持久化：保存即【替换为新数组】（不可变更新）并刷新 version，
 * 读取一律返回深拷贝（隔离 store 内部引用）并按 sortOrder 升序。
 * 初值镜像 C 侧 app/mock/activity.mock.ts 的 stages / categories，保证后台录入形态 = 前台消费契约。
 */
import { http } from '@/utils/request'
import type { ActivityDictMeta, ActivityDictSaveResult, AdminAgendaCategory, AdminStage } from '@/types'

/** 深拷贝（读取出参用，隔离 mock store 内部引用）。 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/** 生成版本号：yyyy.MM.dd-N（N 为当日保存序号，控制前台缓存失效）。 */
function nextVersion(prev: string): string {
  const now = new Date()
  const day = `${now.getFullYear()}.${String(now.getMonth() + 1).padStart(2, '0')}.${String(
    now.getDate(),
  ).padStart(2, '0')}`
  const seq = prev.startsWith(day) ? Number(prev.slice(day.length + 1) || '0') + 1 : 1
  return `${day}-${seq}`
}

/** mock 初始分舞台（镜像 C 侧 stages；remark 为后台超集字段，初值空）。 */
const initialStages: AdminStage[] = [
  { id: 's1', name: { zh: '主论坛', en: 'Main Forum' }, sortOrder: 1, enabled: true, remark: '' },
  { id: 's2', name: { zh: 'HICOOL会客厅(B1)', en: 'HICOOL Lounge (B1)' }, sortOrder: 2, enabled: true, remark: '' },
  { id: 's3', name: { zh: '人工智能分舞台(1)', en: 'AI Stage (1)' }, sortOrder: 3, enabled: true, remark: '' },
  { id: 's4', name: { zh: '人工智能分舞台(2)', en: 'AI Stage (2)' }, sortOrder: 4, enabled: true, remark: '' },
  { id: 's5', name: { zh: '产业合作分舞台', en: 'Industry Cooperation Stage' }, sortOrder: 5, enabled: true, remark: '' },
  { id: 's6', name: { zh: '创投对接舞台(1)', en: 'VC Matchmaking Stage (1)' }, sortOrder: 6, enabled: true, remark: '' },
  { id: 's7', name: { zh: '创投对接舞台(2)', en: 'VC Matchmaking Stage (2)' }, sortOrder: 7, enabled: true, remark: '' },
  { id: 's8', name: { zh: '海外创新舞台', en: 'Overseas Innovation Stage' }, sortOrder: 8, enabled: true, remark: '' },
  { id: 's9', name: { zh: '国际人才招聘市集', en: 'Intl Talent Recruitment Fair' }, sortOrder: 9, enabled: true, remark: '' },
  { id: 's10', name: { zh: '港澳创新分舞台', en: 'HK & Macao Innovation Stage' }, sortOrder: 10, enabled: true, remark: '' },
  { id: 's11', name: { zh: '青年创业梦想计划分舞台', en: 'Youth Entrepreneurship Stage' }, sortOrder: 11, enabled: true, remark: '' },
  { id: 's12', name: { zh: '闭门会', en: 'Closed-door Session' }, sortOrder: 12, enabled: true, remark: '内部闭门，不对外开放报名。' },
  { id: 's13', name: { zh: 'HICOOL科技文化消费节', en: 'HICOOL Tech & Culture Festival' }, sortOrder: 13, enabled: true, remark: '' },
  { id: 's14', name: { zh: '产业合作分舞台2(B1)', en: 'Industry Cooperation Stage 2 (B1)' }, sortOrder: 14, enabled: false, remark: '本届暂未启用。' },
]

/** mock 初始议程分类（镜像 C 侧 categories c1-c6）。 */
const initialCategories: AdminAgendaCategory[] = [
  { id: 'c1', name: { zh: '主旨演讲', en: 'Keynote' }, sortOrder: 1, enabled: true },
  { id: 'c2', name: { zh: '圆桌对话', en: 'Panel' }, sortOrder: 2, enabled: true },
  { id: 'c3', name: { zh: '项目路演', en: 'Pitch' }, sortOrder: 3, enabled: true },
  { id: 'c4', name: { zh: '致辞', en: 'Address' }, sortOrder: 4, enabled: true },
  { id: 'c5', name: { zh: '演讲', en: 'Talk' }, sortOrder: 5, enabled: true },
  { id: 'c6', name: { zh: '其他', en: 'Other' }, sortOrder: 6, enabled: true },
]

/** 进程内可变 store（mock 持久化模拟）。每次保存替换为新数组（不可变更新）。 */
const store: {
  version: string
  stages: AdminStage[]
  categories: AdminAgendaCategory[]
} = {
  version: '2026.05.24-1',
  stages: clone(initialStages),
  categories: clone(initialCategories),
}

function bumpVersion(): ActivityDictSaveResult {
  store.version = nextVersion(store.version)
  return { version: store.version }
}

/** 字典元信息（版本号），供页头展示。 */
export function getActivityDictMeta(): Promise<ActivityDictMeta> {
  return http<ActivityDictMeta>({
    url: '/admin/activity/dict/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

/** 读取分舞台列表（按 sortOrder 升序）。 */
export function getStages(): Promise<AdminStage[]> {
  return http<AdminStage[]>({
    url: '/admin/activity/stages',
    mock: () => clone(store.stages).sort((a, b) => a.sortOrder - b.sortOrder),
  })
}

/** 保存分舞台列表（整表覆盖，刷新 version）。 */
export function saveStages(items: AdminStage[]): Promise<ActivityDictSaveResult> {
  return http<ActivityDictSaveResult>({
    url: '/admin/activity/stages',
    method: 'PUT',
    data: { items },
    loading: true,
    mock: () => {
      store.stages = clone(items)
      return bumpVersion()
    },
  })
}

/** 读取议程分类列表（按 sortOrder 升序）。 */
export function getAgendaCategories(): Promise<AdminAgendaCategory[]> {
  return http<AdminAgendaCategory[]>({
    url: '/admin/activity/agenda-categories',
    mock: () => clone(store.categories).sort((a, b) => a.sortOrder - b.sortOrder),
  })
}

/** 保存议程分类列表（整表覆盖，刷新 version）。 */
export function saveAgendaCategories(
  items: AdminAgendaCategory[],
): Promise<ActivityDictSaveResult> {
  return http<ActivityDictSaveResult>({
    url: '/admin/activity/agenda-categories',
    method: 'PUT',
    data: { items },
    loading: true,
    mock: () => {
      store.categories = clone(items)
      return bumpVersion()
    },
  })
}
