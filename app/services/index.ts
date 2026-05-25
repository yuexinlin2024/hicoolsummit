/**
 * services/ 桶导出（按域命名空间）。
 * 用法二选一：
 *   1) 直接按域引入：import { getScheduleList } from '@/services/activity'
 *   2) 命名空间引入：import { activityService } from '@/services'; activityService.getScheduleList()
 */
export * as authService from './user'
export * as cmsService from './cms'
export * as activityService from './activity'
export * as ticketService from './ticket'
export * as exhibitorService from './exhibitor'
export * as socialService from './social'
export * as noticeService from './notice'
export * as cooperationService from './cooperation'
export * as venueService from './venue'
export * as inviteService from './invite'
export * as mineService from './mine'
