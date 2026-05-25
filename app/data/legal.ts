/**
 * 法律协议文档内容（US-021）。
 * 1:1 取自原型 terms.html（注册协议）与 privacy.html（隐私政策）：章节标题 + 段落 1:1 还原。
 * 这是静态参考内容（非后端业务数据），故落 data/ 而非 services/（无需走 Mock；同 countries.ts 口径）。
 * 文案用 {zh,en}（页面经 pickText 取当前语言；原型仅 zh，en 为忠实翻译，缺失回退中文）。
 */
import type { LangText } from '@/types/common'

/** 单个协议章节：标题 + 若干段落。 */
export interface LegalSection {
  heading: LangText
  paragraphs: LangText[]
}

/** 注册协议（1:1 还原 terms.html，七章）。 */
export const termsDoc: LegalSection[] = [
  {
    heading: { zh: '一、总则', en: 'I. General Provisions' },
    paragraphs: [
      {
        zh: '欢迎您注册 HICOOL 2026 全球创业者峰会平台账号。本协议是您（以下简称"用户"）与 HICOOL 峰会组委会之间关于使用峰会平台服务所订立的协议。请您仔细阅读本协议全部条款，一旦您完成注册，即视为您已充分阅读、理解并同意接受本协议。',
        en: 'Welcome to register an account on the HICOOL 2026 Global Entrepreneurship Summit platform. This agreement is entered into between you (hereinafter the "User") and the HICOOL Summit Organizing Committee regarding the use of the summit platform services. Please read all the terms of this agreement carefully. Once you complete registration, you are deemed to have fully read, understood and agreed to be bound by this agreement.',
      },
    ],
  },
  {
    heading: { zh: '二、账号注册', en: 'II. Account Registration' },
    paragraphs: [
      {
        zh: '1. 用户应使用真实身份信息注册账号，包括但不限于真实姓名、手机号码、邮箱地址。',
        en: '1. Users shall register accounts with authentic identity information, including but not limited to real name, mobile number and email address.',
      },
      {
        zh: '2. 每个手机号码仅可注册一个账号。用户应妥善保管账号信息和密码。',
        en: '2. Each mobile number may register only one account. Users shall keep their account information and password secure.',
      },
      {
        zh: '3. 因用户个人原因导致的账号安全问题，由用户自行承担相应责任。',
        en: '3. Users shall bear corresponding responsibility for account security issues caused by their own reasons.',
      },
    ],
  },
  {
    heading: { zh: '三、服务内容', en: 'III. Services' },
    paragraphs: [
      {
        zh: '峰会平台提供以下服务：活动报名、日程管理、展商浏览、商务连接、消息通知等。具体服务内容以平台实际提供为准。',
        en: 'The summit platform provides the following services: event registration, schedule management, exhibitor browsing, business networking, message notifications, etc. The actual services provided by the platform shall prevail.',
      },
    ],
  },
  {
    heading: { zh: '四、用户行为规范', en: 'IV. User Code of Conduct' },
    paragraphs: [
      {
        zh: '1. 用户不得利用平台发布违法违规内容。',
        en: '1. Users shall not use the platform to publish illegal or non-compliant content.',
      },
      {
        zh: '2. 用户不得干扰平台的正常运行或侵犯其他用户权益。',
        en: '2. Users shall not interfere with the normal operation of the platform or infringe upon the rights of other users.',
      },
      {
        zh: '3. 用户在平台发布的内容应当真实、合法，不得侵犯第三方知识产权。',
        en: '3. Content published by users on the platform shall be authentic and lawful, and shall not infringe upon the intellectual property rights of third parties.',
      },
    ],
  },
  {
    heading: { zh: '五、知识产权', en: 'V. Intellectual Property' },
    paragraphs: [
      {
        zh: '峰会平台的所有内容，包括但不限于文字、图片、音视频、软件等，其知识产权归组委会所有。未经授权，用户不得复制、传播或用于商业用途。',
        en: 'The intellectual property of all content on the summit platform, including but not limited to text, images, audio and video, and software, belongs to the Organizing Committee. Without authorization, users may not copy, disseminate or use it for commercial purposes.',
      },
    ],
  },
  {
    heading: { zh: '六、协议变更', en: 'VI. Amendment of the Agreement' },
    paragraphs: [
      {
        zh: '组委会有权对本协议进行修改。修改后的协议将在平台上公布，用户继续使用平台即视为同意变更后的协议。',
        en: 'The Organizing Committee reserves the right to amend this agreement. The amended agreement will be published on the platform, and continued use of the platform by users is deemed acceptance of the amended agreement.',
      },
    ],
  },
  {
    heading: { zh: '七、联系方式', en: 'VII. Contact' },
    paragraphs: [
      {
        zh: '如您对本协议有任何疑问，请联系峰会组委会：contact@hicool.com',
        en: 'If you have any questions about this agreement, please contact the Summit Organizing Committee: contact@hicool.com',
      },
    ],
  },
]

