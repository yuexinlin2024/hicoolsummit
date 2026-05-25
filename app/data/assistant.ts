/**
 * AI 峰会助手 —— 静态演示内容（US-029）。
 *
 * 1:1 还原 E:\AI\summit_html_codex\ai-assistant.html 的「快捷问题 + 预设回复」。
 * AI 助手后端为 PRD Open Question（本期不臆造后端 story，见 progress 审查注记），
 * 故会话页为【前端纯演示】：快捷问题点击直接发送并返回预设答案，自由输入返回默认回复。
 * 属静态参考内容 → 落 app/data/（同 legal.ts / countries.ts 口径，不走 services/mock）。
 * 多语言用 {zh,en}，前端用 pickText 取值（en 为忠实翻译，缺失回退中文）。
 */
import type { LangText } from '@/types'

export interface AssistantQuickQuestion {
  id: string
  /** 语义图标名（见 Icon NAME_MAP） */
  icon: string
  question: LangText
  answer: LangText
}

/** 快捷问题（点击直接发送并回复对应预设答案，对应原型 .quick-btn + AI_REPLIES）。 */
export const ASSISTANT_QUICK_QUESTIONS: AssistantQuickQuestion[] = [
  {
    id: 'q-activities',
    icon: 'calendar',
    question: {
      zh: '今天有哪些值得参加的活动？',
      en: 'Which activities are worth attending today?',
    },
    answer: {
      zh: '今天推荐以下活动：\n\n🔹 09:00 - 12:00 「AI 驱动下的产业变革」\n📍 A区主会场 · 128人已报名\n\n🔹 10:00 - 12:00 「Web3.0 技术趋势与创新论坛」\n📍 B区论坛厅 · 256人已报名\n\n🔹 14:00 - 17:00 「全球创业者圆桌对话」\n📍 C区圆桌厅\n\n您可以在「日程」页面查看完整活动列表并报名。',
      en: 'Recommended activities today:\n\n🔹 09:00 - 12:00 "Industrial Transformation Driven by AI"\n📍 Hall A Main Venue · 128 registered\n\n🔹 10:00 - 12:00 "Web3.0 Tech Trends & Innovation Forum"\n📍 Hall B Forum · 256 registered\n\n🔹 14:00 - 17:00 "Global Entrepreneurs Roundtable"\n📍 Hall C Roundtable\n\nView the full activity list and register on the "Schedule" page.',
    },
  },
  {
    id: 'q-guests',
    icon: 'users',
    question: {
      zh: '推荐几位 AI 领域的嘉宾',
      en: 'Recommend a few guests in the AI field',
    },
    answer: {
      zh: '为您推荐以下 AI 领域嘉宾：\n\n👤 张伟 — 清华大学教授\n研究方向：NLP、大模型、AI Agent\n参与议程：大模型应用实践（14:00 A厅）\n\n👤 陈刚 — AI 研究院院长\n推动多项国家级 AI 重大项目\n参与议程：开幕致辞（09:00）\n\n👤 李明 — 北大医学院博士\n聚焦 AI 在医疗、制造等领域落地\n参与议程：AI 赋能产业实践（09:50）\n\n在「商务连接」中可查看完整嘉宾列表。',
      en: 'Recommended AI guests:\n\n👤 Zhang Wei — Professor, Tsinghua University\nFocus: NLP, large models, AI Agents\nSession: LLM Applications in Practice (14:00, Hall A)\n\n👤 Chen Gang — Dean, AI Research Institute\nLeads several national AI initiatives\nSession: Opening Remarks (09:00)\n\n👤 Li Ming — PhD, Peking University Medical School\nApplying AI in healthcare and manufacturing\nSession: AI Empowering Industry (09:50)\n\nSee the full guest list under "Networking".',
    },
  },
  {
    id: 'q-venue',
    icon: 'location',
    question: {
      zh: '主会场怎么走？附近有餐厅吗？',
      en: 'How to get to the main venue? Any restaurants nearby?',
    },
    answer: {
      zh: '🗺️ 主会场位于 A 区 1 层，从正门进入后右转直行约 50 米。\n\n您可以点击「场馆导航」获取实时路线指引。\n\n🍽️ 附近餐饮：\n· 主餐厅 — A 区 2 层，供应午餐（11:30-13:30）\n· 咖啡茶歇区 — B 区 1 层大厅\n· 轻食简餐 — C 区入口旁\n· VIP 餐厅 — A 区 3 层（凭 VIP 证入场）',
      en: '🗺️ The main venue is on Floor 1 of Hall A — turn right after the main entrance and walk ~50m.\n\nTap "Venue Navigation" for real-time route guidance.\n\n🍽️ Nearby dining:\n· Main Restaurant — Hall A Floor 2, lunch (11:30-13:30)\n· Coffee & Tea Break — Hall B Floor 1 lobby\n· Light Meals — next to Hall C entrance\n· VIP Restaurant — Hall A Floor 3 (VIP pass required)',
    },
  },
  {
    id: 'q-stamp',
    icon: 'checkCircle',
    question: {
      zh: '展台打卡集章规则是什么？',
      en: 'What are the booth stamp-collection rules?',
    },
    answer: {
      zh: '🎯 展台打卡集章规则：\n\n1️⃣ 到展台扫描二维码即可打卡\n2️⃣ 每个展台仅可打卡一次\n3️⃣ 集齐 5 个章后，可到票务中心领取精美礼品\n4️⃣ 每人限领一份，先到先得\n\n当前共 8 家参展企业，您可以在「展商」页面查看完整列表。打卡进度可在「我的」→「我的打卡」中查看。',
      en: '🎯 Booth stamp-collection rules:\n\n1️⃣ Scan the QR code at a booth to check in\n2️⃣ Each booth can be stamped only once\n3️⃣ Collect 5 stamps to claim a gift at the ticket center\n4️⃣ One gift per person, first come first served\n\nThere are 8 exhibitors in total — see the full list on the "Exhibitors" page. Track your progress under "Me" → "My Stamps".',
    },
  },
]

/** 默认回复（自由输入未命中快捷问题时，对应原型 DEFAULT_REPLY）。 */
export const ASSISTANT_DEFAULT_REPLY: LangText = {
  zh: '感谢您的提问！关于这个问题，建议您：\n\n1. 查看「日程」页面获取最新活动安排\n2. 在「展商」页面浏览参展企业\n3. 通过「商务连接」联系感兴趣的嘉宾\n\n如需更多帮助，您也可以到票务中心咨询工作人员。',
  en: 'Thanks for your question! For this, we suggest you:\n\n1. Check the "Schedule" page for the latest agenda\n2. Browse exhibitors on the "Exhibitors" page\n3. Reach out to guests via "Networking"\n\nFor more help, you can also ask staff at the ticket center.',
}
