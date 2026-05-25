/**
 * 展商域 mock。前台展示 = auditStatus(approved) AND publishStatus(true) 双字段。
 * US-115 边界态：可选字段缺失（video/website/email 省略 → 前台对应区块隐藏）、多分类、列表筛选、
 *   空态（empty 场景）与错误态（error 场景）。可选字段类型为 string?，故「缺失」用【省略字段】表达。
 */
import type {
  Exhibitor,
  ExhibitorActivity,
  ExhibitorActivityInput,
  ExhibitorDetail,
  ExhibitorListQuery,
} from '@/types'
import { clone, failIfErrorScenario, isScenario, placeholderImage } from './_shared'

const exhibitors: Exhibitor[] = [
  // E1：信息齐全——video/website/email 均有值（前台全展示）。
  {
    id: 'ex_1',
    name: { zh: '智造未来', en: 'SmartMfg' },
    logo: placeholderImage('ex1', 200, 200),
    intro: { zh: '工业智能解决方案提供商，覆盖产线视觉质检、预测性维护与能耗优化。', en: 'Industrial AI solutions: vision QC, predictive maintenance and energy optimization.' },
    boothNo: 'A02',
    venueName: { zh: 'A 馆', en: 'Hall A' },
    category: 'leading',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 1,
    video: 'https://example.com/video/ex1.mp4',
    website: 'https://example.com',
    email: 'contact@example.com',
  },
  // E2：可选字段缺失——【省略 video / website / email】，前台对应入口隐藏（边界态）。
  {
    id: 'ex_2',
    name: { zh: '绿能科技', en: 'GreenEnergy' },
    logo: placeholderImage('ex2', 200, 200),
    intro: { zh: '新能源储能系统服务商。', en: 'New-energy storage systems provider.' },
    boothNo: 'B01',
    venueName: { zh: 'B 馆', en: 'Hall B' },
    category: 'startup',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 2,
  },
  // E3：高校展商——仅 website，无 video/email；超长中英混排简介。
  {
    id: 'ex_3',
    name: { zh: '某顶尖高校创新创业学院产业转化中心', en: 'Tech Transfer Center, Innovation & Entrepreneurship College of a Leading University' },
    logo: placeholderImage('ex3', 200, 200),
    intro: { zh: '聚焦前沿科研成果的产业化转化，提供从专利到样机再到规模化落地的全链条孵化与对接服务，覆盖人工智能、生命科学与新材料等多个方向。', en: 'Bridging frontier research to industry with full-chain incubation from patent to prototype to scale, across AI, life sciences and new materials.' },
    boothNo: 'C03',
    venueName: { zh: 'C 馆', en: 'Hall C' },
    category: 'university',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 3,
    website: 'https://example.edu',
  },
  // E4：已审核但【未发布】→ 不进前台列表（双字段过滤验证）。
  {
    id: 'ex_4',
    name: { zh: '隐藏展商（未发布）', en: 'Hidden (unpublished)' },
    logo: placeholderImage('ex4', 200, 200),
    category: 'investor',
    auditStatus: 'approved',
    publishStatus: false,
    sortOrder: 4,
  },
  // E5：待审核 → 不进前台列表。
  {
    id: 'ex_5',
    name: { zh: '待审核展商', en: 'Pending exhibitor' },
    logo: placeholderImage('ex5', 200, 200),
    category: 'government',
    auditStatus: 'pending',
    publishStatus: true,
    sortOrder: 5,
  },
  // E6：投资机构（前台可见）——令「投资机构」分类筛选有可见结果。
  {
    id: 'ex_6',
    name: { zh: '远联资本管理有限公司', en: 'Yuanlian Capital' },
    logo: placeholderImage('ex6', 200, 200),
    intro: { zh: '聚焦早期科技创业投资，累计管理规模超 50 亿，已投企业 200+。', en: 'Early-stage tech VC, AUM over ¥5B, 200+ portfolio companies.' },
    boothNo: 'D01',
    venueName: { zh: 'D 馆', en: 'Hall D' },
    category: 'investor',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 6,
    website: 'https://example.vc',
    email: 'ir@example.vc',
  },
  // E7：政府机构 / 孵化器（前台可见）——令「政府机构」分类筛选有可见结果。
  {
    id: 'ex_7',
    name: { zh: '海创孵化加速器', en: 'HiCreate Incubator' },
    logo: placeholderImage('ex7', 200, 200),
    intro: { zh: '北京市重点孵化器，服务创业团队 300 余家，提供从注册到上市全链路支持。', en: 'A key Beijing incubator serving 300+ startups with end-to-end support.' },
    boothNo: 'E01',
    venueName: { zh: 'E 馆', en: 'Hall E' },
    category: 'government',
    auditStatus: 'approved',
    publishStatus: true,
    sortOrder: 7,
    website: 'https://example.gov.cn',
  },
]

