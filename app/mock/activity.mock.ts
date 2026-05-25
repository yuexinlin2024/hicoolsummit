/**
 * 活动域 mock（US-115 主链路：schedule + activity-detail）。
 * 覆盖三层状态【独立组合】：signupStatus × userSignupStatus × liveStatus，
 * 并按业务规则演示直播/回放按钮的显隐：
 *   - 未结束 + 配 liveRoomId + canLive → 显示「直播」（liveStatus=living 进行中）
 *   - 已结束(liveStatus=ended)         → 不显示直播；若 replayEnabled+replayUrl → 显示「回放」
 *   - 未配 liveRoomId / canLive=false  → 不显示直播
 * 同时覆盖：超长文案/中英混排、可选字段缺失（无 coverImage/liveRoomId/replayUrl）。
 * 场景：empty → 空日程/空报名观众；error → 抛错演示错误态。
 */
import type {
  Activity,
  ActivityDetail,
  ActivityEditInput,
  ActivityOwnerOption,
  AgendaCategory,
  AgendaEditInput,
  CheckinInfo,
  CheckinRefresh,
  EditableActivity,
  ImportAnalyzeResult,
  ImportConfirmInput,
  ImportConfirmResult,
  ManagedActivity,
  ManagedAgenda,
  ManagedSpeaker,
  MyScheduleResult,
  ScheduleDay,
  ScheduleQuery,
  SignupParams,
  SignupResult,
  SpeakerEditInput,
  Stage,
} from '@/types'
import { clone, failIfErrorScenario, isScenario, placeholderImage } from './_shared'

// 分舞台：1:1 还原原型 schedule.html 的 14 个分舞台筛选片（演示动态显示 + 展开/收起）。
// 活动仅引用 s1/s2/s3（其余分舞台无活动，选中演示「该分舞台暂无活动」空态边界）。
const stages: Stage[] = [
  { id: 's1', name: { zh: '主论坛', en: 'Main Forum' }, sortOrder: 1, enabled: true },
  { id: 's2', name: { zh: 'HICOOL会客厅(B1)', en: 'HICOOL Lounge (B1)' }, sortOrder: 2, enabled: true },
  { id: 's3', name: { zh: '人工智能分舞台(1)', en: 'AI Stage (1)' }, sortOrder: 3, enabled: true },
  { id: 's4', name: { zh: '人工智能分舞台(2)', en: 'AI Stage (2)' }, sortOrder: 4, enabled: true },
  { id: 's5', name: { zh: '产业合作分舞台', en: 'Industry Cooperation Stage' }, sortOrder: 5, enabled: true },
  { id: 's6', name: { zh: '创投对接舞台(1)', en: 'VC Matchmaking Stage (1)' }, sortOrder: 6, enabled: true },
  { id: 's7', name: { zh: '创投对接舞台(2)', en: 'VC Matchmaking Stage (2)' }, sortOrder: 7, enabled: true },
  { id: 's8', name: { zh: '海外创新舞台', en: 'Overseas Innovation Stage' }, sortOrder: 8, enabled: true },
  { id: 's9', name: { zh: '国际人才招聘市集', en: 'Intl Talent Recruitment Fair' }, sortOrder: 9, enabled: true },
  { id: 's10', name: { zh: '港澳创新分舞台', en: 'HK & Macao Innovation Stage' }, sortOrder: 10, enabled: true },
  { id: 's11', name: { zh: '青年创业梦想计划分舞台', en: 'Youth Entrepreneurship Stage' }, sortOrder: 11, enabled: true },
  { id: 's12', name: { zh: '闭门会', en: 'Closed-door Session' }, sortOrder: 12, enabled: true },
  { id: 's13', name: { zh: 'HICOOL科技文化消费节', en: 'HICOOL Tech & Culture Festival' }, sortOrder: 13, enabled: true },
  { id: 's14', name: { zh: '产业合作分舞台2(B1)', en: 'Industry Cooperation Stage 2 (B1)' }, sortOrder: 14, enabled: false },
]

// 议程分类库（库中单选）。c1-c3 既有（US-035 详情页消费）；c4-c6 为 US-079 议程管理补齐
// （1:1 还原 agenda-edit.html 类型 chips：致辞/演讲/圆桌/其他），新增项为加性扩展不破坏既有消费方。
const categories: AgendaCategory[] = [
  { id: 'c1', name: { zh: '主旨演讲', en: 'Keynote' }, sortOrder: 1, enabled: true },
  { id: 'c2', name: { zh: '圆桌对话', en: 'Panel' }, sortOrder: 2, enabled: true },
  { id: 'c3', name: { zh: '项目路演', en: 'Pitch' }, sortOrder: 3, enabled: true },
  { id: 'c4', name: { zh: '致辞', en: 'Address' }, sortOrder: 4, enabled: true },
  { id: 'c5', name: { zh: '演讲', en: 'Talk' }, sortOrder: 5, enabled: true },
  { id: 'c6', name: { zh: '其他', en: 'Other' }, sortOrder: 6, enabled: true },
]

