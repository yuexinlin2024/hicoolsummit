/**
 * 活动域契约：分舞台 / 议程分类 / 嘉宾 / 议程 / 活动 / 日程 / 活动详情。
 * 字段对齐 PRD US-API-ACT-001。
 * 三层状态【独立判断】：signupStatus / userSignupStatus / liveStatus 不混用。
 */
import type { LangText } from './common'
import type { IdentityTag, IdentityTagCode } from './user'

/** 活动报名状态（活动维度）。 */
export type SignupStatus = 'not_started' | 'open' | 'closed' | 'full'

/** 用户报名状态（当前用户对该活动）。 */
export type UserSignupStatus = 'not_signed' | 'signed' | 'ended'

/** 直播状态。 */
export type LiveStatus = 'not_started' | 'living' | 'ended'

/** 分舞台（单活动仅归属 1 个）。 */
export interface Stage {
  id: string
  name: LangText
  sortOrder: number
  enabled: boolean
}

/** 议程分类（库中单选）。 */
export interface AgendaCategory {
  id: string
  name: LangText
  sortOrder: number
  enabled: boolean
}

/** 嘉宾。isGuestCard 为真时可进嘉宾名片（audience-card）。 */
export interface Speaker {
  id: string
  name: LangText
  avatar: string
  company: LangText
  title: LangText
  bio?: LangText
  /** 排序权重 */
  sortWeight?: number
  /** 是否提供嘉宾名片入口 */
  isGuestCard?: boolean
}

/** 活动议程项。 */
export interface Agenda {
  id: string
  categoryId: string
  title: LangText
  startTime: string
  endTime: string
  /** 关联嘉宾 id 列表 */
  speakerIds: string[]
  description?: LangText
  /** 上传的 BP 文档链接 */
  bpUrl?: string
}

/**
 * 活动卡片/列表项。前台显示报名人数 = frontBaseCount + registerCount（见 frontSignupCount）。
 * 浏览量仅记录，前台不展示，故不在该契约返回。
 */
export interface Activity {
  id: string
  title: LangText
  /** 日期 YYYY-MM-DD */
  date: string
  /** 开始时间 HH:mm */
  startTime: string
  /** 结束时间 HH:mm */
  endTime: string
  location: LangText
  /** 分舞台 id（单一归属） */
  stageId: string
  coverImage?: string
  signupStatus: SignupStatus
  userSignupStatus: UserSignupStatus
  liveStatus: LiveStatus
  /** 保利威房间号；未配则不显示直播 */
  liveRoomId?: string
  /** 是否可直播 */
  canLive: boolean
  /** 回放开关 */
  replayEnabled: boolean
  /** 回放链接 */
  replayUrl?: string
  /** 活动基数（前台显示人数的基底） */
  frontBaseCount: number
  /** 真实报名数 */
  registerCount: number
}

/**
 * 前台显示报名人数 = 活动基数 + 报名数（高频踩坑点，集中封装避免各页重复实现）。
 */
export function frontSignupCount(
  a: Pick<Activity, 'frontBaseCount' | 'registerCount'>,
): number {
  return a.frontBaseCount + a.registerCount
}

/** 日程按日聚合（日期 Tab + 当日活动）。 */
export interface ScheduleDay {
  /** 日期 YYYY-MM-DD */
  date: string
  /** Tab 文案，如 Day 1 / 5月22日 */
  label: LangText
  activities: Activity[]
}

/** 日程列表查询入参。 */
export interface ScheduleQuery {
  date?: string
  /** 分舞台单选筛选 */
  stageId?: string
}

/**
 * 我的日程响应（US-034）。
 * 除已报名日程外，携带后台『我的日程显示开关』(原始 PRD §3.3.2，默认开启)：
 *   visible=false 时页面不可达（入口隐藏由 US-071 个人中心承担）。
 * 与首页 bottomNav 的『日程 Tab 开关』(§3.3.1) 是两个独立开关。
 */
export interface MyScheduleResult {
  /** 后台『我的日程显示开关』：false 时页面不可达。缺省按开启处理。 */
  visible: boolean
  /** 已报名日程（按日聚合）。 */
  days: ScheduleDay[]
}

/**
 * 报名观众轻量名片（活动详情「报名观众」Tab，仅已填姓名者）。
 * identity/intro/email 为可选——承载原型卡片元素（身份徽标 / 留言摘要 / 邮箱可达性），缺失即隐藏对应元素。
 */
