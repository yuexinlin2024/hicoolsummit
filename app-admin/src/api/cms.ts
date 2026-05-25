/**
 * 首页 CMS api（后台 · US-084 阶段 / Hero / 快捷入口）。页面 / store 只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端 CMS 写接口（US-022 读契约）：
 *  - 阶段     ：GET/PUT  /admin/cms/stage
 *  - Hero     ：GET/PUT  /admin/cms/hero
 *  - 快捷入口  ：GET/PUT  /admin/cms/quick-nav
 *  - 图片上传  ：POST     /admin/cms/upload（真实为 multipart；mock 直接返回 CDN URL）
 *  - 版本      ：GET      /admin/cms/meta
 * mock 用进程内可变 store 模拟持久化：保存即【替换为新对象】（不可变更新）并刷新 version，
 * 读取一律返回深拷贝，避免页面拿到 store 内部引用造成的隐式联动。
 */
import { http } from '@/utils/request'
import type {
  AssistantFabConfig,
  BottomNavItem,
  CmsMeta,
  CmsSaveResult,
  GuestsConfig,
  HeroConfig,
  HighlightsConfig,
  ImpactConfig,
  MediaConfig,
  PartnersConfig,
  QuickNavItem,
  SponsorsConfig,
  StageConfig,
  SummitFormatConfig,
  TicketNotifyConfig,
} from '@/types'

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

/** mock 初始数据（镜像 C 侧 app/mock/cms.mock.ts 的 hero / quickNav + 招募期阶段）。 */
const initialStage: StageConfig = {
  stage: 'recruitment',
  effectiveAt: '',
  remark: '招募期：开放报名、购票与活动报名主链路。',
}

const initialHero: HeroConfig = {
  visible: true,
  data: {
    title: { zh: 'HICOOL 2026 全球创业者峰会', en: 'HICOOL 2026 Global Entrepreneurship Summit' },
    subtitle: { zh: 'GLOBAL ENTREPRENEUR SUMMIT', en: 'GLOBAL ENTREPRENEUR SUMMIT' },
    date: { zh: '2026年8月18日 - 19日', en: 'Aug 18-19, 2026' },
    location: { zh: '中国·北京 国家会议中心', en: 'CNCC, Beijing, China' },
    background: 'linear-gradient(135deg,#4f46e5,#7c3aed)',
    decorImage: '',
    cta: { text: { zh: '预约提醒', en: 'Notify me' }, link: '/pages/ticket/ticket', visible: false },
  },
  overrides: {
    promotion: {
      data: {
        title: {
          zh: '抢先预约 · HICOOL 2026 全球创业者峰会即将开启全球招募与早鸟通道',
          en: 'Save the date · HICOOL 2026 — early-bird and global recruitment opening soon',
        },
        cta: { text: { zh: '预约提醒', en: 'Notify me' }, link: '/pages/ticket/ticket', visible: true },
      },
    },
    sprint: {
      data: {
        title: { zh: '倒计时 · 峰会即将开幕', en: 'Final countdown · Summit starts soon' },
      },
    },
  },
}

const initialQuickNav: QuickNavItem[] = [
  { id: 'qn1', icon: 'ticket', label: { zh: '我的门票', en: 'My Ticket' }, link: '/pages/ticket/my-ticket', sortOrder: 1, visible: true },
  { id: 'qn2', icon: 'calendar', label: { zh: '日程', en: 'Schedule' }, link: '/pages/schedule/schedule', sortOrder: 2, visible: true },
  { id: 'qn3', icon: 'shop', label: { zh: '展商', en: 'Exhibitors' }, link: '/pages/exhibitor/exhibitor', sortOrder: 3, visible: true },
  { id: 'qn4', icon: 'map', label: { zh: '场馆', en: 'Venue' }, link: '/pages/venue/venue', sortOrder: 4, visible: true },
  { id: 'qn5', icon: 'gift', label: { zh: '集章', en: 'Stamps' }, link: '/pages/ticket/stamp', sortOrder: 5, visible: true },
]

