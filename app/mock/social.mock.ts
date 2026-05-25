/** 商务连接域 baseline mock（名片四态 / 交流意向 / 联系记录）。 */
import type {
  AudienceCard,
  AudienceListQuery,
  CardExchangeParams,
  CardExchangeRespondParams,
  CardExchangeStatus,
  IntentionParams,
  MessageRecord,
} from '@/types'
import { clone } from './_shared'

const cards: AudienceCard[] = [
  // 嘉宾·已公开名片（→ audience-card）
  {
    userId: 'u_3001',
    name: '张未来',
    avatar: 'https://picsum.photos/seed/sp1/200/200',
    company: { zh: '某科技集团', en: 'A Tech Group' },
    title: { zh: '董事长', en: 'Chairman' },
    bio: {
      zh: '深耕硬科技二十年，长期从事自然语言处理与大模型研究，当前已开启公开名片，可申请交换名片进一步交流。',
      en: '20 years in deep tech; long engaged in NLP and large model research, card now public for exchange.',
    },
    identityTags: ['entrepreneur'],
    isGuest: true,
    visibilityScope: 'public',
    favorited: true,
    exchangeStatus: 'none',
    agendaRefs: [
      {
        activityId: 'act_1',
        agendaTitle: { zh: '大模型应用实践', en: 'Large Model Application Practice' },
        time: '14:00',
        meta: { zh: '9月17日 · 主论坛 · A区', en: 'Sep 17 · Main Forum · Area A' },
      },
    ],
    // 完整联系方式：UI 仅在名片交换「已同意」后展示（contactVisible 门控）；
    // 真后端在同意前不下发 contact，前端按 exchangeStatue 收口，两端口径一致。
    contact: {
      email: 'zhangweilai@example.com',
      mobile: '138 1024 8899',
      wechat: 'zhangwl-ai-lab',
    },
  },
  // 嘉宾·仅报名可见（边界：未开启「公开我的名片」→ 不展示交换名片入口，§US-072/AC#3）
  {
    userId: 'u_3002',
    name: '林清',
    avatar: 'https://picsum.photos/seed/sp2/200/200',
    company: { zh: '某创新研究院', en: 'An Innovation Institute' },
    title: { zh: '首席科学家', en: 'Chief Scientist' },
    bio: {
      zh: '聚焦具身智能与机器人控制，主导多项国家级课题，尚未开启公开名片，暂不支持交换名片。',
      en: 'Focused on embodied AI and robotic control; leads several national projects, card not public so exchange is unavailable.',
    },
    identityTags: ['university'],
    isGuest: true,
    visibilityScope: 'signed_only',
    favorited: false,
    agendaRefs: [
      {
        activityId: 'act_5',
        agendaTitle: { zh: '具身智能的产业化路径', en: 'Industrializing Embodied AI' },
        time: '15:30',
        meta: { zh: '9月18日 · 海外创新舞台 · C区', en: 'Sep 18 · Global Innovation Stage · Area C' },
      },
    ],
  },
  // 投资机构（→ contact-card · 已公开邮箱 · 完整名片）
  {
    userId: 'u_2001',
    name: '王观众',
    avatar: 'https://picsum.photos/seed/u2001/200/200',
    company: { zh: '创新基金', en: 'Innovation Fund' },
    title: { zh: '合伙人', en: 'Partner' },
    bio: {
      zh: '关注机器人、智能制造与产业数字化方向，持续寻找具备技术壁垒和商业化潜力的早期项目。',
      en: 'Focused on robotics, smart manufacturing and industrial digitalization; seeking early-stage projects with technical moats.',
    },
    identityTags: ['investor'],
    isGuest: false,
    visibilityScope: 'public',
    favorited: false,
    interests: [
      { zh: '机器人', en: 'Robotics' },
      { zh: '工业自动化', en: 'Industrial Automation' },
      { zh: 'A轮融资', en: 'Series A' },
      { zh: '智能制造', en: 'Smart Manufacturing' },
    ],
    agendaRefs: [
      {
        activityId: 'act_1',
        agendaTitle: { zh: '机器人与智能制造投资趋势', en: 'Robotics & Smart Manufacturing Investment Trends' },
        time: '14:00',
        meta: { zh: '9月17日 · 产业合作分舞台 · A区', en: 'Sep 17 · Industry Stage · Area A' },
      },
    ],
    contact: { email: 'wangguanzhong@example.com' },
  },
  // 创业者·超长简介（边界：超长文案/中英混排）
  {
    userId: 'u_2002',
    name: '李明',
    avatar: 'https://picsum.photos/seed/u2002/200/200',
    company: { zh: '某 AI 科技有限公司', en: 'An AI Tech Co., Ltd.' },
    title: { zh: 'CEO', en: 'CEO' },
    bio: {
      zh: '本项目已获 A 轮支持，产品已验证市场 PMF，现开放 B 轮合作洽谈，欢迎留下联系方式或现场约见，期待与投资人、产业方与媒体朋友深入交流。',
      en: 'Series A backed with validated PMF; now open to Series B talks — welcome to connect or meet on site.',
    },
    identityTags: ['entrepreneur'],
    isGuest: false,
    visibilityScope: 'public',
    favorited: false,
    interests: [
      { zh: 'B轮融资', en: 'Series B' },
      { zh: '产业合作', en: 'Industry Partnership' },
      { zh: '企业服务', en: 'Enterprise SaaS' },
      { zh: '大模型应用', en: 'LLM Applications' },
    ],
    agendaRefs: [
      {
        activityId: 'act_2',
        agendaTitle: { zh: 'AI 驱动产业效率重构', en: 'AI-Driven Industrial Efficiency' },
        time: '10:30',
        meta: { zh: '9月18日 · 人工智能分舞台（1） · B区', en: 'Sep 18 · AI Stage (1) · Area B' },
      },
    ],
    contact: { email: 'liming@example.com' },
  },
  // 大企业（→ contact-card · 边界：未公开邮箱，发邮件提示「暂未公开邮箱」）
  {
    userId: 'u_2003',
    name: '王芳',
    avatar: 'https://picsum.photos/seed/u2003/200/200',
    company: { zh: '某互联网大厂', en: 'A Major Internet Co.' },
    title: { zh: '技术 VP', en: 'VP of Engineering' },
    bio: {
      zh: '团队背景扎实，尤其在大模型微调与边缘计算方向有独特视角，欢迎探讨技术顾问合作或联合创新。',
      en: 'Strong team with unique views on LLM fine-tuning and edge computing; open to advisory or joint innovation.',
    },
    identityTags: ['enterprise'],
    isGuest: false,
    visibilityScope: 'public',
    favorited: false,
    interests: [
      { zh: '边缘计算', en: 'Edge Computing' },
      { zh: '模型微调', en: 'Model Fine-tuning' },
      { zh: '技术顾问', en: 'Tech Advisory' },
      { zh: '招聘合作', en: 'Hiring' },
    ],
    agendaRefs: [
      {
        activityId: 'act_3',
        agendaTitle: { zh: '大模型落地的组织与平台建设', en: 'Organizing LLM Adoption & Platforms' },
        time: '16:00',
        meta: { zh: '9月17日 · 主论坛 · 主会场', en: 'Sep 17 · Main Forum · Main Hall' },
      },
    ],
    // 未公开邮箱：省略 contact（发邮件 → toast「暂未公开邮箱」）
  },
  // 媒体·无简介（边界：可选字段缺失）
  {
    userId: 'u_2004',
    name: '陈静',
    avatar: '',
    company: { zh: '某科技媒体', en: 'A Tech Media' },
    title: { zh: '主编', en: 'Chief Editor' },
    identityTags: ['media'],
    isGuest: false,
    visibilityScope: 'public',
    favorited: false,
  },
  // 高校（→ contact-card · 已公开邮箱）
  {
    userId: 'u_2005',
    name: '高启',
    avatar: 'https://picsum.photos/seed/u2005/200/200',
    company: { zh: '某重点大学', en: 'A Key University' },
    title: { zh: '副教授', en: 'Associate Professor' },
    bio: { zh: '研究方向为机器人与具身智能，希望寻找产业落地合作机会。', en: 'Research on robotics and embodied AI; seeking industry collaboration.' },
    identityTags: ['university'],
    isGuest: false,
    visibilityScope: 'public',
    favorited: false,
    interests: [
      { zh: '具身智能', en: 'Embodied AI' },
      { zh: '科研合作', en: 'Research Collaboration' },
      { zh: '人才培养', en: 'Talent Development' },
    ],
    agendaRefs: [
      {
        activityId: 'act_5',
        agendaTitle: { zh: '具身智能前沿与产业机会', en: 'Embodied AI Frontiers & Industry' },
        time: '15:30',
        meta: { zh: '9月18日 · 海外创新舞台 · C区', en: 'Sep 18 · Global Innovation Stage · Area C' },
      },
    ],
    contact: { email: 'gaoqi@example.com' },
  },
  // 观众·仅报名可见（边界：§3.8.7 登录门控，未登录不可查看）
  {
    userId: 'u_2006',
    name: '周末',
    avatar: 'https://picsum.photos/seed/u2006/200/200',
    company: { zh: '自由职业', en: 'Freelancer' },
    title: { zh: '产品顾问', en: 'Product Advisor' },
    bio: { zh: '希望结识更多硬科技创业者，探讨产品与商业化机会。', en: 'Hoping to meet deep-tech founders to discuss product and go-to-market.' },
    identityTags: ['audience'],
    isGuest: false,
    visibilityScope: 'signed_only',
    favorited: false,
    interests: [
      { zh: '产品设计', en: 'Product Design' },
      { zh: '商业化', en: 'Commercialization' },
    ],
    agendaRefs: [
      {
        activityId: 'act_6',
        agendaTitle: { zh: '从 0 到 1 的产品方法论', en: 'Product Methodology: 0 to 1' },
        time: '11:00',
        meta: { zh: '9月17日 · 人工智能分舞台（2） · B区', en: 'Sep 17 · AI Stage (2) · Area B' },
      },
    ],
    contact: { email: 'zhoumo@example.com' },
  },
  // 不公开（服务端已不返回；用于校验过滤兜底）
  {
    userId: 'u_2007',
    name: '隐私者',
    avatar: '',
    company: { zh: '某机构', en: 'An Org' },
    title: { zh: '负责人', en: 'Director' },
    identityTags: ['government'],
    isGuest: false,
    visibilityScope: 'private',
    favorited: false,
  },
  // 已禁用（服务端已不返回；用于校验过滤兜底）
  {
    userId: 'u_2008',
    name: '禁用者',
    avatar: '',
    company: { zh: '某公司', en: 'A Co.' },
    title: { zh: '员工', en: 'Staff' },
    identityTags: ['other'],
    isGuest: false,
    visibilityScope: 'disabled',
    favorited: false,
  },
]

