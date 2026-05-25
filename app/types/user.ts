/**
 * 用户域契约：当前用户、登录/注册/发码、资料更新。
 * 字段对齐 PRD US-API-DB-001 / US-API-AUTH-001：
 *   user_id mobile email role_codes effective_role_code role_source identity_tags lang。
 */
import type { Lang, LangText, RoleCode, RoleSource } from './common'

/**
 * 身份标签编码（§5.1.2 归一集合）。仅用于展示标签，**不决定账号角色权限**。
 * 对应资料页 Bottom Sheet：创业者/投资机构/政府/大企业/媒体/高校/观众/其他。
 */
export type IdentityTagCode =
  | 'entrepreneur'
  | 'investor'
  | 'government'
  | 'enterprise'
  | 'media'
  | 'university'
  | 'audience'
  | 'other'

/** 身份标签字典项（编码 + 多语言展示文案）。 */
export interface IdentityTag {
  code: IdentityTagCode
  label: LangText
}

/**
 * 当前登录用户。user_id 为业务主键，mobile 为跨端识别键（展示处脱敏）。
 * effective_role_code 单一不叠加；高阶继承低阶基础权限由后端解析。
 */
export interface User {
  userId: string
  /** 手机号；在需要展示处由后端脱敏 */
  mobile: string
  email: string
  name: string
  avatar: string
  /** 单位 */
  company: string
  /** 职务 */
  title: string
  /** 简介 */
  bio: string
  roleCodes: RoleCode[]
  effectiveRoleCode: RoleCode
  roleSource: RoleSource
  identityTags: IdentityTagCode[]
  lang: Lang
  /** 仅嘉宾：是否「公开我的名片」（可被申请交换名片） */
  cardPublic?: boolean
  /** 是否后台已完成账号关联的内部员工（控制观众邀请入口显隐） */
  staffLinked?: boolean
  /** 已绑定的展商主体 id（展商态；一账号绑定一主体） */
  boundExhibitorId?: string
}

export type LoginType = 'password' | 'sms'

/** 账号密码登录：account 为手机或邮箱。 */
export interface PasswordLoginParams {
  type: 'password'
  account: string
  password: string
}

/** 短信验证码登录。 */
export interface SmsLoginParams {
  type: 'sms'
  mobile: string
  code: string
}

export type LoginParams = PasswordLoginParams | SmsLoginParams

export interface LoginResult {
  token: string
  user: User
}

/** 注册渠道：手机 / 邮箱。 */
export type RegisterChannel = 'mobile' | 'email'

export interface RegisterParams {
  channel: RegisterChannel
  account: string
  code: string
  password: string
  /** 是否勾选注册协议与隐私政策 */
  agreed: boolean
  /** 人机滑动验证 token（发码前置） */
  captchaToken?: string
}

export type SendCodeScene = 'login' | 'register'

export interface SendCodeParams {
  channel: RegisterChannel
  account: string
  scene: SendCodeScene
  /** 发码前需通过滑动验证 */
  captchaToken?: string
}

/** 个人资料更新入参（仅传变更字段，immutable 更新由调用方负责）。 */
export interface ProfileUpdate {
  name?: string
  avatar?: string
  company?: string
  title?: string
  bio?: string
  identityTags?: IdentityTagCode[]
  /** 仅嘉宾可设置「公开我的名片」 */
  cardPublic?: boolean
}