const exhibitorActivities: ExhibitorActivity[] = [
  {
    id: 'exa_1',
    exhibitorId: 'ex_1',
    title: { zh: '展台技术沙龙', en: 'Booth Tech Salon' },
    cover: placeholderImage('exa1'),
    summary: { zh: '现场演示与交流。', en: 'Live demo and networking.' },
    exhibitorName: { zh: '智造未来', en: 'SmartMfg' },
    startTime: '2026-08-18 14:00',
    endTime: '2026-08-18 15:00',
    location: { zh: 'A02 展台', en: 'Booth A02' },
    images: [placeholderImage('exa1-1', 400, 300), placeholderImage('exa1-2', 400, 300)],
    status: 'open',
  },
  // 可选字段缺失：无 summary、无 images；status=closed（不进前台）。
  {
    id: 'exa_2',
    exhibitorId: 'ex_1',
    title: { zh: '往期回顾（已结束）', en: 'Past session (closed)' },
    cover: placeholderImage('exa2'),
    exhibitorName: { zh: '智造未来', en: 'SmartMfg' },
    startTime: '2026-08-17 14:00',
    endTime: '2026-08-17 15:00',
    location: { zh: 'A02 展台', en: 'Booth A02' },
    status: 'closed',
  },
  {
    id: 'exa_3',
    exhibitorId: 'ex_2',
    title: { zh: '绿能储能新品现场体验', en: 'GreenEnergy New Storage Live Demo' },
    cover: placeholderImage('exa3'),
    summary: { zh: '在展位现场体验新一代储能系统，工作人员实时讲解并上传现场花絮。', en: 'Hands-on with the next-gen storage system; staff share live highlights.' },
    exhibitorName: { zh: '绿能科技', en: 'GreenEnergy' },
    startTime: '2026-08-18 10:30',
    endTime: '2026-08-18 12:00',
    location: { zh: 'B01 展台', en: 'Booth B01' },
    images: [placeholderImage('exa3-1', 400, 300), placeholderImage('exa3-2', 400, 300), placeholderImage('exa3-3', 400, 300)],
    status: 'open',
  },
  // 边界态（前台可见）：无 summary、无 images —— 验证「现场图片」与简介区缺省时整段隐藏。
  {
    id: 'exa_4',
    exhibitorId: 'ex_3',
    title: { zh: '高校成果转化开放洽谈时段', en: 'University Tech-Transfer Open Office Hours' },
    cover: placeholderImage('exa4'),
    exhibitorName: { zh: '某顶尖高校创新创业学院产业转化中心', en: 'Tech Transfer Center, Innovation & Entrepreneurship College of a Leading University' },
    startTime: '2026-08-18 16:00',
    endTime: '2026-08-18 17:00',
    location: { zh: 'C03 展台', en: 'Booth C03' },
    status: 'open',
  },
]

export function exhibitorListMock(query?: ExhibitorListQuery): Exhibitor[] {
  if (isScenario('empty')) return []
  failIfErrorScenario('展商列表加载失败')
  let list = clone(exhibitors).filter((e) => e.auditStatus === 'approved' && e.publishStatus)
  if (query?.category && query.category !== 'all') {
    list = list.filter((e) => e.category === query.category)
  }
  if (query?.keyword) {
    const kw = query.keyword.toLowerCase()
    list = list.filter(
      (e) => e.name.zh.toLowerCase().includes(kw) || (e.name.en?.toLowerCase().includes(kw) ?? false),
    )
  }
  return list.sort((a, b) => (a.sortOrder ?? 0) - (b.sortOrder ?? 0))
}

export function exhibitorActivitiesMock(): ExhibitorActivity[] {
  if (isScenario('empty')) return []
  failIfErrorScenario('展商活动加载失败')
  return clone(exhibitorActivities).filter((a) => a.status === 'open')
}

/**
 * 详情专属字段（原型 exhibitor-detail.html 有、列表契约无）按展商 id 配置。
 * 仅 ex_1 信息齐全（视频/联系人/电话/二维码），其余按边界态省略，验证「无值则隐藏」。
 *   ex_2：仅基础信息（无 video/website/email/contactName/qrs）→ 仅简介 + 联系方式(展馆/展位)；
 *   ex_3：仅 website（基座已配）；ex_6/ex_7：无现场活动 → 隐藏「现场活动」Tab。
 */
