/**
 * 用户/鉴权 service（auth 接口组）。
 * 页面只调这些函数，不关心数据来源；翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 */
import { http } from '@/utils/request'
import type {
  IdentityTag,
  LoginParams,
  LoginResult,
  ProfileUpdate,
  RegisterParams,
  SendCodeParams,
  User,
} from '@/types'
import {
  currentUserMock,
  identityTagsMock,
  loginMock,
  registerMock,
  sendCodeMock,
  updateProfileMock,
} from '@/mock/user.mock'

/** 登录（账密 / 短信）。 */
export function login(params: LoginParams): Promise<LoginResult> {
  return http<LoginResult>({
    url: '/auth/login',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => loginMock(params),
  })
}

/** 注册（手机 / 邮箱）。 */
export function register(params: RegisterParams): Promise<LoginResult> {
  return http<LoginResult>({
    url: '/auth/register',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => registerMock(params),
  })
}

/** 发送验证码（发码前需通过滑动验证）。 */
export function sendCode(params: SendCodeParams): Promise<{ sent: boolean }> {
  return http<{ sent: boolean }>({
    url: '/auth/send-code',
    method: 'POST',
    data: { ...params },
    mock: () => sendCodeMock(params),
  })
}

/** 获取当前登录用户信息。 */
export function getCurrentUser(): Promise<User> {
  return http<User>({ url: '/auth/me', mock: () => currentUserMock() })
}

/** 设置语言偏好。 */
export function setLanguage(lang: User['lang']): Promise<{ lang: User['lang'] }> {
  return http<{ lang: User['lang'] }>({
    url: '/auth/language',
    method: 'POST',
    data: { lang },
    mock: () => ({ lang }),
  })
}

/** 退出登录。 */
export function logout(): Promise<{ success: boolean }> {
  return http<{ success: boolean }>({
    url: '/auth/logout',
    method: 'POST',
    mock: () => ({ success: true }),
  })
}

/**
 * 身份标签字典（§5.1.2 归一集合：创业者/投资机构/政府/大企业/媒体/高校/观众/其他）。
 * 仅用于展示标签，不决定账号角色权限。资料页 Bottom Sheet / 观众列表筛选共用。
 */
export function getIdentityTags(): Promise<IdentityTag[]> {
  return http<IdentityTag[]>({ url: '/user/identity-tags', mock: () => identityTagsMock() })
}

/** 读取个人资料（同 getCurrentUser，语义上用于资料页）。 */
export function getProfile(): Promise<User> {
  return http<User>({ url: '/user/profile', mock: () => currentUserMock() })
}

/** 更新个人资料（含嘉宾「公开我的名片」开关）。 */
export function updateProfile(patch: ProfileUpdate): Promise<User> {
  return http<User>({
    url: '/user/profile',
    method: 'PUT',
    data: { ...patch },
    loading: true,
    mock: () => updateProfileMock(patch),
  })
}