const initialHighlights: HighlightsConfig = {
  visible: true,
  data: {
    items: [
      { id: 'hl1', title: { zh: '资深产业专家观点分享', en: 'Insights from industry experts' }, desc: { zh: '邀请国内外专家学者、产业领袖、投资大咖现场分享前沿科技洞察。', en: 'Scholars, leaders and investors share frontier tech insights.' }, image: '', sortOrder: 1, visible: true },
      { id: 'hl2', title: { zh: '科创未来之星汇聚一堂', en: 'Rising tech stars gather' }, desc: { zh: '', en: '' }, image: '', sortOrder: 2, visible: true },
      { id: 'hl3', title: { zh: '创业生态资源精准匹配', en: 'Precise ecosystem matching' }, desc: { zh: '头部企业发布应用场景需求，实现创新技术与产业应用精准对接。', en: 'Leading enterprises post real demand for precise tech-to-industry matching.' }, image: '', sortOrder: 3, visible: true },
      { id: 'hl4', title: { zh: '系列配套活动精彩呈现', en: 'A series of vibrant side events' }, desc: { zh: '校友欢聚之夜、科技文化消费节、人才北京行等丰富配套活动。', en: 'Alumni night, tech festival and talent tours.' }, image: '', sortOrder: 4, visible: true },
    ],
  },
  overrides: {},
}

const initialImpact: ImpactConfig = {
  visible: true,
  data: {
    note: { zh: 'HICOOL 全球创业者峰会已成功举办 6 届，吸引来自百余个国家和地区的 2,000 余家展商参展。', en: 'The HICOOL Global Entrepreneur Summit has been held 6 times, drawing 2,000+ exhibitors from 100+ countries.' },
    stats: [
      { id: 'st1', value: '40,000㎡', label: { zh: '总面积', en: 'Total area' }, sortOrder: 1, visible: true },
      { id: 'st2', value: '500+', label: { zh: '优秀展商', en: 'Exhibitors' }, sortOrder: 2, visible: true },
      { id: 'st3', value: '50,000+', label: { zh: '峰会观众', en: 'Visitors' }, sortOrder: 3, visible: true },
      { id: 'st4', value: '1,000+', label: { zh: '投资机构', en: 'Investors' }, sortOrder: 4, visible: true },
      { id: 'st5', value: '1000+', label: { zh: '合作媒体', en: 'Media partners' }, sortOrder: 5, visible: true },
      { id: 'st6', value: '120+', label: { zh: '同期活动', en: 'Side events' }, sortOrder: 6, visible: true },
    ],
    tracks: [
      { id: 'tk1', text: { zh: '集成电路 / 量子信息', en: 'ICs / Quantum Info' }, sortOrder: 1, visible: true },
      { id: 'tk2', text: { zh: '人工智能 / 机器人', en: 'AI / Robotics' }, sortOrder: 2, visible: true },
      { id: 'tk3', text: { zh: '区块链 / 金融科技', en: 'Blockchain / Fintech' }, sortOrder: 3, visible: true },
      { id: 'tk4', text: { zh: '医药健康 / 脑机接口', en: 'Healthcare / BCI' }, sortOrder: 4, visible: true },
    ],
  },
  overrides: {},
}

const initialSummitFormat: SummitFormatConfig = {
  visible: true,
  data: {
    tabs: [
      {
        id: 'sf1',
        name: { zh: '10大展区', en: '10 Expo Zones' },
        display: 'list',
        note: { zh: '', en: '' },
        items: [
          { id: 'sfi1', title: { zh: 'HICOOL获奖项目展区', en: 'Award-Winning Projects Zone' }, sortOrder: 1, visible: true },
          { id: 'sfi2', title: { zh: '国际创投机构展区', en: 'Global VC Zone' }, sortOrder: 2, visible: true },
          { id: 'sfi3', title: { zh: '世界一流高校展区', en: 'Top Universities Zone' }, sortOrder: 3, visible: true },
        ],
      },
      {
        id: 'sf2',
        name: { zh: '特色互动空间', en: 'Interactive Spaces' },
        display: 'tags',
        note: { zh: '聚焦创新创业人群的多元化需求，打造多层次交流平台。', en: 'Multi-level networking platforms for diverse innovation needs.' },
        items: [
          { id: 'sfi4', title: { zh: '新消费市集', en: 'New Consumer Market' }, sortOrder: 1, visible: true },
          { id: 'sfi5', title: { zh: '投资人休息区', en: 'Investor Lounge' }, sortOrder: 2, visible: true },
          { id: 'sfi6', title: { zh: '出海沙龙', en: 'Going-Global Salon' }, sortOrder: 3, visible: true },
        ],
      },
    ],
    venueMap: { image: '', link: '/pages/venue/venue-nav' },
  },
  overrides: {},
}

