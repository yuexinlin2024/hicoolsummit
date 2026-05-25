/**
 * 活动状态派生（US-033 日程列表 / US-034 我的日程 / US-035 详情共用）。
 *
 * 三层状态【独立判断】不混用（见 Codebase Patterns / types/activity.ts）：
 *   signupStatus（活动维度报名）/ userSignupStatus（用户维度）/ liveStatus（直播）。
 * 本工具仅封装【直播/回放按钮显隐】这条高频踩坑业务规则；报名/用户态的标签文案映射属 UI 层，各页自取。
 */
import type { Activity } from '@/types'

/**
 * 直播/回放按钮：
 *   - live     ：直播中（liveStatus=living，配房间号且可直播）→ 红色 + 闪烁点。
 *   - upcoming ：直播（未结束未开始，配房间号且可直播）→ 直播入口（无闪烁点）。
 *   - replay   ：直播回放（已结束 + 回放开关 + 回放链接）。
 *   - null     ：不显示（未配房间号/不可直播；或已结束但无回放）。
 * 规则原文：未结束+配房间号+可直播→显示直播；已结束→不显示直播；回放开关+回放入口→显示回放；未配→不显示。
 */
export type LiveAction = 'live' | 'upcoming' | 'replay'

export function liveAction(
  a: Pick<Activity, 'liveStatus' | 'liveRoomId' | 'canLive' | 'replayEnabled' | 'replayUrl'>,
): LiveAction | null {
  if (a.liveStatus !== 'ended') {
    if (a.liveRoomId && a.canLive) {
      return a.liveStatus === 'living' ? 'live' : 'upcoming'
    }
    return null
  }
  // 已结束：不显示直播，仅在回放开关 + 有回放链接时显示回放。
  if (a.replayEnabled && a.replayUrl) return 'replay'
  return null
}

/** 活动是否已结束（用于时间/标题置灰）。以直播状态结束为准（场次已收场）。 */
export function isActivityEnded(a: Pick<Activity, 'liveStatus'>): boolean {
  return a.liveStatus === 'ended'
}
