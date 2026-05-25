/**
 * 票务域 mock（US-115 主链路：my-ticket）。
 * 多票【按实例逐张展示，不以票种去重】；票面主题色按持有票种渲染，未配 themeColors 走默认兜底。
 * 覆盖边界态：
 *  - 多张门票 + 不同票种主题色（VIP 渐变 / 仅 primary / 无 themeColors 兜底）
 *  - 票种缺 supplierTicketCode（第三方未映射→默认票面兜底并记录异常）
 *  - 多种实例状态：valid / used / expired / refunded
 *  - 超长持票人/地点中英混排、VIP 升级入口
 * 场景：empty → 无门票/无集章；error → 抛错演示错误态。
 */
import type {
  GiftVerifyResult,
  PurchaseStatus,
  StampProgress,
  TicketInstance,
  TicketPurchaseInfo,
} from '@/types'
import { alwaysFail, clone, failIfErrorScenario, isScenario } from './_shared'

const tickets: TicketInstance[] = [
  // T1：VIP 通票——完整渐变主题色 + VIP 标识。
  {
    id: 'TK-2026-0001',
    ticketType: {
      id: 'tt_vip',
      name: { zh: 'VIP 通票', en: 'VIP Pass' },
      supplierTicketCode: 'SUP-VIP-001',
      defaultRoleCode: 'guest',
      themeColors: { primary: '#7c3aed', gradient: ['#7c3aed', '#4f46e5'], textColor: '#ffffff' },
      benefits: [
        { zh: '全场通行', en: 'All-area access' },
        { zh: '专属休息室', en: 'Exclusive lounge' },
      ],
      price: '¥4,999',
      isVip: true,
    },
    holderName: '林越',
    date: { zh: '2026年8月18-19日', en: 'Aug 18-19, 2026' },
    location: { zh: '北京·国家会议中心', en: 'CNCC, Beijing' },
    qrContent: 'HICOOL-TICKET-TK-2026-0001',
    status: 'valid',
    canUpgradeVip: false,
  },
  // T2：标准观众票——仅配 primary（无 gradient）+ 提供 VIP 升级入口。超长持票人/地点。
  {
    id: 'TK-2026-0002',
    ticketType: {
      id: 'tt_std',
      name: { zh: '标准观众票', en: 'Standard Pass' },
      supplierTicketCode: 'SUP-STD-002',
      defaultRoleCode: 'audience',
      themeColors: { primary: '#2563eb' },
      price: '¥1,299',
      isVip: false,
    },
    holderName: '欧阳子轩-参会代表（多字符姓名用于测试超长截断）',
    date: { zh: '2026年8月18日', en: 'Aug 18, 2026' },
    location: { zh: '北京·国家会议中心 · 主会场 A 厅（请提前 30 分钟入场安检）', en: 'CNCC Main Hall A, Beijing (arrive 30 min early)' },
    qrContent: 'HICOOL-TICKET-TK-2026-0002',
    status: 'valid',
    canUpgradeVip: true,
  },
  // T3：嘉宾票——【无 themeColors】走默认主题兜底；status=used。
  {
    id: 'TK-2026-0003',
    ticketType: {
      id: 'tt_guest',
      name: { zh: '嘉宾票', en: 'Guest Pass' },
      supplierTicketCode: 'SUP-GUEST-003',
      defaultRoleCode: 'guest',
    },
    holderName: '王嘉宾',
    date: { zh: '2026年8月18日', en: 'Aug 18, 2026' },
    location: { zh: '北京·国家会议中心', en: 'CNCC, Beijing' },
    qrContent: 'HICOOL-TICKET-TK-2026-0003',
    status: 'used',
    canUpgradeVip: false,
  },
  // T4：工作人员票——缺 supplierTicketCode（第三方未映射，走默认票面兜底并应记录异常）；status=expired。
  {
    id: 'TK-2026-0004',
    ticketType: {
      id: 'tt_staff',
      name: { zh: '工作人员票', en: 'Staff Pass' },
      defaultRoleCode: 'staff',
      themeColors: { primary: '#0f766e', gradient: ['#0f766e', '#0891b2'], textColor: '#ffffff' },
    },
    holderName: '运营-小张',
    date: { zh: '2026年8月17-19日', en: 'Aug 17-19, 2026' },
    location: { zh: '北京·国家会议中心 全区', en: 'CNCC All Areas, Beijing' },
    qrContent: 'HICOOL-TICKET-TK-2026-0004',
    status: 'expired',
    canUpgradeVip: false,
  },
  // T5：已退票——展示退款态置灰；展商票种主题色。
  {
    id: 'TK-2026-0005',
    ticketType: {
      id: 'tt_exhibitor',
      name: { zh: '展商票', en: 'Exhibitor Pass' },
      supplierTicketCode: 'SUP-EXH-005',
      defaultRoleCode: 'exhibitor',
      themeColors: { primary: '#b45309', gradient: ['#b45309', '#d97706'], textColor: '#fffbeb' },
      isVip: false,
    },
    holderName: '李展商',
    date: { zh: '2026年8月18-19日', en: 'Aug 18-19, 2026' },
    location: { zh: '北京·国家会议中心 展区 A02', en: 'CNCC Expo A02, Beijing' },
    qrContent: 'HICOOL-TICKET-TK-2026-0005',
    status: 'refunded',
    canUpgradeVip: false,
  },
]