const initialGuests: GuestsConfig = {
  visible: true,
  data: {
    items: [
      { id: 'g1', name: { zh: '张未来', en: 'Zhang Future' }, avatar: '', company: { zh: '某科技集团', en: 'A Tech Group' }, title: { zh: '董事长', en: 'Chairman' }, sortOrder: 1, visible: true },
      { id: 'g2', name: { zh: '李远见', en: 'Li Vision' }, avatar: '', company: { zh: '远见资本', en: 'Vision Capital' }, title: { zh: '管理合伙人', en: 'Managing Partner' }, sortOrder: 2, visible: true },
      { id: 'g3', name: { zh: '王创新', en: 'Wang Innovate' }, avatar: '', company: { zh: '', en: '' }, title: { zh: '', en: '' }, sortOrder: 3, visible: true },
    ],
  },
  overrides: {},
}

const initialMedia: MediaConfig = {
  visible: true,
  data: {
    stats: [
      { id: 'mst1', value: '80M+', label: { zh: '全网曝光', en: 'Impressions' }, sortOrder: 1, visible: true },
      { id: 'mst2', value: '5.5M+', label: { zh: '活跃观看', en: 'Active views' }, sortOrder: 2, visible: true },
      { id: 'mst3', value: '1000+', label: { zh: '媒体关注', en: 'Media attention' }, sortOrder: 3, visible: true },
    ],
    cards: [
      { id: 'mc1', title: { zh: '新闻联播报道回顾', en: 'CCTV news coverage' }, image: '', desc: { zh: '', en: '' }, link: 'https://example.com/news/1', video: true, sortOrder: 1, visible: true },
      { id: 'mc2', title: { zh: '点亮全球', en: 'Lighting up the world' }, image: '', desc: { zh: 'HICOOL 峰会宣传视频登陆纽约、伦敦、巴黎等全球主要创新城市。', en: 'HICOOL promo videos lit up New York, London, Paris and other global hubs.' }, link: '', video: false, sortOrder: 2, visible: true },
    ],
  },
  overrides: {},
}

const initialSponsors: SponsorsConfig = {
  visible: true,
  data: {
    logos: [
      { id: 'sp1', name: { zh: '赞助商 A', en: 'Sponsor A' }, logo: '', link: 'https://example.com', sortOrder: 1, visible: true },
      { id: 'sp2', name: { zh: '赞助商 B', en: 'Sponsor B' }, logo: '', link: '', sortOrder: 2, visible: true },
      { id: 'sp3', name: { zh: '黄金赞助 C', en: 'Gold C' }, logo: '', link: '', sortOrder: 3, visible: true },
    ],
    scale: { mobile: 1, mp: 0.9, pc: 1.1 },
  },
  overrides: {},
}

const initialPartners: PartnersConfig = {
  visible: true,
  data: {
    groups: [
      {
        id: 'pg1',
        groupName: { zh: '战略合作', en: 'Strategic Partners' },
        display: 'row',
        sortOrder: 1,
        visible: true,
        partners: [
          { id: 'pt1', name: { zh: '战略合作A', en: 'Strategic A' }, logo: '', link: '', sortOrder: 1, visible: true },
          { id: 'pt2', name: { zh: '战略合作B', en: 'Strategic B' }, logo: '', link: '', sortOrder: 2, visible: true },
        ],
      },
      {
        id: 'pg2',
        groupName: { zh: '全球单位', en: 'Global Partners' },
        display: 'grid-4',
        sortOrder: 2,
        visible: true,
        partners: [
          { id: 'pt3', name: { zh: '全球A', en: 'Global A' }, logo: '', link: '', sortOrder: 1, visible: true },
          { id: 'pt4', name: { zh: '全球B', en: 'Global B' }, logo: '', link: '', sortOrder: 2, visible: true },
        ],
      },
    ],
    scale: { mobile: 1, mp: 0.9, pc: 1.1 },
  },
  overrides: {},
}

const initialAssistantFab: AssistantFabConfig = {
  visible: true,
  data: { icon: 'robot', link: '/pages/assistant/assistant' },
  overrides: {},
}