/**
 * 活动矩阵：每条命中一组不同的三层状态 + 直播/回放分支，覆盖边界态。
 * 字段顺序与 Activity 契约一致；coverImage/liveRoomId/replayUrl 故意在部分项缺省（可选字段缺失）。
 */
const activities: Activity[] = [
  // A1：报名开放 + 未报名 + 直播中（配房间号+可直播）→ 显示「直播中」。超长中英混排标题。
  {
    id: 'act_1',
    title: {
      zh: '开幕式主旨演讲：全球硬科技创业的下一个十年与中国创新力量的全球化路径深度对话',
      en: 'Opening Keynote: The Next Decade of Global Deep-Tech Entrepreneurship and the Globalization Path of China Innovation',
    },
    date: '2026-08-18',
    startTime: '09:30',
    endTime: '11:00',
    location: { zh: '北京·国家会议中心 A 厅', en: 'CNCC Hall A, Beijing' },
    stageId: 's1',
    coverImage: placeholderImage('act1'),
    signupStatus: 'open',
    userSignupStatus: 'not_signed',
    liveStatus: 'living',
    liveRoomId: 'pl-room-001',
    canLive: true,
    replayEnabled: false,
    frontBaseCount: 800,
    registerCount: 126,
  },
  // A2：报名开放 + 已报名 + 直播未开始（配房间号）→ 显示「直播」(未开始态) + 已报名标记。
  {
    id: 'act_2',
    title: { zh: '产业投资人圆桌', en: 'Investor Panel' },
    date: '2026-08-18',
    startTime: '13:30',
    endTime: '15:00',
    location: { zh: '分论坛 A 厅', en: 'Forum A Room' },
    stageId: 's2',
    coverImage: placeholderImage('act2'),
    signupStatus: 'open',
    userSignupStatus: 'signed',
    liveStatus: 'not_started',
    liveRoomId: 'pl-room-002',
    canLive: true,
    replayEnabled: false,
    frontBaseCount: 300,
    registerCount: 88,
  },
  // A3：报名关闭 + 已结束 + 直播已结束 + 回放开启且有链接 → 不显示直播，显示「回放」。
  {
    id: 'act_3',
    title: { zh: '闭门技术深潜（已结束）', en: 'Closed-door Tech Deep Dive (ended)' },
    date: '2026-08-18',
    startTime: '15:30',
    endTime: '17:00',
    location: { zh: '创投路演舞台', en: 'Pitch Stage' },
    stageId: 's3',
    coverImage: placeholderImage('act3'),
    signupStatus: 'closed',
    userSignupStatus: 'ended',
    liveStatus: 'ended',
    liveRoomId: 'pl-room-003',
    canLive: true,
    replayEnabled: true,
    replayUrl: 'https://example.com/replay/act3',
    frontBaseCount: 150,
    registerCount: 150,
  },
  // A4：名额已满 + 未报名 + 直播未开始 + 未配 liveRoomId → 不显示直播；无 coverImage（可选缺失）。
  {
    id: 'act_4',
    title: { zh: '创业者闭门晚宴', en: 'Founders Dinner' },
    date: '2026-08-19',
    startTime: '18:30',
    endTime: '21:00',
    location: { zh: '宴会厅', en: 'Banquet Hall' },
    stageId: 's1',
    signupStatus: 'full',
    userSignupStatus: 'not_signed',
    liveStatus: 'not_started',
    canLive: false,
    replayEnabled: false,
    frontBaseCount: 120,
    registerCount: 200,
  },
  // A5：报名未开始 + 未报名 + 直播未开始 → 「报名未开始」；无 coverImage、无直播配置。
  {
    id: 'act_5',
    title: { zh: '场景化 AI 应用工作坊', en: 'Applied AI Workshop' },
    date: '2026-08-19',
    startTime: '10:00',
    endTime: '12:00',
    location: { zh: '分论坛 A 厅', en: 'Forum A Room' },
    stageId: 's2',
    signupStatus: 'not_started',
    userSignupStatus: 'not_signed',
    liveStatus: 'not_started',
    canLive: false,
    replayEnabled: false,
    frontBaseCount: 0,
    registerCount: 0,
  },
  // A6：报名开放 + 已报名(用户视角已结束) + 直播已结束 + 回放开启但【无链接】→ 回放入口不可用（边界）。
  {
    id: 'act_6',
    title: { zh: '路演决赛 Demo Day', en: 'Pitch Final · Demo Day' },
    date: '2026-08-19',
    startTime: '14:00',
    endTime: '16:30',
    location: { zh: '创投路演舞台', en: 'Pitch Stage' },
    stageId: 's3',
    coverImage: placeholderImage('act6'),
    signupStatus: 'open',
    userSignupStatus: 'ended',
    liveStatus: 'ended',
    liveRoomId: 'pl-room-006',
    canLive: true,
    replayEnabled: true,
    frontBaseCount: 500,
    registerCount: 410,
  },
]

