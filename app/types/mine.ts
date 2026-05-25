/**
 * 「我的」个人中心域契约（US-071）。
 * 个人中心聚合数据：联系记录待处理数 + 未读通知数 + 我的打卡进度 + 我的日程入口显隐(§3.3.2)。
 *
 * 注：用户身份（name/avatar/effectiveRoleCode/staffLinked/boundExhibitorId）走 getProfile()（user 域）；
 *     展商卡（展位/布展须知）按角色由 getMyExhibitor()（exhibitor 域）派生 —— 均不在本契约重复，
 *     本契约仅承载个人中心页【特有】的聚合计数与显隐开关。
 */

/** 个人中心聚合（登录后由后端按当前用户返回；翻 USE_MOCK=false 即接真接口，签名不变）。 */
export interface MineOverview {
  /** 联系记录待处理数（status=pending），驱动「联系记录」卡红色徽标。 */
  messagePending: number
  /** 未读通知数，驱动「通知」卡橙色徽标。 */
  noticeUnread: number
  /** 我的打卡进度（驱动「我的打卡」入口右侧 N/总数）。 */
  stamp: { collected: number; total: number }
  /** 后台『我的日程模块开关』(§3.3.2)，false 时「我的日程」入口隐藏。默认开启。 */
  myScheduleEntryVisible: boolean
}
