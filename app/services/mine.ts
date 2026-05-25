/**
 * 「我的」个人中心 service（US-071）。
 * 页面只调本函数取个人中心特有的聚合（计数 + 打卡进度 + 我的日程入口显隐 §3.3.2）；
 * 用户身份走 getProfile()（user 域），展商卡走 getMyExhibitor()（exhibitor 域）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 */
import { http } from '@/utils/request'
import type { MineOverview } from '@/types'
import { mineOverviewMock } from '@/mock/mine.mock'

/** 个人中心聚合（登录后调用）。 */
export function getMineOverview(): Promise<MineOverview> {
  return http<MineOverview>({ url: '/user/mine-overview', mock: () => mineOverviewMock() })
}