const scheduleDays: ScheduleDay[] = [
  {
    date: '2026-08-18',
    label: { zh: 'Day 1 · 8月18日', en: 'Day 1 · Aug 18' },
    activities: activities.filter((a) => a.date === '2026-08-18'),
  },
  {
    date: '2026-08-19',
    label: { zh: 'Day 2 · 8月19日', en: 'Day 2 · Aug 19' },
    activities: activities.filter((a) => a.date === '2026-08-19'),
  },
]

export function stagesMock(): Stage[] {
  if (isScenario('empty')) return []
  failIfErrorScenario('分舞台加载失败')
  return clone(stages).filter((s) => s.enabled).sort((a, b) => a.sortOrder - b.sortOrder)
}

export function agendaCategoriesMock(): AgendaCategory[] {
  return clone(categories).filter((c) => c.enabled).sort((a, b) => a.sortOrder - b.sortOrder)
}

export function scheduleListMock(query?: ScheduleQuery): ScheduleDay[] {
  if (isScenario('empty')) return []
  failIfErrorScenario('日程加载失败')
  let days = clone(scheduleDays)
  if (query?.date) days = days.filter((d) => d.date === query.date)
  if (query?.stageId) {
    days = days.map((d) => ({
      ...d,
      activities: d.activities.filter((a) => a.stageId === query.stageId),
    }))
  }
  return days
}

export function myScheduleMock(): MyScheduleResult {
  failIfErrorScenario('我的日程加载失败')
  // 后台『我的日程显示开关』默认开启（§3.3.2）；关闭态由页面 dev 预览（?closed=1）演示。
  // empty 场景：开关开启但已报名为空，演示「尚未报名」空态。
  const days = isScenario('empty')
    ? []
    : clone(scheduleDays)
        // 我的日程 = 用户已报名（signed/ended）的活动，保留各自原始状态。
        .map((d) => ({
          ...d,
          activities: d.activities.filter((a) => a.userSignupStatus !== 'not_signed'),
        }))
        .filter((d) => d.activities.length > 0)
  return { visible: true, days }
}