export interface AudienceLite {
  userId: string
  name: string
  avatar: string
  company: LangText
  title: LangText
  /** 是否嘉宾（点卡进 audience-card，否则 contact-card） */
  isGuest: boolean
  /** 身份徽标（创业者/投资机构/媒体/观众…），缺失则不展示徽标 */
  identity?: IdentityTag
  /** 卡片留言摘要（原型 .audience-info-msg），缺失则不展示 */
  intro?: LangText
  /** 公开邮箱：有值＝支持邮件联系（可发邮件），缺失＝仅可提交交流意向 */
  email?: string
}

/** 活动详情。 */
export interface ActivityDetail extends Activity {
  coverImage: string
  /** 活动介绍富文本 */
  intro: LangText
  agendaCategories: AgendaCategory[]
  agenda: Agenda[]
  speakers: Speaker[]
  /** 报名观众（仅已填姓名的报名用户） */
  audiences: AudienceLite[]
}

/**
 * 报名提交入参。
 * activityId 必填；其余为报名表单（活动报名表单页 US-036）填写的参会信息，
 * 仅从报名表单提交时携带——日程/详情页的「立即报名」直接报名只传 activityId，
 * 后端缺省时回退账号资料。新增字段均为可选，保持既有 submitSignup({activityId}) 调用方签名不变。
 */
export interface SignupParams {
  activityId: string
  /** 姓名 */
  name?: string
  /** 手机号 */
  phone?: string
  /** 身份标签编码（展示用，不决定权限） */
  identity?: IdentityTagCode
  /** 单位 */
  company?: string
  /** 职务 */
  title?: string
  /** 邮箱 */
  email?: string
}

/** 报名提交结果。needPurchase=true 表示未购票需先跳购票页。 */
export interface SignupResult {
  success: boolean
  needPurchase: boolean
  message: LangText
}

/** 活动运营状态（管理首页概览卡徽标）。 */
export type ManagedActivityStatus = 'ongoing' | 'upcoming' | 'ended'

/**
 * 活动管理首页（移动 US-076）的管理视图模型 —— 当前用户负责的活动。
 * 仅【活动负责人】可见（门控见 useActivityManage；userStore 现仅 token 无角色，见 US-012/US-104）。
 * 数据概览含 浏览量/报名数/嘉宾数/议程数（无签到数，AC#3）；浏览量仅管理可见，前台不展示（US-035）。
 * signupEnabled = 活动是否开启（原型「活动是否开启」开关，关闭后观众无法查看和报名）。
 */
export interface ManagedActivity {
  id: string
  title: LangText
  /** 运营状态：驱动概览卡状态徽标文案。 */
  status: ManagedActivityStatus
  /** 日期 YYYY-MM-DD（概览卡 meta 由 date + 起止时间 + 地点派生）。 */
  date: string
  /** 开始时间 HH:mm */
  startTime: string
  /** 结束时间 HH:mm */
  endTime: string
  location: LangText
  /** 浏览量（管理可见，前台不展示） */
  viewCount: number
  /** 报名人数（点击进入活动报名观众视图） */
  signupCount: number
  /** 嘉宾数 */
  speakerCount: number
  /** 议程数 */
  agendaCount: number
  /** 活动是否开启（报名开关）；关闭后观众无法查看和报名 */
  signupEnabled: boolean
  /** 签到码是否已生成（运营工具入口副标） */
  checkinReady: boolean
}

/**
 * 活动签到码信息（活动签到码页，移动 US-081）。
 * 仅【活动负责人】可见（门控见 useCheckin；getCheckinInfo 对非负责人返回 null，同 getManagedActivity）。
 * 活动信息（标题/日期/起止时间/地点）用于二维码卡片展示；
 * qrContent 为签到二维码内容，每次刷新轮换（原型「二维码每30秒自动刷新，保证签到安全」）。
 * 签到统计：checkedCount 已签到 / uncheckedCount 未签到。
 */
export interface CheckinInfo {
  activityId: string
  title: LangText
  /** 日期 YYYY-MM-DD（卡片 meta 由 date + 起止时间 + 地点派生） */
  date: string
  /** 开始时间 HH:mm */
  startTime: string
  /** 结束时间 HH:mm */
  endTime: string
  location: LangText
  /** 签到二维码内容（每次刷新轮换；真实由后端签发安全令牌） */
  qrContent: string
  /** 已签到数 */
  checkedCount: number
  /** 未签到数 */
  uncheckedCount: number
}