const initialTicketNotify: TicketNotifyConfig = {
  visible: true,
  data: {
    title: { zh: '活动即将开始', en: 'Event starting soon' },
    text: { zh: '「全球创业生态峰会」将于 30 分钟后在主论坛厅开始，点击一键导航', en: 'Global Startup Ecosystem Summit begins in 30 min at the Main Forum Hall — tap to navigate' },
    link: '/pages/ticket/ticket',
    icon: 'ticket',
    background: 'linear-gradient(135deg, #1e3a5f 0%, #1e40af 100%)',
  },
  overrides: {
    promotion: { visible: false },
    sprint: {
      data: {
        title: { zh: '最后一批门票即将售罄', en: 'Last batch selling out' },
        text: { zh: '冲刺期专属优惠仅剩今日，立即领取你的参会通行证', en: 'Final-day exclusive offer — claim your pass now' },
      },
    },
  },
}

const initialBottomNav: BottomNavItem[] = [
  { key: 'home', label: { zh: '首页', en: 'Home' }, icon: 'home', visible: true },
  { key: 'schedule', label: { zh: '日程', en: 'Schedule' }, icon: 'calendar', visible: true },
  { key: 'exhibitor', label: { zh: '展商', en: 'Exhibitors' }, icon: 'shop', visible: true },
  { key: 'mine', label: { zh: '我的', en: 'Mine' }, icon: 'user', visible: true },
]

/** 进程内可变 store（mock 持久化模拟）。每次保存替换为新对象（不可变更新）。 */
const store: {
  version: string
  stage: StageConfig
  hero: HeroConfig
  quickNav: QuickNavItem[]
  highlights: HighlightsConfig
  impact: ImpactConfig
  summitFormat: SummitFormatConfig
  guests: GuestsConfig
  media: MediaConfig
  sponsors: SponsorsConfig
  partners: PartnersConfig
  assistantFab: AssistantFabConfig
  ticketNotify: TicketNotifyConfig
  bottomNav: BottomNavItem[]
} = {
  version: '2026.05.22-1',
  stage: clone(initialStage),
  hero: clone(initialHero),
  quickNav: clone(initialQuickNav),
  highlights: clone(initialHighlights),
  impact: clone(initialImpact),
  summitFormat: clone(initialSummitFormat),
  guests: clone(initialGuests),
  media: clone(initialMedia),
  sponsors: clone(initialSponsors),
  partners: clone(initialPartners),
  assistantFab: clone(initialAssistantFab),
  ticketNotify: clone(initialTicketNotify),
  bottomNav: clone(initialBottomNav),
}

function bumpVersion(): CmsSaveResult {
  store.version = nextVersion(store.version)
  return { version: store.version }
}

/** 当前 CMS 元信息（版本 + 阶段），供页头展示。 */
export function getCmsMeta(): Promise<CmsMeta> {
  return http<CmsMeta>({
    url: '/admin/cms/meta',
    silent: true,
    mock: () => ({ version: store.version, stage: store.stage.stage }),
  })
}

/** 读取阶段配置。 */
export function getStageConfig(): Promise<StageConfig> {
  return http<StageConfig>({
    url: '/admin/cms/stage',
    mock: () => clone(store.stage),
  })
}

/** 保存阶段配置（刷新 version）。 */
export function saveStageConfig(payload: StageConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/stage',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.stage = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取 Hero 配置（基础 + 阶段覆盖）。 */
export function getHeroConfig(): Promise<HeroConfig> {
  return http<HeroConfig>({
    url: '/admin/cms/hero',
    mock: () => clone(store.hero),
  })
}

/** 保存 Hero 配置（刷新 version）。 */
export function saveHeroConfig(payload: HeroConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/hero',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.hero = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取快捷入口列表（按 sortOrder 升序）。 */
export function getQuickNav(): Promise<QuickNavItem[]> {
  return http<QuickNavItem[]>({
    url: '/admin/cms/quick-nav',
    mock: () => clone(store.quickNav).sort((a, b) => a.sortOrder - b.sortOrder),
  })
}

/** 保存快捷入口列表（整表覆盖，刷新 version）。 */
export function saveQuickNav(items: QuickNavItem[]): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/quick-nav',
    method: 'PUT',
    data: { items },
    loading: true,
    mock: () => {
      store.quickNav = clone(items)
      return bumpVersion()
    },
  })
}