export function activityDetailMock(id: string): ActivityDetail {
  failIfErrorScenario('活动详情加载失败')
  const base = clone(activities.find((a) => a.id === id) ?? activities[0])
  return {
    ...base,
    id,
    // 详情必有封面（契约要求 string），无封面活动回退占位图。
    coverImage: base.coverImage ?? placeholderImage(`detail-${id}`),
    intro: {
      zh: '本场聚焦全球硬科技创业趋势，邀请来自人工智能、新能源、生命科学、先进制造等赛道的顶尖创业者与投资人，围绕技术拐点、商业化路径与跨境协作展开深度对话，并设置现场问答与项目对接环节。',
      en: 'This session focuses on global deep-tech entrepreneurship across AI, new energy, life sciences and advanced manufacturing, featuring in-depth dialogue on inflection points, commercialization and cross-border collaboration, followed by live Q&A and matchmaking.',
    },
    agendaCategories: clone(categories),
    agenda: [
      {
        id: 'ag1',
        categoryId: 'c1',
        title: { zh: '主旨演讲：下一个十年', en: 'Keynote: The Next Decade' },
        startTime: '09:30',
        endTime: '10:10',
        speakerIds: ['sp1'],
        description: { zh: '宏观视角下的创新方向。', en: 'Innovation directions at scale.' },
        bpUrl: 'https://example.com/bp/ag1.pdf',
      },
      {
        // 议程项可选字段缺失：无 description、无 bpUrl。
        id: 'ag2',
        categoryId: 'c2',
        title: { zh: '圆桌：从实验室到全球市场', en: 'Panel: From Lab to Global Market' },
        startTime: '10:20',
        endTime: '11:00',
        speakerIds: ['sp1', 'sp2'],
      },
    ],
    // 6 位嘉宾：默认展示前若干位 + 「更多」展开（演示 speaker-row expand）。
    speakers: [
      {
        id: 'sp1',
        name: { zh: '张未来', en: 'Zhang Future' },
        avatar: placeholderImage('sp1', 200, 200),
        company: { zh: '某科技集团', en: 'A Tech Group' },
        title: { zh: '董事长', en: 'Chairman' },
        bio: { zh: '深耕硬科技二十年。', en: 'Two decades in deep tech.' },
        sortWeight: 1,
        isGuestCard: true,
      },
      {
        // 嘉宾可选字段缺失：无 bio、isGuestCard 未提供（无名片入口）。
        id: 'sp2',
        name: { zh: '李远见', en: 'Li Vision' },
        avatar: placeholderImage('sp2', 200, 200),
        company: { zh: '远见资本', en: 'Vision Capital' },
        title: { zh: '管理合伙人', en: 'Managing Partner' },
        sortWeight: 2,
      },
      {
        id: 'sp3',
        name: { zh: '王知行', en: 'Wang Action' },
        avatar: placeholderImage('sp3', 200, 200),
        company: { zh: '清华大学', en: 'Tsinghua University' },
        title: { zh: '教授', en: 'Professor' },
        sortWeight: 3,
        isGuestCard: true,
      },
      {
        id: 'sp4',
        name: { zh: '陈致远', en: 'Chen Reach' },
        avatar: placeholderImage('sp4', 200, 200),
        company: { zh: 'AI 研究院', en: 'AI Institute' },
        title: { zh: '院长', en: 'Dean' },
        sortWeight: 4,
        isGuestCard: true,
      },
      {
        id: 'sp5',
        name: { zh: '刘济世', en: 'Liu Impact' },
        avatar: placeholderImage('sp5', 200, 200),
        company: { zh: '某独角兽企业', en: 'A Unicorn' },
        title: { zh: 'CTO', en: 'CTO' },
        sortWeight: 5,
      },
      {
        id: 'sp6',
        name: { zh: '赵明心', en: 'Zhao Vision' },
        avatar: placeholderImage('sp6', 200, 200),
        company: { zh: '媒体集团', en: 'Media Group' },
        title: { zh: '主编', en: 'Editor-in-Chief' },
        sortWeight: 6,
        isGuestCard: true,
      },
    ],
    // 报名观众：empty 场景置空以演示「报名观众」空态。
    // 覆盖边界：有/无邮箱（支持邮件联系 / 仅可提交交流意向）、有/无 intro、嘉宾/普通观众点卡分流、多身份徽标。
    audiences: isScenario('empty')
      ? []
      : [
          {
            userId: 'u_2001',
            name: '赵雷',
            avatar: placeholderImage('u2001', 200, 200),
            company: { zh: '某创业公司', en: 'A Startup' },
            title: { zh: 'CEO', en: 'CEO' },
            isGuest: false,
            identity: { code: 'entrepreneur', label: { zh: '创业者', en: 'Founder' } },
            intro: {
              zh: '希望能与同行深入交流 AI 在企业管理和供应链优化中的实际应用，寻找合作伙伴。',
              en: 'Keen to exchange on AI in management and supply-chain optimization, and to find partners.',
            },
            email: 'zhaolei@example.com',
          },
          {
            userId: 'u_2002',
            name: '孙悦',
            avatar: placeholderImage('u2002', 200, 200),
            company: { zh: '某投资机构', en: 'A VC Firm' },
            title: { zh: '分析师', en: 'Analyst' },
            isGuest: false,
            identity: { code: 'investor', label: { zh: '投资机构', en: 'Investor' } },
            intro: {
              zh: '关注早期 AI 和生命科学赛道，正在积极寻找 Pre-A 及 A 轮项目，欢迎创始人主动沟通。',
              en: 'Focused on early-stage AI and life sciences; actively sourcing Pre-A / A rounds.',
            },
            // 无 email：仅可提交交流意向（边界）。
          },
          {
            userId: 'u_2003',
            name: '陈嘉宾',
            avatar: placeholderImage('u2003', 200, 200),
            company: { zh: '某独角兽企业', en: 'A Unicorn' },
            title: { zh: '创始人兼 CEO', en: 'Founder & CEO' },
            isGuest: true,
            identity: { code: 'media', label: { zh: '媒体', en: 'Media' } },
            // 无 intro：演示卡片留言缺省。
            email: 'chen@example.com',
          },
        ],
  }
}

export function submitSignupMock(params: SignupParams): SignupResult {
  failIfErrorScenario('报名提交失败，请稍后重试')
  // act_4（名额已满）演示需先购票分支；其余正常成功。
  if (params.activityId === 'act_4') {
    return {
      success: false,
      needPurchase: true,
      message: { zh: '请先购票后再报名该活动', en: 'Please purchase a ticket before signing up.' },
    }
  }
  return {
    success: true,
    needPurchase: false,
    message: { zh: '报名成功！已加入到您的日程', en: 'Signed up! Added to your schedule.' },
  }
}

/**
 * 我负责的活动（活动管理首页 US-076）。
 * 管理 mock 与前台 mock 分离：返回管理视图模型（含 浏览量 等管理可见数据）。
 * empty 场景 → 非活动负责人（null，页面渲染门控态）；error → 抛错演示错误态。
 * 文案/概览数据 1:1 还原 activity-manage.html（demo 数据：开幕式 · 9月18日 09:00-10:30 · A区主会场）；
 * 浏览量为 AC#3 要求的管理可见数据（原型概览仅 3 项，按 AC 补 浏览量、无签到数）。
 * id 默认 act_1，使「报名人数」可进入既有活动详情（getActivityDetail）报名观众 Tab。
 */
export function managedActivityMock(id?: string): ManagedActivity | null {
  failIfErrorScenario('活动管理加载失败')
  if (isScenario('empty')) return null
  return clone<ManagedActivity>({
    id: id ?? 'act_1',
    title: {
      zh: 'HICOOL 2026 全球创业者峰会 开幕式',
      en: 'HICOOL 2026 Global Entrepreneurs Summit · Opening Ceremony',
    },
    status: 'ongoing',
    date: '2026-09-18',
    startTime: '09:00',
    endTime: '10:30',
    location: { zh: 'A 区主会场', en: 'Hall A Main Venue' },
    viewCount: 2156,
    signupCount: 128,
    speakerCount: 4,
    agendaCount: 5,
    signupEnabled: true,
    checkinReady: true,
  })
}