/** 签到码刷新结果（轮换二维码 + 最新签到统计，US-081）。 */
export interface CheckinRefresh {
  /** 轮换后的签到二维码内容 */
  qrContent: string
  /** 最新已签到数 */
  checkedCount: number
  /** 最新未签到数 */
  uncheckedCount: number
}

/**
 * 活动负责人候选（编辑活动页「负责人」多选用户列表，US-077）。
 * 后端按可指派用户列表返回；多语言展示用 {zh,en}。
 */
export interface ActivityOwnerOption {
  id: string
  name: LangText
  /** 单位（辅助识别，可选） */
  company?: LangText
  /** 职务（辅助识别，可选） */
  title?: LangText
}

/**
 * 编辑活动页（移动 US-077）的可编辑活动模型 —— 活动负责人可编辑的全量字段。
 * 含前台/管理双口径：报名上限 capacity、前台人数基数 frontBaseCount（前台显示报名人数的基底）、
 * 直播配置（直播开关 + 保利威房间号 + 回放开关 + 回放链接）。
 * 单 date + 起止 HH:mm（活动当天起止时间，1:1 原型 activity-edit.html）。
 */
export interface EditableActivity {
  id: string
  /** 活动头图（可选） */
  cover?: string
  /** 分舞台 id（库中单选） */
  stageId: string
  /** 活动名称 */
  name: LangText
  /** 负责人 id 列表（多选 ≥1） */
  ownerIds: string[]
  /** 日期 YYYY-MM-DD */
  date: string
  /** 开始时间 HH:mm */
  startTime: string
  /** 结束时间 HH:mm */
  endTime: string
  /** 活动地点 */
  location: LangText
  /** 报名人数上限（0 表示不限/未设） */
  capacity: number
  /** 前台人数基数（前台显示报名人数的基底） */
  frontBaseCount: number
  /** 活动介绍 */
  intro: LangText
  /** 直播开关 */
  liveEnabled: boolean
  /** 保利威房间号 */
  liveRoomId?: string
  /** 回放开关 */
  replayEnabled: boolean
  /** 回放链接 */
  replayUrl?: string
}

/**
 * 编辑活动提交入参（US-077）。单语表单输入 → 服务端/mock 包装 {zh,en}（同 US-063 取舍）。
 * 归属当前活动不变，入参以 activityId 定位（updateActivity(id, input)）。
 */
export interface ActivityEditInput {
  cover?: string
  stageId: string
  name: string
  ownerIds: string[]
  date: string
  startTime: string
  endTime: string
  location: string
  capacity: number
  frontBaseCount: number
  intro?: string
  liveEnabled: boolean
  liveRoomId?: string
  replayEnabled: boolean
  replayUrl?: string
}

/**
 * 活动嘉宾管理视图模型（嘉宾列表与编辑页，移动 US-078）。
 * 管理口径（区别前台 Speaker）：承载可编辑全字段 —— 头像/姓名/单位/职务/手机/邮箱/演讲主题/简介/排序权重。
 * 多语言文本走 {zh,en}（列表 pickText 显示）；编辑为单语输入，服务端/mock 包装 {zh,en}（同 US-063/077）。
 * 列表按 sortWeight 升序（数字越小越靠前）。
 */
export interface ManagedSpeaker {
  id: string
  /** 姓名 */
  name: LangText
  /** 头像（可选；无则列表用渐变首字母占位） */
  avatar?: string
  /** 单位 */
  company: LangText
  /** 职务 */
  title: LangText
  /** 手机（选填） */
  phone?: string
  /** 邮箱（选填） */
  email?: string
  /** 演讲主题（选填） */
  topic?: LangText
  /** 嘉宾简介（选填） */
  bio?: LangText
  /** 排序权重（数字越小越靠前） */
  sortWeight: number
}

/**
 * 嘉宾新增/编辑提交入参（US-078）。单语表单输入 → 服务端/mock 包装 {zh,en}（同 US-063/077 取舍）。
 * 归属当前活动不变：新增以 activityId 定位（createSpeaker(activityId, input)），编辑以 speakerId 定位（updateSpeaker(id, input)）。
 */
export interface SpeakerEditInput {
  avatar?: string
  name: string
  company: string
  title: string
  phone?: string
  email?: string
  topic?: string
  bio?: string
  sortWeight: number
}

