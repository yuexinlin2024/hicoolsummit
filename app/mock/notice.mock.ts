/**
 * 通知域 mock（US-057）。
 *
 * 覆盖原型 notification-list.html / notification-detail.html 的通知集 + 边界态：
 * - 类型：agenda(活动提醒) / signup(报名结果) / card_request(名片申请 三态 pending·approved·rejected) / invite(邀请结果)
 * - tone(颜色)：blue / green / gray / orange / red 全覆盖（card_request 三态用 tone 覆盖默认演示同 type 异色）
 * - 未读/已读混合（read 行级字段，驱动列表未读红点；进详情乐观置已读）
 * - 时间跨「今天/昨天/更早」演示列表相对时间格式（今日基准 2026-05-23）
 * - 详情富字段：sender(发送主体) / related(关联信息 grid) / tip(补充说明) / link(跳转目标)
 * createdAt 用「YYYY-MM-DD HH:mm」（字符串字典序 = 时序，便于倒序排序）。
 */
import type { Notice } from '@/types'
import { clone } from './_shared'

const notices: Notice[] = [
  // 1. 名片申请待处理（card_request·pending → 默认 tone blue / 默认 icon exchange，未读）
  {
    id: 'n_card_req',
    type: 'card_request',
    title: { zh: '名片申请待处理', en: 'Card Request Pending' },
    content: {
      zh: '观众王小明已向您发起交换名片申请。您同意后，对方可长期查看您的完整联系方式；若拒绝，则对方不可查看。该流程仅适用于已开启“公开我的名片”的嘉宾。',
      en: 'Wang Xiaoming has requested to exchange cards. Once you approve, they can view your full contact details long-term; if rejected, they cannot. This flow applies only to guests who enabled "Make my card public".',
    },
    read: false,
    createdAt: '2026-05-23 10:28',
    link: '/pages/social/message-detail?id=mc1',
    actionLabel: { zh: '前往处理', en: 'Handle Request' },
    sender: { zh: '发送主体：商务连接系统', en: 'From: Business Connect System' },
    related: {
      target: { zh: '联系记录', en: 'Contact Records' },
      object: { zh: '王小明 / 交换名片申请', en: 'Wang Xiaoming / Card Exchange' },
      status: { zh: '待处理', en: 'Pending' },
    },
    tip: {
      zh: '名片申请不是聊天关系，只表示申请人获得查看嘉宾联系方式的授权。处理入口统一放在“联系记录”中。',
      en: 'A card request is not a chat relationship — it only grants the applicant access to the guest\'s contact details. Handle it under "Contact Records".',
    },
  },
  // 2. 议程提醒（agenda → 默认 tone orange / 默认 icon clock，未读）
  {
    id: 'n_agenda',
    type: 'agenda',
    title: { zh: '议程提醒', en: 'Agenda Reminder' },
    content: {
      zh: '您已报名的活动「大模型应用实践」将于 9 月 17 日 14:00 在人工智能分舞台（1）正式开始。建议您提前 10 分钟入场；如活动支持直播且已配置直播信息，您也可在活动开始后进入活动详情页查看直播或回放入口。',
      en: 'Your registered activity "LLM Applications in Practice" starts at 14:00 on Sep 17 at AI Stage (1). Please arrive 10 minutes early; if live streaming is configured, you can find the live or replay entry on the activity detail page once it begins.',
    },
    read: false,
    createdAt: '2026-05-23 09:30',
    link: '/pages/activity/detail?id=act_1',
    actionLabel: { zh: '查看活动', en: 'View Activity' },
    sender: { zh: '发送主体：系统自动提醒', en: 'From: Automated System Reminder' },
    related: {
      target: { zh: '活动详情', en: 'Activity Detail' },
      object: { zh: '大模型应用实践', en: 'LLM Applications in Practice' },
      status: { zh: '已送达', en: 'Delivered' },
    },
    tip: {
      zh: '站内通知用于承接系统提醒、报名结果、直播提醒、邀请结果等业务消息，不承载会话式沟通能力。',
      en: 'In-app notifications carry system reminders, signup results, live reminders and invite results — not conversational messaging.',
    },
  },
  // 3. 名片申请已同意（card_request·approved → tone green 覆盖 / icon checkCircle 覆盖，已读）
  {
    id: 'n_card_approved',
    type: 'card_request',
    tone: 'green',
    icon: 'checkCircle',
    title: { zh: '名片申请已同意', en: 'Card Request Approved' },
    content: {
      zh: '嘉宾张伟已同意您的交换名片申请，您现在可以长期查看其完整联系方式。该授权长期有效，除非后台人工撤销。',
      en: 'Guest Zhang Wei approved your card-exchange request. You can now view their full contact details long-term. This authorization remains valid unless revoked by an administrator.',
    },
    read: true,
    createdAt: '2026-05-22 11:05',
    link: '/pages/social/audience-card?id=u_3001',
    actionLabel: { zh: '查看名片', en: 'View Card' },
    sender: { zh: '发送主体：商务连接系统', en: 'From: Business Connect System' },
    related: {
      target: { zh: '嘉宾名片', en: 'Guest Card' },
      object: { zh: '张伟 / 联系方式查看授权', en: 'Zhang Wei / Contact Access' },
      status: { zh: '已同意', en: 'Approved' },
    },
    tip: {
      zh: '同意后不自动建立聊天关系，也不产生“好友”关系，仅开放联系方式查看能力。',
      en: 'Approval does not create a chat or "friend" relationship — it only grants contact-detail visibility.',
    },
  },
  // 4. 名片申请未获同意（card_request·rejected → tone red 覆盖 / icon close 覆盖，已读·边界态）
  {
    id: 'n_card_rejected',
    type: 'card_request',
    tone: 'red',
    icon: 'close',
    title: { zh: '名片申请未获同意', en: 'Card Request Declined' },
    content: {
      zh: '嘉宾张伟暂未同意您的交换名片申请，您当前无法查看其联系方式。您仍可继续通过发邮件或留言等方式表达交流意向。',
      en: 'Guest Zhang Wei has not approved your card-exchange request, so you cannot view their contact details yet. You may still express interest via email or message.',
    },
    read: true,
    createdAt: '2026-05-22 10:40',
    link: '/pages/social/audience-card?id=u_3001',
    actionLabel: { zh: '返回嘉宾名片', en: 'Back to Card' },
    sender: { zh: '发送主体：商务连接系统', en: 'From: Business Connect System' },
    related: {
      target: { zh: '嘉宾名片', en: 'Guest Card' },
      object: { zh: '张伟 / 交换名片申请', en: 'Zhang Wei / Card Exchange' },
      status: { zh: '已拒绝', en: 'Rejected' },
    },
    tip: {
      zh: '若嘉宾关闭“公开我的名片”，前台将不再展示新的交换名片入口；但历史已同意授权默认继续有效。',
      en: 'If the guest disables "Make my card public", new exchange entries are hidden; previously approved access stays valid.',
    },
  },
  // 5. 报名成功（signup → 默认 tone green / 默认 icon checkCircle，已读）
  {
    id: 'n_signup',
    type: 'signup',
    title: { zh: '报名成功', en: 'Signup Confirmed' },
    content: {
      zh: '您已成功报名「全球创业趋势分享」，并已自动加入到“我的日程”。如活动后续状态变化、直播回放开放或时间有调整，系统将继续通过通知提醒您。',
      en: 'You have successfully signed up for "Global Startup Trends" and it was added to "My Schedule". The system will keep notifying you of status changes, replay availability or time adjustments.',
    },
    read: true,
    createdAt: '2026-05-21 18:20',
    link: '/pages/schedule/my-schedule',
    actionLabel: { zh: '查看日程', en: 'View Schedule' },
    sender: { zh: '发送主体：系统自动通知', en: 'From: Automated System Notice' },
    related: {
      target: { zh: '我的日程', en: 'My Schedule' },
      object: { zh: '全球创业趋势分享', en: 'Global Startup Trends' },
      status: { zh: '已送达', en: 'Delivered' },
    },
    tip: {
      zh: '当前原型中，报名成功消息与活动提醒分开触达，避免与联系记录混淆。',
      en: 'Signup confirmations and agenda reminders are delivered separately to avoid confusion with contact records.',
    },
  },
  // 6. 邀请结果（invite → 默认 tone gray / 默认 icon users，已读·更早）
  {
    id: 'n_invite',
    type: 'invite',
    title: { zh: '邀请结果', en: 'Invite Result' },
    content: {
      zh: '您发起的观众邀请新增 1 位成功注册用户，可前往邀请记录查看详情。当前邀请入口仅对已完成后台关联的内部员工账号开放，用于观众邀约场景。',
      en: 'Your audience invitation gained 1 newly registered user. View details in your invite records. The invite entry is open only to internal staff accounts linked in the backend.',
    },
    read: true,
    createdAt: '2026-04-28 16:30',
    link: '/pages/invite/audience-invite',
    actionLabel: { zh: '查看邀请', en: 'View Invites' },
    sender: { zh: '发送主体：邀请业务系统', en: 'From: Invitation System' },
    related: {
      target: { zh: '观众邀请', en: 'Audience Invite' },
      object: { zh: '内部员工邀约记录', en: 'Staff Invitation Records' },
      status: { zh: '已送达', en: 'Delivered' },
    },
    tip: {
      zh: '邀请通知与普通前台通知统一展示，但入口和权限由后台员工账号关联规则控制。',
      en: 'Invite notifications appear alongside regular notifications, but the entry and permissions are governed by backend staff-account linkage.',
    },
  },
]

export function noticeListMock(): Notice[] {
  return clone(notices)
}

export function noticeDetailMock(id: string): Notice {
  const found = clone(notices).find((n) => n.id === id)
  return found ?? clone(notices[0])
}