/** 活动开启/关闭（报名开关 US-076）。mock 直接回显请求状态。 */
export function toggleManagedActivityOpenMock(_id: string, open: boolean): { open: boolean } {
  failIfErrorScenario('操作失败，请稍后重试')
  return { open }
}

// ─────────────────────────────────────────────────────────────────────────────
// 活动签到码（活动签到码页，移动 US-081）：展示签到二维码 + 活动信息 + 签到统计 + 刷新。
// 管理子页（自 activity-manage 运营工具进入）；门控同 US-076「绑定即权限」。
// ─────────────────────────────────────────────────────────────────────────────

/** 签到令牌：活动 id + 轮换时间戳（每次不同 → 二维码视觉随之轮换；真实由后端签发安全令牌）。 */
function makeCheckinToken(activityId: string): string {
  return `HICOOL-CHECKIN:${activityId}:${Date.now()}`
}

/**
 * 活动签到码信息（活动签到码页 US-081）。
 * empty 场景 → 非活动负责人（null，页面渲染门控态）；error → 抛错演示错误态。
 * 活动信息 1:1 与 managedActivityMock 一致（开幕式 · 9月18日 09:00-10:30 · A区主会场）；
 * qrContent 含轮换时间戳令牌（原型「二维码每30秒自动刷新，保证签到安全」），签到统计 1:1 原型 demo（86/42）。
 */
export function checkinInfoMock(id?: string): CheckinInfo | null {
  failIfErrorScenario('签到码加载失败')
  if (isScenario('empty')) return null
  const activityId = id ?? 'act_1'
  return clone<CheckinInfo>({
    activityId,
    title: {
      zh: 'HICOOL 2026 全球创业者峰会 开幕式',
      en: 'HICOOL 2026 Global Entrepreneurs Summit · Opening Ceremony',
    },
    date: '2026-09-18',
    startTime: '09:00',
    endTime: '10:30',
    location: { zh: 'A 区主会场', en: 'Hall A Main Venue' },
    qrContent: makeCheckinToken(activityId),
    checkedCount: 86,
    uncheckedCount: 42,
  })
}

/**
 * 刷新签到码（US-081）：轮换二维码令牌 + 回最新签到统计。
 * mock 统计保持稳定（无真实签到发生），可见变化为二维码矩阵随令牌轮换；真实由后端签发新令牌与最新统计。
 */
export function refreshCheckinCodeMock(activityId: string): CheckinRefresh {
  failIfErrorScenario('刷新失败，请稍后重试')
  return {
    qrContent: makeCheckinToken(activityId),
    checkedCount: 86,
    uncheckedCount: 42,
  }
}

// ─────────────────────────────────────────────────────────────────────────────
// 编辑活动页（移动 US-077）：可编辑活动回填 + 负责人候选 + 保存。
// ─────────────────────────────────────────────────────────────────────────────

/** 负责人候选用户列表（编辑活动页「负责人」多选）。 */
const activityOwners: ActivityOwnerOption[] = [
  { id: 'u_owner_1', name: { zh: '张未来', en: 'Zhang Future' }, company: { zh: '组委会', en: 'Organizing Committee' }, title: { zh: '活动负责人', en: 'Activity Lead' } },
  { id: 'u_owner_2', name: { zh: '李运营', en: 'Li Ops' }, company: { zh: '组委会', en: 'Organizing Committee' }, title: { zh: '运营经理', en: 'Ops Manager' } },
  { id: 'u_owner_3', name: { zh: '王协调', en: 'Wang Coord' }, company: { zh: '组委会', en: 'Organizing Committee' }, title: { zh: '现场协调', en: 'On-site Coordinator' } },
  { id: 'u_owner_4', name: { zh: '陈嘉宾', en: 'Chen Guest' }, company: { zh: '内容组', en: 'Content Team' }, title: { zh: '嘉宾对接', en: 'Speaker Liaison' } },
  { id: 'u_owner_5', name: { zh: '刘媒体', en: 'Liu Media' }, company: { zh: '传播组', en: 'PR Team' }, title: { zh: '媒体对接', en: 'Media Liaison' } },
]

export function activityOwnerOptionsMock(): ActivityOwnerOption[] {
  failIfErrorScenario('负责人列表加载失败')
  return clone(activityOwners)
}

/**
 * 可编辑活动回填（编辑活动页 US-077）。
 * 默认值 1:1 还原 activity-edit.html（开幕式 · 主论坛 · 2026-08-29 09:00-10:30 · A区 主会场 · 上限 200）；
 * 直播配置补全（直播开关默认开 + 保利威房间号；回放默认关，演示「回放链接随回放开关显隐」边界）。
 * error 场景 → 抛错演示加载错误态（页面可重试）。
 */