/** 隐私政策（1:1 还原 privacy.html，八章）。 */
export const privacyDoc: LegalSection[] = [
  {
    heading: { zh: '一、信息收集', en: 'I. Information Collection' },
    paragraphs: [
      {
        zh: '为向您提供峰会服务，我们可能收集以下个人信息：姓名、手机号码、邮箱地址、单位名称、职务等。我们仅收集为您提供服务所必需的信息。',
        en: 'To provide you with summit services, we may collect the following personal information: name, mobile number, email address, organization name, job title, etc. We only collect information necessary to provide services to you.',
      },
    ],
  },
  {
    heading: { zh: '二、信息使用', en: 'II. Use of Information' },
    paragraphs: [
      {
        zh: '1. 我们收集的信息将用于峰会报名、身份核验、活动通知、商务连接等服务。',
        en: '1. The information we collect will be used for summit registration, identity verification, event notifications, business networking and other services.',
      },
      {
        zh: '2. 未经您的同意，我们不会将您的个人信息用于上述用途之外的其他目的。',
        en: '2. Without your consent, we will not use your personal information for purposes other than those stated above.',
      },
      {
        zh: '3. 我们可能对收集的信息进行统计分析，但统计数据不包含任何可识别个人身份的信息。',
        en: '3. We may conduct statistical analysis on the collected information, but the statistical data will not contain any personally identifiable information.',
      },
    ],
  },
  {
    heading: { zh: '三、信息共享', en: 'III. Information Sharing' },
    paragraphs: [
      {
        zh: '1. 我们不会向第三方出售您的个人信息。',
        en: '1. We will not sell your personal information to third parties.',
      },
      {
        zh: '2. 在商务连接场景中，您的名片信息仅在您主动展示时才对其他用户可见。',
        en: '2. In business networking scenarios, your business card information is visible to other users only when you actively choose to display it.',
      },
      {
        zh: '3. 法律法规要求或政府主管部门依法要求时，我们可能披露您的个人信息。',
        en: '3. We may disclose your personal information when required by laws and regulations or by competent government authorities in accordance with the law.',
      },
    ],
  },
  {
    heading: { zh: '四、信息安全', en: 'IV. Information Security' },
    paragraphs: [
      {
        zh: '我们采取合理的安全措施保护您的个人信息，包括但不限于数据加密、访问控制、安全审计等。尽管如此，互联网环境并非百分之百安全，请您理解并妥善保护个人信息。',
        en: 'We adopt reasonable security measures to protect your personal information, including but not limited to data encryption, access control and security audits. Nevertheless, the internet environment is not one hundred percent secure, so please understand this and safeguard your personal information properly.',
      },
    ],
  },
  {
    heading: { zh: '五、信息存储', en: 'V. Information Storage' },
    paragraphs: [
      {
        zh: '您的个人信息将存储在中国境内的服务器上。峰会结束后，我们将在合理期限内删除或匿名化处理您的个人信息。',
        en: 'Your personal information will be stored on servers located within China. After the summit ends, we will delete or anonymize your personal information within a reasonable period.',
      },
    ],
  },
  {
    heading: { zh: '六、用户权利', en: 'VI. User Rights' },
    paragraphs: [
      {
        zh: '1. 您有权查看、修改您的个人信息。',
        en: '1. You have the right to view and modify your personal information.',
      },
      {
        zh: '2. 您有权注销账号并要求删除个人信息。',
        en: '2. You have the right to cancel your account and request deletion of your personal information.',
      },
      {
        zh: '3. 您有权拒绝接收营销通知。',
        en: '3. You have the right to refuse to receive marketing notifications.',
      },
    ],
  },
  {
    heading: { zh: '七、政策更新', en: 'VII. Policy Updates' },
    paragraphs: [
      {
        zh: '我们可能适时更新本隐私政策。更新后的政策将在平台上公布，请您定期查阅。',
        en: 'We may update this privacy policy from time to time. The updated policy will be published on the platform, so please review it regularly.',
      },
    ],
  },
  {
    heading: { zh: '八、联系我们', en: 'VIII. Contact Us' },
    paragraphs: [
      {
        zh: '如您对本隐私政策有任何疑问，请联系：privacy@hicool.com',
        en: 'If you have any questions about this privacy policy, please contact: privacy@hicool.com',
      },
    ],
  },
]