/** 读取峰会亮点配置。 */
export function getHighlights(): Promise<HighlightsConfig> {
  return http<HighlightsConfig>({ url: '/admin/cms/highlights', mock: () => clone(store.highlights) })
}
/** 保存峰会亮点配置（刷新 version）。 */
export function saveHighlights(payload: HighlightsConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/highlights',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.highlights = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取峰会影响力配置。 */
export function getImpact(): Promise<ImpactConfig> {
  return http<ImpactConfig>({ url: '/admin/cms/impact', mock: () => clone(store.impact) })
}
/** 保存峰会影响力配置（刷新 version）。 */
export function saveImpact(payload: ImpactConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/impact',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.impact = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取峰会活动 Tab 配置。 */
export function getSummitFormat(): Promise<SummitFormatConfig> {
  return http<SummitFormatConfig>({ url: '/admin/cms/summit-format', mock: () => clone(store.summitFormat) })
}
/** 保存峰会活动 Tab 配置（刷新 version）。 */
export function saveSummitFormat(payload: SummitFormatConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/summit-format',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.summitFormat = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取峰会嘉宾配置。 */
export function getGuests(): Promise<GuestsConfig> {
  return http<GuestsConfig>({ url: '/admin/cms/guests', mock: () => clone(store.guests) })
}
/** 保存峰会嘉宾配置（刷新 version）。 */
export function saveGuests(payload: GuestsConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/guests',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.guests = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取媒体报道配置。 */
export function getMedia(): Promise<MediaConfig> {
  return http<MediaConfig>({ url: '/admin/cms/media', mock: () => clone(store.media) })
}
/** 保存媒体报道配置（刷新 version）。 */
export function saveMedia(payload: MediaConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/media',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.media = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取荣誉赞助配置。 */
export function getSponsors(): Promise<SponsorsConfig> {
  return http<SponsorsConfig>({ url: '/admin/cms/sponsors', mock: () => clone(store.sponsors) })
}
/** 保存荣誉赞助配置（刷新 version）。 */
export function saveSponsors(payload: SponsorsConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/sponsors',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.sponsors = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取合作伙伴配置。 */
export function getPartners(): Promise<PartnersConfig> {
  return http<PartnersConfig>({ url: '/admin/cms/partners', mock: () => clone(store.partners) })
}
/** 保存合作伙伴配置（刷新 version）。 */
export function savePartners(payload: PartnersConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/partners',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.partners = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取 AI 助手浮球配置。 */
export function getAssistantFab(): Promise<AssistantFabConfig> {
  return http<AssistantFabConfig>({ url: '/admin/cms/assistant-fab', mock: () => clone(store.assistantFab) })
}
/** 保存 AI 助手浮球配置（刷新 version）。 */
export function saveAssistantFab(payload: AssistantFabConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/assistant-fab',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.assistantFab = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取领票通知横幅配置。 */
export function getTicketNotify(): Promise<TicketNotifyConfig> {
  return http<TicketNotifyConfig>({ url: '/admin/cms/ticket-notify', mock: () => clone(store.ticketNotify) })
}
/** 保存领票通知横幅配置（刷新 version）。 */
export function saveTicketNotify(payload: TicketNotifyConfig): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/ticket-notify',
    method: 'PUT',
    data: { ...payload },
    loading: true,
    mock: () => {
      store.ticketNotify = clone(payload)
      return bumpVersion()
    },
  })
}

/** 读取底部导航配置。 */
export function getBottomNav(): Promise<BottomNavItem[]> {
  return http<BottomNavItem[]>({ url: '/admin/cms/bottom-nav', mock: () => clone(store.bottomNav) })
}
/** 保存底部导航配置（整表覆盖，刷新 version）。 */
export function saveBottomNav(items: BottomNavItem[]): Promise<CmsSaveResult> {
  return http<CmsSaveResult>({
    url: '/admin/cms/bottom-nav',
    method: 'PUT',
    data: { items },
    loading: true,
    mock: () => {
      store.bottomNav = clone(items)
      return bumpVersion()
    },
  })
}

/**
 * 上传图片，返回可访问 CDN URL。校验由 utils/upload.ts validateImageFile 在组件侧前置完成。
 * mock：用 ObjectURL 做本地预览 URL（开发期可见）；真实后端为 multipart 上传返回 CDN 地址。
 */
export function uploadImage(file: File): Promise<{ url: string }> {
  return http<{ url: string }>({
    url: '/admin/cms/upload',
    method: 'POST',
    data: { name: file.name, size: file.size, type: file.type },
    loading: true,
    mock: () => ({ url: URL.createObjectURL(file) }),
  })
}