export function editableActivityMock(id?: string): EditableActivity {
  failIfErrorScenario('活动加载失败')
  return clone<EditableActivity>({
    id: id ?? 'act_1',
    cover: '',
    stageId: 's1',
    name: { zh: 'HICOOL 2026全球创业者峰会 开幕式', en: 'HICOOL 2026 Global Entrepreneurs Summit · Opening Ceremony' },
    ownerIds: ['u_owner_1'],
    date: '2026-08-29',
    startTime: '09:00',
    endTime: '10:30',
    location: { zh: 'A区 主会场', en: 'Hall A Main Venue' },
    capacity: 200,
    frontBaseCount: 800,
    intro: {
      zh: 'HICOOL 2026全球创业者峰会汇聚顶尖学者与产业领袖，共探大模型时代的技术突破与商业落地...',
      en: 'HICOOL 2026 Global Entrepreneurs Summit gathers top scholars and industry leaders to explore tech breakthroughs and commercialization in the era of large models...',
    },
    liveEnabled: true,
    liveRoomId: 'pl-room-001',
    replayEnabled: false,
    replayUrl: '',
  })
}

/** 保存活动编辑（US-077）。mock 回显活动 id（真实由后端落库并按归属校验）。 */
export function updateActivityMock(id: string, _input: ActivityEditInput): { id: string } {
  failIfErrorScenario('保存失败，请稍后重试')
  return { id }
}

// ─────────────────────────────────────────────────────────────────────────────
// 活动嘉宾管理（嘉宾列表与编辑页，移动 US-078）。
// 管理 mock 与前台分离：ManagedSpeaker 含可编辑全字段（手机/邮箱/演讲主题/排序权重）。
// 数据 1:1 还原 speaker-list.html 的 4 位嘉宾（张伟/李明/王芳/陈刚）；按 sortWeight 升序。
// mock 无状态：删除/排序由页面侧乐观更新呈现，真后端按归属落库。
// ─────────────────────────────────────────────────────────────────────────────
const managedSpeakers: ManagedSpeaker[] = [
  {
    id: 'sp_1',
    name: { zh: '张伟', en: 'Zhang Wei' },
    company: { zh: '清华大学', en: 'Tsinghua University' },
    title: { zh: '教授', en: 'Professor' },
    phone: '13800138001',
    email: 'zhangwei@example.com',
    topic: { zh: '大模型时代的产学研融合', en: 'Industry–Academia Integration in the LLM Era' },
    bio: {
      zh: '清华大学计算机系教授，长期从事人工智能与大模型研究，主持多项国家级科研项目。',
      en: 'Professor at Tsinghua University, focusing on AI and large language model research, leading multiple national research projects.',
    },
    sortWeight: 1,
  },
  {
    id: 'sp_2',
    name: { zh: '李明', en: 'Li Ming' },
    company: { zh: '北大医学院', en: 'Peking University Health Science Center' },
    title: { zh: '博士', en: 'Ph.D.' },
    phone: '13800138002',
    email: '',
    topic: { zh: 'AI 辅助诊疗的临床落地', en: 'Clinical Adoption of AI-Assisted Diagnosis' },
    bio: { zh: '专注医疗人工智能与精准医学交叉研究。', en: 'Focused on medical AI and precision medicine.' },
    sortWeight: 2,
  },
  {
    id: 'sp_3',
    name: { zh: '王芳', en: 'Wang Fang' },
    company: { zh: '某科技公司', en: 'A Tech Company' },
    title: { zh: 'CTO', en: 'CTO' },
    phone: '',
    email: 'wangfang@example.com',
    // topic 缺省：演示「演讲主题」可选缺失。
    bio: { zh: '十五年技术研发与团队管理经验。', en: '15 years of R&D and team management experience.' },
    sortWeight: 3,
  },
  {
    id: 'sp_4',
    name: { zh: '陈刚', en: 'Chen Gang' },
    company: { zh: 'AI 研究院', en: 'AI Research Institute' },
    title: { zh: '院长', en: 'Dean' },
    // phone/email/topic/bio 全缺省：演示选填字段缺失、编辑回填空值边界。
    sortWeight: 4,
  },
]

/** 当前活动嘉宾列表（管理视图，US-078）。empty 场景 → 空列表（页面渲染空态）。 */
export function myActivitySpeakersMock(_activityId?: string): ManagedSpeaker[] {
  failIfErrorScenario('嘉宾列表加载失败')
  if (isScenario('empty')) return []
  return clone(managedSpeakers).sort((a, b) => a.sortWeight - b.sortWeight)
}

/** 可编辑嘉宾回填（US-078）。命中 id 取对应嘉宾，未命中回退首位（dev 直达兜底）。 */
export function editableSpeakerMock(id: string): ManagedSpeaker {
  failIfErrorScenario('嘉宾加载失败')
  const hit = managedSpeakers.find((s) => s.id === id) ?? managedSpeakers[0]
  return clone(hit)
}

/** 新增嘉宾（US-078）。mock 回显新 id（真实由后端落库并归属当前活动）。 */
export function createSpeakerMock(_activityId: string, _input: SpeakerEditInput): { id: string } {
  failIfErrorScenario('保存失败，请稍后重试')
  return { id: `sp_new_${Date.now()}` }
}