export function myTicketsMock(): TicketInstance[] {
  if (isScenario('empty')) return []
  failIfErrorScenario('门票加载失败')
  return clone(tickets)
}

export function purchaseStatusMock(): PurchaseStatus {
  failIfErrorScenario('购票状态校验失败')
  // empty 场景模拟未购票（报名前置校验会触发跳购票页）。
  return { purchased: !isScenario('empty') }
}

// 购票页：票种权益/价格 + 购票须知 + 交通指引（1:1 对齐 ticket.html）。
const purchaseInfo: TicketPurchaseInfo = {
  eventTitle: { zh: 'HICOOL 2026 全球创业者峰会', en: 'HICOOL 2026 Global Entrepreneurs Summit' },
  eventLocation: { zh: '北京 · 首都国际会展中心', en: 'Beijing · Capital Intl Convention Center' },
  eventDate: { zh: '2026年8月27-29日', en: 'Aug 27-29, 2026' },
  ticketTypes: [
    {
      // 观众票（免费）
      id: 'tt_general',
      name: { zh: '观众票', en: 'General Pass' },
      subtitle: { zh: 'General Pass', en: 'General Pass' },
      defaultRoleCode: 'audience',
      isFree: true,
      benefits: [
        { zh: '主论坛（闭门会除外）', en: 'Main forum (excl. closed sessions)' },
        { zh: '分舞台活动', en: 'Stage activities' },
        { zh: '全展区通行', en: 'All-area exhibition access' },
      ],
    },
    {
      // VIP 贵宾票（¥999/人）
      id: 'tt_vip',
      name: { zh: 'VIP贵宾票', en: 'VIP Guest Pass' },
      subtitle: { zh: 'VIP Guest Pass', en: 'VIP Guest Pass' },
      defaultRoleCode: 'audience',
      price: '999',
      isVip: true,
      benefits: [
        { zh: '开幕式', en: 'Opening ceremony' },
        { zh: '主论坛（闭门会除外）', en: 'Main forum (excl. closed sessions)' },
        { zh: '分舞台活动', en: 'Stage activities' },
        { zh: '全展区通行', en: 'All-area exhibition access' },
        { zh: '每日一份商务简餐', en: 'Daily business meal' },
        { zh: '下届购票8折', en: '20% off next year' },
      ],
    },
  ],
  notice: [
    { zh: '每张门票仅限一人使用，不可转让', en: 'Each ticket is valid for one person and non-transferable' },
    { zh: 'VIP票购买后如需退票，请在峰会开始7天前申请', en: 'VIP refunds must be requested at least 7 days before the summit' },
    { zh: '入场需出示电子票二维码，请提前准备', en: 'Show your e-ticket QR code at entry; please prepare in advance' },
    { zh: '峰会日程及权益内容以最终公告为准', en: 'Schedule and benefits are subject to the final announcement' },
  ],
  transport: [
    {
      label: { zh: '自驾', en: 'By car' },
      text: {
        zh: '导航至"国家会议中心P2停车场"，从北四环中路辅路进入，沿大屯路东行至天辰东路右转即到，停车费 10元/小时',
        en: 'Navigate to "CNCC P2 Parking" via the N. 4th Ring Rd side road, head east on Datun Rd then turn right at Tianchen E. Rd. Parking ¥10/hour',
      },
    },
    {
      label: { zh: '公共交通', en: 'Public transit' },
      text: {
        zh: '地铁8号线/15号线奥林匹克公园站E出口，步行约8分钟；公交82路、538路至国家会议中心站下车',
        en: 'Subway Line 8/15 to Olympic Park, Exit E (~8 min walk); Bus 82 / 538 to the CNCC stop',
      },
    },
  ],
}