/**
 * 活动议程管理视图模型（议程列表与编辑页，移动 US-079）。
 * 管理口径（区别前台 Agenda：endTime 必填）：endTime 选填（原型「结束时间」无 *）。
 * categoryId 取自议程分类库（getAgendaCategories，库中单选）；speakerIds 关联嘉宾（多选）。
 * 多语言文本走 {zh,en}（列表 pickText 显示）；编辑为单语输入，服务端/mock 包装 {zh,en}（同 US-063/077/078）。
 * 列表恒按 startTime 升序（时间轴）。
 */
export interface ManagedAgenda {
  id: string
  /** 议程分类 id（库中单选） */
  categoryId: string
  /** 议程标题 */
  title: LangText
  /** 开始时间 HH:mm */
  startTime: string
  /** 结束时间 HH:mm（选填） */
  endTime?: string
  /** 关联嘉宾 id 列表（多选，可为空） */
  speakerIds: string[]
  /** 议程描述（选填） */
  description?: LangText
  /** 上传的 BP 文档链接（选填；真实上传走 US-100） */
  bpUrl?: string
}

/**
 * 议程新增/编辑提交入参（US-079）。单语表单输入 → 服务端/mock 包装 {zh,en}（同 US-063/077/078 取舍）。
 * 归属当前活动不变：新增以 activityId 定位（createAgenda(activityId, input)），编辑以 agendaId 定位（updateAgenda(id, input)）。
 */
export interface AgendaEditInput {
  categoryId: string
  title: string
  startTime: string
  endTime?: string
  speakerIds: string[]
  description?: string
  bpUrl?: string
}

// ─────────────────────────────────────────────────────────────────────────────
// AI 智能导入（移动 US-080）：上传文档 → AI 识别 嘉宾/议程初稿 → 人工校对 → 确认导入。
// 识别结果为【草稿】，逐字段可编辑、逐项可删除、可重新识别；确认后落库：
//   - 嘉宾按联系方式规则建账号（识别到手机号或邮箱者，确认导入后主动创建嘉宾账号，AC#3）；
//   - 议程导入后仍需在「议程管理」补 分类/关联嘉宾/排序（AC#4）。
// 校对态为单语输入框（同 US-063/077/078/079）；确认时服务端/mock 包装多语言落库。
// ─────────────────────────────────────────────────────────────────────────────

/** AI 识别出的嘉宾初稿（人工校对态，逐字段可编辑）。 */
export interface ImportSpeakerDraft {
  /** 本地行 key（校对态增删/编辑用，非后端 id） */
  key: string
  /** 姓名 */
  name: string
  /** 单位 / 职务（原型单输入框，如「AI 研究院 · 院长」） */
  org: string
  /** 手机号（未识别则为空串） */
  phone: string
  /** 邮箱（未识别则为空串） */
  email: string
  /** 嘉宾简介 */
  bio: string
}

/** AI 识别出的议程初稿（人工校对态，逐字段可编辑）。 */
export interface ImportAgendaDraft {
  /** 本地行 key（校对态增删/编辑用，非后端 id） */
  key: string
  /** 时间段（原型单输入框，如「09:00 - 09:20」，校对态自由文本） */
  time: string
  /** 议程类型 id（取自议程分类库，库中单选；导入后在议程管理可再调整） */
  categoryId: string
  /** 议程标题 */
  title: string
  /** 嘉宾（原型自由文本，如「陈刚 · AI研究院院长」/「王芳 / 陈刚」；导入后在议程管理补关联嘉宾） */
  speakerText: string
}

/** AI 分析结果（识别出的嘉宾 + 议程初稿，进人工校对态）。 */
export interface ImportAnalyzeResult {
  speakers: ImportSpeakerDraft[]
  agendas: ImportAgendaDraft[]
}

/** 确认导入入参（人工校对后的草稿）。 */
export interface ImportConfirmInput {
  speakers: ImportSpeakerDraft[]
  agendas: ImportAgendaDraft[]
}

/**
 * 确认导入结果。
 * accountCreatedCount = 识别到手机号/邮箱、将创建账号的嘉宾数（AC#3「按嘉宾联系方式规则建账号」）。
 */
export interface ImportConfirmResult {
  success: boolean
  speakerCount: number
  agendaCount: number
  accountCreatedCount: number
}