/** 保存嘉宾编辑（US-078）。mock 回显嘉宾 id。 */
export function updateSpeakerMock(id: string, _input: SpeakerEditInput): { id: string } {
  failIfErrorScenario('保存失败，请稍后重试')
  return { id }
}

/** 删除嘉宾（US-078）。mock 恒成功（真后端按归属校验）。 */
export function deleteSpeakerMock(_id: string): { deleted: boolean } {
  failIfErrorScenario('删除失败，请稍后重试')
  return { deleted: true }
}

/** 嘉宾排序持久化（US-078）。mock 恒成功（真后端按 orderedIds 落库 sortWeight）。 */
export function reorderSpeakersMock(_activityId: string, _orderedIds: string[]): { success: boolean } {
  failIfErrorScenario('排序保存失败，请稍后重试')
  return { success: true }
}

// ─────────────────────────────────────────────────────────────────────────────
// 活动议程管理（议程列表与编辑页，移动 US-079）。
// 数据 1:1 还原 agenda-list.html 的 5 项议程（致辞/演讲/演讲/圆桌/其他，09:00–10:30）；
// categoryId 映射议程分类库 categories（c4致辞/c5演讲/c2圆桌对话/c6其他）；
// speakerIds 映射 managedSpeakers（sp_1张伟/sp_2李明/sp_3王芳/sp_4陈刚），列表副行 = 关联嘉宾名。
// 覆盖边界：有/无 endTime、有/无 bpUrl、单/多关联嘉宾、无关联嘉宾（末项「活动结束」，原型「全体嘉宾」为演示自由文案）。
// 列表恒按 startTime 升序；mock 无状态，删除由页面侧乐观更新呈现，真后端按归属落库。
// ─────────────────────────────────────────────────────────────────────────────
const managedAgendas: ManagedAgenda[] = [
  {
    id: 'ag_1',
    categoryId: 'c4',
    title: { zh: '开幕致辞', en: 'Opening Address' },
    startTime: '09:00',
    endTime: '09:20',
    speakerIds: ['sp_4'],
    description: {
      zh: '欢迎出席 HICOOL 2026 全球创业者峰会，共同见证创业创新新篇章的开启。',
      en: 'Welcome to the HICOOL 2026 Global Entrepreneurs Summit, opening a new chapter of innovation.',
    },
    bpUrl: 'https://example.com/bp/ag_1.pdf',
  },
  {
    id: 'ag_2',
    categoryId: 'c5',
    title: { zh: '主旨演讲：大模型的下一步', en: 'Keynote: The Next Step of Large Models' },
    startTime: '09:20',
    endTime: '09:50',
    speakerIds: ['sp_1'],
    description: {
      zh: '探讨大语言模型在多模态、推理能力与商业落地方面的最新进展与未来方向。',
      en: 'Exploring the latest progress and future directions of LLMs in multimodality, reasoning and commercialization.',
    },
  },
  {
    id: 'ag_3',
    categoryId: 'c5',
    title: { zh: 'AI 赋能产业的中国实践', en: 'AI-Empowered Industry: China Practice' },
    startTime: '09:50',
    endTime: '10:10',
    speakerIds: ['sp_2'],
    description: {
      zh: '聚焦 AI 技术在医疗、制造、金融等垂直领域的落地案例与规模化路径。',
      en: 'Focusing on AI adoption cases and scaling paths in healthcare, manufacturing and finance.',
    },
  },
  {
    id: 'ag_4',
    categoryId: 'c2',
    title: { zh: '圆桌：AGI 的机遇与挑战', en: 'Panel: Opportunities and Challenges of AGI' },
    startTime: '10:10',
    endTime: '10:30',
    speakerIds: ['sp_3', 'sp_4', 'sp_1', 'sp_2'],
    description: {
      zh: '四位顶尖学者与产业领袖共同探讨通用人工智能对商业与社会的深远影响。',
      en: 'Four leading scholars and industry leaders discuss the profound impact of AGI on business and society.',
    },
  },
  {
    // 末项「活动结束」：无 endTime、无关联嘉宾、无 bpUrl（演示选填字段缺失 + 时间轴末点空心灰圆）。
    id: 'ag_5',
    categoryId: 'c6',
    title: { zh: '活动结束', en: 'Closing' },
    startTime: '10:30',
    speakerIds: [],
    description: {
      zh: '合影留念，自由交流，感谢所有嘉宾与观众的参与。',
      en: 'Group photo and free networking. Thanks to all speakers and guests.',
    },
  },
]

/** 当前活动议程列表（管理视图，按 startTime 升序，US-079）。empty 场景 → 空列表（页面渲染空态）。 */
export function myActivityAgendasMock(_activityId?: string): ManagedAgenda[] {
  failIfErrorScenario('议程列表加载失败')
  if (isScenario('empty')) return []
  return clone(managedAgendas).sort((a, b) => a.startTime.localeCompare(b.startTime))
}

