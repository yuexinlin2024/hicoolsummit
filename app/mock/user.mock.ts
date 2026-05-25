/** 用户域 baseline mock。US-115 不涉及账号链路，此处提供登录/资料 happy path 即可。 */
import type {
  IdentityTag,
  LoginParams,
  LoginResult,
  ProfileUpdate,
  RegisterParams,
  SendCodeParams,
  User,
} from '@/types'
import { clone } from './_shared'

/** 身份标签字典（§5.1.2 归一集合；顺序对齐资料页 AC：创业者/投资机构/政府/大企业/媒体/高校/观众/其他）。 */
const identityTags: IdentityTag[] = [
  { code: 'entrepreneur', label: { zh: '创业者', en: 'Entrepreneur' } },
  { code: 'investor', label: { zh: '投资机构', en: 'Investor' } },
  { code: 'government', label: { zh: '政府', en: 'Government' } },
  { code: 'enterprise', label: { zh: '大企业', en: 'Enterprise' } },
  { code: 'media', label: { zh: '媒体', en: 'Media' } },
  { code: 'university', label: { zh: '高校', en: 'University' } },
  { code: 'audience', label: { zh: '观众', en: 'Audience' } },
  { code: 'other', label: { zh: '其他', en: 'Other' } },
]

const currentUser: User = {
  userId: 'u_1001',
  mobile: '138****8000',
  email: 'demo@hicool.com',
  name: '林越',
  avatar: 'https://picsum.photos/seed/u1001/200/200',
  company: '海创汇科技',
  title: '创始人',
  bio: '专注早期硬科技投资与孵化。',
  roleCodes: ['audience', 'guest'],
  effectiveRoleCode: 'guest',
  roleSource: 'admin',
  identityTags: ['entrepreneur'],
  lang: 'zh',
  cardPublic: true,
  staffLinked: false,
}

export function loginMock(_params: LoginParams): LoginResult {
  return { token: 'mock-token-1001', user: clone(currentUser) }
}

export function registerMock(_params: RegisterParams): LoginResult {
  return { token: 'mock-token-new', user: clone(currentUser) }
}

export function sendCodeMock(_params: SendCodeParams): { sent: boolean } {
  return { sent: true }
}

export function currentUserMock(): User {
  return clone(currentUser)
}

export function updateProfileMock(patch: ProfileUpdate): User {
  return { ...clone(currentUser), ...patch }
}

export function identityTagsMock(): IdentityTag[] {
  return clone(identityTags)
}