const messages: MessageRecord[] = [
  // ── 名片申请（card_request）·待处理（1:1 原型 message-detail 王小明）──
  {
    id: 'mc1',
    category: 'card_request',
    fromName: '王小明',
    fromCompany: { zh: '北京智启科技有限公司', en: 'Beijing Zhiqi Tech Co., Ltd.' },
    fromTitle: { zh: '联合创始人', en: 'Co-founder' },
    fromIdentityTags: ['entrepreneur'],
    contactType: 'email',
    source: { zh: '嘉宾名片详情页', en: 'Guest card detail' },
    summary: {
      zh: '您好，希望就大模型产业合作方向进一步交流，申请交换名片。',
      en: 'Hi, I would like to discuss large-model industry collaboration — requesting a card exchange.',
    },
    fullContent: {
      zh: '您好，希望就大模型产业合作方向进一步交流，也期待了解您在数据治理与场景适配方面的经验，申请交换名片。',
      en: 'Hi, I would like to discuss collaboration on large-model industry applications and learn from your experience in data governance and scenario adaptation. Requesting a card exchange.',
    },
    contact: { email: 'wangxiaoming@example.com', mobile: '138 0013 9921' },
    exchangeStatus: 'pending',
    status: 'pending',
    createdAt: '2026-05-06 10:28',
    read: false,
  },
  // ── 名片申请·已同意（原型 李娜）──
  {
    id: 'mc2',
    category: 'card_request',
    fromName: '李娜',
    fromCompany: { zh: '某工业智能公司', en: 'An Industrial AI Co.' },
    fromTitle: { zh: '战略合作总监', en: 'Strategic Partnership Director' },
    fromIdentityTags: ['enterprise'],
    contactType: 'email',
    source: { zh: '活动详情嘉宾入口', en: 'Activity detail guest entry' },
    summary: {
      zh: '想进一步了解清华团队在工业大模型方面的研究进展，申请查看联系方式。',
      en: 'Would like to learn about the Tsinghua team progress on industrial large models — requesting contact details.',
    },
    fullContent: {
      zh: '想进一步了解清华团队在工业大模型方面的研究进展，探讨在智能制造场景下的联合验证机会，申请查看联系方式。',
      en: 'Would like to learn about the Tsinghua team progress on industrial large models and explore joint validation in smart-manufacturing scenarios. Requesting contact details.',
    },
    contact: { email: 'lina@example.com', mobile: '139 0011 2233' },
    exchangeStatus: 'agreed',
    status: 'done',
    handler: { zh: '本人', en: 'You' },
    createdAt: '2026-05-05 16:42',
    resolvedAt: '2026-05-05 18:10',
    read: true,
  },
  // ── 名片申请·已拒绝（原型 陈宇航）──
  {
    id: 'mc3',
    category: 'card_request',
    fromName: '陈宇航',
    fromCompany: { zh: '某峰会服务机构', en: 'A Summit Service Org' },
    fromTitle: { zh: '项目经理', en: 'Project Manager' },
    fromIdentityTags: ['other'],
    contactType: 'mobile',
    source: { zh: '观众名片页', en: 'Audience card page' },
    summary: {
      zh: '您好，希望就峰会合作议题做会后跟进，申请交换名片。',
      en: 'Hi, I would like to follow up on summit collaboration topics after the event — requesting a card exchange.',
    },
    fullContent: {
      zh: '您好，希望就峰会合作议题做会后跟进，沟通明年的联合活动计划，申请交换名片。',
      en: 'Hi, I would like to follow up on summit collaboration topics after the event and discuss next year joint activity plan. Requesting a card exchange.',
    },
    contact: { mobile: '137 0022 8866' },
    exchangeStatus: 'rejected',
    status: 'closed',
    handler: { zh: '本人', en: 'You' },
    createdAt: '2026-04-28 09:15',
    resolvedAt: '2026-04-28 14:00',
    read: true,
  },
  // ── 留言记录·观众（category=audience；非会话式，本期不支持回复）──
  {
    id: 'm1',
    category: 'audience',
    fromName: '李投资',
    fromCompany: { zh: '远见资本', en: 'Vision Capital' },
    fromTitle: { zh: '投资合伙人', en: 'Investment Partner' },
    fromIdentityTags: ['investor'],
    contactType: 'email',
    source: { zh: '联系人名片页', en: 'Contact card page' },
    summary: { zh: '希望就 A 轮融资交流。', en: 'Would like to discuss Series A.' },
    fullContent: {
      zh: '关注贵团队在机器人方向的进展，希望就 A 轮融资及落地场景做进一步交流，方便的话约个时间细聊。',
      en: 'Interested in your team progress in robotics; would like to discuss Series A and deployment scenarios — happy to set up a call.',
    },
    contact: { email: 'litouzi@example.com' },
    status: 'pending',
    createdAt: '2026-08-18 16:20',
    read: false,
  },
  // ── 留言记录·嘉宾（category=guest；嘉宾发来的留言）──
  {
    id: 'mg1',
    category: 'guest',
    fromName: '周院士',
    fromCompany: { zh: '某科学院', en: 'An Academy of Sciences' },
    fromTitle: { zh: '研究员', en: 'Principal Researcher' },
    fromIdentityTags: ['university'],
    contactType: 'wechat',
    source: { zh: '活动详情嘉宾入口', en: 'Activity detail guest entry' },
    summary: {
      zh: '欢迎会后到展区交流具身智能话题。',
      en: 'Welcome to the booth after the session to chat about embodied AI.',
    },
    fullContent: {
      zh: '看到您报名了具身智能专场，欢迎会后到展区进一步交流，我们团队也在寻找产业落地伙伴。',
      en: 'Saw you registered for the embodied-AI session; welcome to the booth afterwards — our team is also seeking industry partners.',
    },
    contact: { wechat: 'zhou-lab' },
    status: 'done',
    createdAt: '2026-08-17 11:05',
    read: true,
  },
]

