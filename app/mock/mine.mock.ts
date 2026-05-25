/**
 * 「我的」个人中心域 mock（US-071）。
 * 默认（normal）：嘉宾态默认用户的聚合 —— 1 条待处理联系记录 / 1 条未读通知 / 打卡 3/5 / 我的日程入口开启。
 * empty 场景：计数清零、打卡未开放（total=0），入口仍按默认开启（§3.3.2 默认 true）。
 * error 场景：抛业务错误，演示页面错误态 + 重试。
 */
import type { MineOverview } from '@/types'
import { failIfErrorScenario, isScenario } from './_shared'

export function mineOverviewMock(): MineOverview {
  failIfErrorScenario('个人中心加载失败')
  if (isScenario('empty')) {
    return {
      messagePending: 0,
      noticeUnread: 0,
      stamp: { collected: 0, total: 0 },
      myScheduleEntryVisible: true,
    }
  }
  return {
    messagePending: 1,
    noticeUnread: 1,
    stamp: { collected: 3, total: 5 },
    myScheduleEntryVisible: true,
  }
}