const detailExtras: Record<string, Partial<ExhibitorDetail>> = {
  ex_1: {
    // 详情页用长简介（演示折叠/展开）；列表仍用 base 的短简介（2 行截断）。
    intro: {
      zh: '智造未来成立于 2015 年，是面向高端制造的工业人工智能解决方案提供商，自研机器视觉与边缘推理底座，覆盖产线视觉质检、预测性维护、能耗优化与排产调度等全场景。已累计服务汽车、3C、新能源等行业 600 余家中大型工厂，质检准确率提升至 99.6%，平均缺陷漏检率下降 80%。公司持续投入 AI 大模型在工业质检与运维知识库的落地，致力于让每一条产线都拥有可解释、可迭代的智能大脑。',
      en: 'Founded in 2015, SmartMfg delivers industrial AI for advanced manufacturing. Built on a proprietary machine-vision and edge-inference stack, it covers vision QC, predictive maintenance, energy optimization and scheduling. It has served 600+ large factories across automotive, 3C and new energy, lifting QC accuracy to 99.6% and cutting miss rates by 80%.',
    },
    contactName: { zh: '智造未来 · 展务对接', en: 'SmartMfg · Booth Liaison' },
    contactPhone: '400-100-2026',
    isFollowed: false,
    // 无 videoCover → 视频卡渲染品牌渐变占位「企业视频」。
    qrs: [
      { label: { zh: '微信公众号', en: 'WeChat Official' } },
      { label: { zh: '微信小程序', en: 'WeChat Mini Program' } },
    ],
  },
  ex_6: {
    contactName: { zh: '远联资本 · IR', en: 'Yuanlian Capital · IR' },
    contactPhone: '010-8800-2026',
    qrs: [{ label: { zh: '微信公众号', en: 'WeChat Official' } }],
  },
}

export function exhibitorDetailMock(id: string): ExhibitorDetail {
  failIfErrorScenario('展商详情加载失败')
  const base = clone(exhibitors.find((e) => e.id === id) ?? exhibitors[0])
  // 该展商的现场活动：仅【审核通过】(open/closed) 前台可见（pending/rejected 不展示）；
  // empty 场景返回空数组演示「无活动隐藏 Tab」分支。
  const activities = isScenario('empty')
    ? []
    : clone(exhibitorActivities).filter(
        (a) => a.exhibitorId === base.id && (a.status === 'open' || a.status === 'closed'),
      )
  return {
    ...base,
    ...(detailExtras[base.id] ?? {}),
    products: [
      { id: 'p1', name: { zh: '智能产线 X1', en: 'Smart Line X1' }, image: placeholderImage('p1', 300, 200), description: { zh: '一体化视觉质检产线。', en: 'Integrated vision-QC line.' } },
      // 产品可选字段缺失：无 image、无 description。
      { id: 'p2', name: { zh: '边缘推理盒', en: 'Edge Inference Box' } },
    ],
    activities,
  }
}

export function myExhibitorMock(): ExhibitorDetail | null {
  return null
}

/** 收藏 / 取消收藏展商（mock 无状态，原样回传期望态）。 */
export function toggleExhibitorFollowMock(_id: string, followed: boolean): { followed: boolean } {
  return { followed }
}

/**
 * 「我的展商活动」管理列表（US-062 展商活动管理页）——覆盖四态：
 *   待审核(pending) / 已开启(open) / 已关闭(closed) / 审核驳回(rejected) + 可选字段缺失（无 summary/images）边界态。
 * 与前台 exhibitorActivities（仅 open 进前台）独立：管理列表含全部状态、归属当前展商主体（ex_self）。
 */