export function audienceListMock(query?: AudienceListQuery): AudienceCard[] {
  let list = clone(cards).filter(
    (c) => c.visibilityScope === 'public' || c.visibilityScope === 'signed_only',
  )
  if (query?.identityTag) {
    list = list.filter((c) => c.identityTags.includes(query.identityTag!))
  }
  return list
}

export function cardDetailMock(userId: string): AudienceCard {
  const found = clone(cards).find((c) => c.userId === userId)
  return found ?? clone(cards[0])
}

export function submitIntentionMock(_params: IntentionParams): { success: boolean } {
  return { success: true }
}

export function toggleFavoriteMock(_userId: string, favorited: boolean): { favorited: boolean } {
  return { favorited }
}

export function requestCardExchangeMock(_params: CardExchangeParams): { status: CardExchangeStatus } {
  return { status: 'pending' }
}

export function respondCardExchangeMock(
  params: CardExchangeRespondParams,
): { status: CardExchangeStatus } {
  return { status: params.decision === 'agree' ? 'agreed' : 'rejected' }
}

export function messageListMock(): MessageRecord[] {
  return clone(messages)
}

export function messageDetailMock(id: string): MessageRecord {
  const found = clone(messages).find((m) => m.id === id)
  return found ?? clone(messages[0])
}