export function ticketPurchaseInfoMock(): TicketPurchaseInfo {
  failIfErrorScenario('购票信息加载失败')
  // empty 场景：无可购票种（演示购票页空态）。
  if (isScenario('empty')) return { ...clone(purchaseInfo), ticketTypes: [] }
  return clone(purchaseInfo)
}

const stampProgress: StampProgress = {
  total: 5,
  collected: 3,
  rules: [
    { zh: '到展台扫描二维码即可打卡', en: 'Scan the QR code at a booth to check in' },
    { zh: '每个展台仅可打卡一次', en: 'Each booth can be checked in only once' },
    { zh: '集齐 5 个章后可到票务中心领取精美礼品', en: 'Collect all 5 stamps to redeem a gift at the ticketing center' },
    { zh: '每人限领一份，先到先得', en: 'One gift per person, while supplies last' },
  ],
  redeemed: false,
  booths: [
    { boothId: 'b1', name: { zh: 'A01 海创汇', en: 'A01 HICOOL' }, stamped: true, stampedAt: '2026-08-18 10:20' },
    { boothId: 'b2', name: { zh: 'A02 智造未来', en: 'A02 SmartMfg' }, stamped: true, stampedAt: '2026-08-18 11:05' },
    { boothId: 'b3', name: { zh: 'A03 绿能科技', en: 'A03 GreenEnergy' }, stamped: true, stampedAt: '2026-08-18 13:40' },
    { boothId: 'b4', name: { zh: 'B01 云数据', en: 'B01 CloudData' }, stamped: false },
    { boothId: 'b5', name: { zh: 'B02 新材料', en: 'B02 NewMaterials' }, stamped: false },
  ],
}

export function stampProgressMock(): StampProgress {
  failIfErrorScenario('集章进度加载失败')
  if (isScenario('empty')) {
    return { total: 0, collected: 0, rules: clone(stampProgress.rules), redeemed: false, booths: [] }
  }
  return clone(stampProgress)
}

// 礼品核验打卡记录（展台名 + 时间），驱动原型「打卡记录」列表。
const giftRecords = [
  { name: { zh: 'A01 海创汇', en: 'A01 HICOOL' }, time: '2026-08-18 10:20' },
  { name: { zh: 'A02 智造未来', en: 'A02 SmartMfg' }, time: '2026-08-18 11:05' },
  { name: { zh: 'A03 绿能科技', en: 'A03 GreenEnergy' }, time: '2026-08-18 13:40' },
  { name: { zh: 'B01 云数据', en: 'B01 CloudData' }, time: '2026-08-18 14:25' },
  { name: { zh: 'B02 新材料', en: 'B02 NewMaterials' }, time: '2026-08-18 15:10' },
]

/**
 * 礼品核验查询（工作人员）。按兑换码分流演示四态（真后端按 user_id/兑换码状态返回，签名不变）：
 *  - HC-GIFT26 / HC2ABC3XYZ：集齐(5/5) + 未发放 → 可发放；
 *  - HC-DONE26：已发放（含发放时间）→ 禁止重复发放；
 *  - HC-PART26：集章不足(3/5) → 禁止发放；
 *  - 其余：无效兑换码 → 抛 ApiError（页面内错误提示）。
 */
export function giftVerifyMock(redeemCode: string): GiftVerifyResult {
  const code = redeemCode.trim().toUpperCase()
  if (code === 'HC-DONE26') {
    return {
      userName: '王嘉宾',
      badge: { zh: 'VIP嘉宾', en: 'VIP Guest' },
      redeemCode: code,
      progress: { collected: 5, total: 5 },
      records: clone(giftRecords),
      delivered: true,
      deliveredAt: '2026-08-18 15:30',
    }
  }
  if (code === 'HC-PART26') {
    return {
      userName: '李观众',
      badge: { zh: '观众', en: 'Audience' },
      redeemCode: code,
      progress: { collected: 3, total: 5 },
      records: clone(giftRecords.slice(0, 3)),
      delivered: false,
    }
  }
  if (code === 'HC-GIFT26' || code === 'HC2ABC3XYZ') {
    return {
      userName: '林越',
      badge: { zh: 'VIP嘉宾', en: 'VIP Guest' },
      redeemCode: code,
      progress: { collected: 5, total: 5 },
      records: clone(giftRecords),
      delivered: false,
    }
  }
  return alwaysFail('兑换码无效，请重新输入')
}