/** 可编辑议程回填（US-079）。命中 id 取对应议程，未命中回退首项（dev 直达兜底）。 */
export function editableAgendaMock(id: string): ManagedAgenda {
  failIfErrorScenario('议程加载失败')
  const hit = managedAgendas.find((a) => a.id === id) ?? managedAgendas[0]
  return clone(hit)
}

/** 新增议程（US-079）。mock 回显新 id（真实由后端落库并归属当前活动）。 */
export function createAgendaMock(_activityId: string, _input: AgendaEditInput): { id: string } {
  failIfErrorScenario('保存失败，请稍后重试')
  return { id: `ag_new_${Date.now()}` }
}

/** 保存议程编辑（US-079）。mock 回显议程 id。 */
export function updateAgendaMock(id: string, _input: AgendaEditInput): { id: string } {
  failIfErrorScenario('保存失败，请稍后重试')
  return { id }
}

/** 删除议程（US-079）。mock 恒成功（真后端按归属校验）。 */
export function deleteAgendaMock(_id: string): { deleted: boolean } {
  failIfErrorScenario('删除失败，请稍后重试')
  return { deleted: true }
}

// ─────────────────────────────────────────────────────────────────────────────
// AI 智能导入（移动 US-080）：文档分析（识别嘉宾+议程初稿）+ 确认导入（落库）。
// 识别结果 1:1 还原 ai-import.html 的 4 位嘉宾 + 5 条议程，覆盖联系方式边界：
//   陈刚 手机+邮箱全有 / 张伟 仅邮箱 / 李明 手机邮箱皆无 / 王芳 仅手机
//   → 演示「识别到手机或邮箱→将建账号」提示（account-hint）的有/无两态（李明无、其余有）。
// 议程类型映射议程分类库（c4致辞/c5演讲/c2圆桌对话/c6其他，与 US-079 managedAgendas 同口径）。
// error 场景 → 抛错演示「分析失败/导入失败」错误态。
// ─────────────────────────────────────────────────────────────────────────────

/** AI 文档分析（US-080）。mock 恒返回演示初稿；真实由后端 AI 解析上传文档。 */
export function analyzeImportDocMock(_activityId?: string, _fileName?: string): ImportAnalyzeResult {
  failIfErrorScenario('文档分析失败，请重试')
  return {
    speakers: [
      {
        key: 'is_1',
        name: '陈刚',
        org: 'AI 研究院 · 院长',
        phone: '13800138000',
        email: 'chengang@example.com',
        bio: '国内知名人工智能研究机构负责人，推动多项国家级AI重大项目。',
      },
      {
        key: 'is_2',
        name: '张伟',
        org: '清华大学 · 教授',
        phone: '',
        email: 'zhangwei@example.com',
        bio: '长期从事自然语言处理与大模型研究，发表顶会论文200余篇。',
      },
      {
        key: 'is_3',
        name: '李明',
        org: '北大医学院 · 博士',
        phone: '',
        email: '',
        bio: '聚焦AI技术在医疗、制造等垂直领域的落地案例与规模化路径。',
      },
      {
        key: 'is_4',
        name: '王芳',
        org: '某互联网大厂 · CTO',
        phone: '13900139000',
        email: '',
        bio: '技术管理专家，在大模型微调和边缘计算方向有独特视角。',
      },
    ],
    agendas: [
      { key: 'ia_1', time: '09:00 - 09:20', categoryId: 'c4', title: '开幕致辞', speakerText: '陈刚 · AI研究院院长' },
      { key: 'ia_2', time: '09:20 - 09:50', categoryId: 'c5', title: '主旨演讲：大模型的下一步', speakerText: '张伟 · 清华大学教授' },
      { key: 'ia_3', time: '09:50 - 10:10', categoryId: 'c5', title: 'AI 赋能产业的中国实践', speakerText: '李明 · 北大医学院博士' },
      { key: 'ia_4', time: '10:10 - 10:30', categoryId: 'c2', title: '圆桌对话：AGI 的机遇与挑战', speakerText: '王芳 / 陈刚 / 张伟 / 李明' },
      { key: 'ia_5', time: '10:30', categoryId: 'c6', title: '活动结束 · 自由交流', speakerText: '全体嘉宾' },
    ],
  }
}

/**
 * 确认导入（US-080）。mock 按校对后的草稿统计：
 *   accountCreatedCount = 含手机号或邮箱的嘉宾数（AC#3 联系方式建账号规则）。
 * 真实由后端落库（建账号、归属当前活动、议程待补分类/关联嘉宾/排序）。
 */
export function confirmImportDocMock(_activityId: string, input: ImportConfirmInput): ImportConfirmResult {
  failIfErrorScenario('导入失败，请稍后重试')
  const accountCreatedCount = input.speakers.filter(
    (s) => s.phone.trim() !== '' || s.email.trim() !== '',
  ).length
  return {
    success: true,
    speakerCount: input.speakers.length,
    agendaCount: input.agendas.length,
    accountCreatedCount,
  }
}
