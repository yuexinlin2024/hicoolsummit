/** 通知 service。 */
import { http } from '@/utils/request'
import type { Notice } from '@/types'
import { noticeDetailMock, noticeListMock } from '@/mock/notice.mock'

/** 通知列表（按时间倒序，含未读标记）。 */
export function getNoticeList(): Promise<Notice[]> {
  return http<Notice[]>({ url: '/notice/list', mock: () => noticeListMock() })
}

/** 通知详情（进详情即更新已读）。 */
export function getNoticeDetail(id: string): Promise<Notice> {
  return http<Notice>({ url: '/notice/detail', data: { id }, mock: () => noticeDetailMock(id) })
}