const myExhibitorActivities: ExhibitorActivity[] = [
  // 已开启：可编辑 + 可关闭（不可删除）。
  {
    id: 'my_exa_1',
    exhibitorId: 'ex_self',
    title: { zh: '新品首发 · 智能逆变器 S6 体验', en: 'Launch · Smart Inverter S6 Hands-on' },
    cover: placeholderImage('myexa1'),
    summary: { zh: '到展台现场体验最新一代光伏逆变器 S6，参与互动即可领取精美礼品，数量有限先到先得。', en: 'Experience the next-gen PV inverter S6 at our booth; join the demo to claim gifts while supplies last.' },
    exhibitorName: { zh: '我的展商', en: 'My Exhibitor' },
    startTime: '2026-08-27 09:00',
    endTime: '2026-08-29 17:00',
    location: { zh: 'A02 展台', en: 'Booth A02' },
    images: [placeholderImage('myexa1-1', 400, 300)],
    status: 'open',
  },
  // 已关闭：可编辑 + 可开启（不可删除）。
  {
    id: 'my_exa_2',
    exhibitorId: 'ex_self',
    title: { zh: '储能技术闭门交流（已关闭）', en: 'Storage Tech Roundtable (closed)' },
    cover: placeholderImage('myexa2'),
    summary: { zh: '面向受邀客户的小型技术交流，名额有限。', en: 'A small invite-only technical exchange with limited seats.' },
    exhibitorName: { zh: '我的展商', en: 'My Exhibitor' },
    startTime: '2026-08-28 14:00',
    endTime: '2026-08-28 15:30',
    location: { zh: 'A02 展台', en: 'Booth A02' },
    status: 'closed',
  },
  // 待审核 + 可选字段缺失（无 summary / 无 images）：边界态；可删除（误建场景）。
  {
    id: 'my_exa_3',
    exhibitorId: 'ex_self',
    title: { zh: '现场抽奖与产品答疑', en: 'On-site Lucky Draw & Product Q&A' },
    cover: placeholderImage('myexa3'),
    exhibitorName: { zh: '我的展商', en: 'My Exhibitor' },
    startTime: '2026-08-29 10:00',
    endTime: '2026-08-29 11:00',
    location: { zh: 'A02 展台', en: 'Booth A02' },
    status: 'pending',
  },
  // 审核驳回：可编辑（修正后重新提交）+ 可删除（未通过场景）。
  {
    id: 'my_exa_4',
    exhibitorId: 'ex_self',
    title: { zh: '重复创建的测试活动', en: 'Duplicate Test Activity' },
    cover: placeholderImage('myexa4'),
    summary: { zh: '内容不完整，未通过主办方审核。', en: 'Incomplete content; rejected by the organizer.' },
    exhibitorName: { zh: '我的展商', en: 'My Exhibitor' },
    startTime: '2026-08-30 09:00',
    endTime: '2026-08-30 10:00',
    location: { zh: 'A02 展台', en: 'Booth A02' },
    status: 'rejected',
  },
]

/** 当前展商主体名下全部现场活动（全状态）。empty/error 场景同其它 mock。 */
export function myExhibitorActivitiesMock(): ExhibitorActivity[] {
  if (isScenario('empty')) return []
  failIfErrorScenario('展商活动加载失败')
  return clone(myExhibitorActivities)
}

/** 启停现场活动（mock 无状态，按入参回传期望态）。 */
export function toggleMyExhibitorActivityMock(
  _id: string,
  open: boolean,
): { status: 'open' | 'closed' } {
  return { status: open ? 'open' : 'closed' }
}

/** 删除现场活动（mock 无状态，恒成功）。 */
export function deleteMyExhibitorActivityMock(_id: string): { success: boolean } {
  return { success: true }
}

/**
 * 编辑回填：按 id 取当前展商主体名下单个现场活动（US-063 编辑模式）。
 * 找不到回退首条（mock 无状态，演示用）；error 场景抛错供页面验证错误态。
 */
export function getMyExhibitorActivityMock(id: string): ExhibitorActivity {
  failIfErrorScenario('活动加载失败')
  return clone(myExhibitorActivities.find((a) => a.id === id) ?? myExhibitorActivities[0])
}

/** 当前展商主体（归属，不可转移）——mock 用固定主体（与管理列表 ex_self 一致）。 */
const SELF_EXHIBITOR = {
  id: 'ex_self',
  name: { zh: '我的展商', en: 'My Exhibitor' },
  /** 地点由所绑定展位派生（原型编辑页无 location 字段）。 */
  location: { zh: 'A02 展台', en: 'Booth A02' },
}

/**
 * 入参 → 现场活动（归属当前展商主体 ex_self，不可转移；单语 string 包装为 {zh,en} 同值）。
 * 提交/保存后统一进入【待审核】(status=pending)——与 audit-tip「提交后需经主办方审核」一致。
 */
function inputToActivity(
  id: string,
  input: ExhibitorActivityInput,
): ExhibitorActivity {
  return {
    id,
    exhibitorId: SELF_EXHIBITOR.id,
    title: { zh: input.title, en: input.title },
    cover: input.cover || placeholderImage(id),
    summary: input.summary ? { zh: input.summary, en: input.summary } : undefined,
    exhibitorName: SELF_EXHIBITOR.name,
    startTime: input.startTime,
    endTime: input.endTime,
    location: SELF_EXHIBITOR.location,
    images: input.images && input.images.length ? input.images.slice(0, 2) : undefined,
    status: 'pending',
  }
}

/** 新增现场活动：归属当前展商主体（ex_self，不可转移），提交后进入待审核。 */
export function createMyExhibitorActivityMock(input: ExhibitorActivityInput): ExhibitorActivity {
  failIfErrorScenario('活动提交失败')
  return inputToActivity(`my_exa_new_${Date.now()}`, input)
}

/** 编辑现场活动：保存后重新进入待审核（须重新经主办方审核）。 */
export function updateMyExhibitorActivityMock(
  id: string,
  input: ExhibitorActivityInput,
): ExhibitorActivity {
  failIfErrorScenario('活动保存失败')
  return inputToActivity(id, input)
}
