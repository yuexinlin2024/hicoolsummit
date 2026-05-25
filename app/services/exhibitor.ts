/** 展商 service。 */
import { http } from '@/utils/request'
import type {
  Exhibitor,
  ExhibitorActivity,
  ExhibitorActivityInput,
  ExhibitorDetail,
  ExhibitorListQuery,
} from '@/types'
import {
  createMyExhibitorActivityMock,
  deleteMyExhibitorActivityMock,
  exhibitorActivitiesMock,
  exhibitorDetailMock,
  exhibitorListMock,
  getMyExhibitorActivityMock,
  myExhibitorActivitiesMock,
  myExhibitorMock,
  toggleExhibitorFollowMock,
  toggleMyExhibitorActivityMock,
  updateMyExhibitorActivityMock,
} from '@/mock/exhibitor.mock'

/** 展商列表（仅审核通过 + 前台发布）。 */
export function getExhibitorList(query?: ExhibitorListQuery): Promise<Exhibitor[]> {
  return http<Exhibitor[]>({
    url: '/exhibitor/list',
    data: query ? { ...query } : undefined,
    mock: () => exhibitorListMock(query),
  })
}

/** 展商活动列表（仅审核通过 + 已开启；不报名、不购票校验）。 */
export function getExhibitorActivities(query?: ExhibitorListQuery): Promise<ExhibitorActivity[]> {
  return http<ExhibitorActivity[]>({
    url: '/exhibitor/activities',
    data: query ? { ...query } : undefined,
    mock: () => exhibitorActivitiesMock(),
  })
}

/** 展商详情。 */
export function getExhibitorDetail(id: string): Promise<ExhibitorDetail> {
  return http<ExhibitorDetail>({
    url: '/exhibitor/detail',
    data: { id },
    mock: () => exhibitorDetailMock(id),
  })
}

/** 当前用户绑定的展商主体（未绑定返回 null）。 */
export function getMyExhibitor(): Promise<ExhibitorDetail | null> {
  return http<ExhibitorDetail | null>({ url: '/exhibitor/mine', mock: () => myExhibitorMock() })
}

/** 收藏 / 取消收藏展商。 */
export function toggleExhibitorFollow(
  exhibitorId: string,
  followed: boolean,
): Promise<{ followed: boolean }> {
  return http<{ followed: boolean }>({
    url: '/exhibitor/follow',
    method: 'POST',
    data: { exhibitorId, followed },
    mock: () => toggleExhibitorFollowMock(exhibitorId, followed),
  })
}

/**
 * 当前展商主体名下的【全部】现场活动（含 待审核/已开启/已关闭/审核驳回 全状态）。
 * 与前台 getExhibitorActivities（仅 open 进前台）不同：此为展商账号的管理列表（US-062）。
 */
export function getMyExhibitorActivities(): Promise<ExhibitorActivity[]> {
  return http<ExhibitorActivity[]>({
    url: '/exhibitor/my-activities',
    mock: () => myExhibitorActivitiesMock(),
  })
}

/** 启停现场活动（仅已通过审核的活动可启停：open ↔ closed）。返回更新后的状态。 */
export function toggleMyExhibitorActivity(
  id: string,
  open: boolean,
): Promise<{ status: 'open' | 'closed' }> {
  return http<{ status: 'open' | 'closed' }>({
    url: '/exhibitor/activity/toggle',
    method: 'POST',
    data: { id, open },
    mock: () => toggleMyExhibitorActivityMock(id, open),
  })
}

/** 删除现场活动（建议仅未通过/误建场景开放：pending/rejected）。 */
export function deleteMyExhibitorActivity(id: string): Promise<{ success: boolean }> {
  return http<{ success: boolean }>({
    url: '/exhibitor/activity/delete',
    method: 'POST',
    data: { id },
    mock: () => deleteMyExhibitorActivityMock(id),
  })
}

/** 加载当前展商主体名下单个现场活动（US-063 编辑模式回填）。 */
export function getMyExhibitorActivity(id: string): Promise<ExhibitorActivity> {
  return http<ExhibitorActivity>({
    url: '/exhibitor/activity/detail',
    data: { id },
    mock: () => getMyExhibitorActivityMock(id),
  })
}

/**
 * 新增现场活动（US-063）。归属当前展商主体由服务端按登录态绑定，客户端不传 exhibitorId、不可转移。
 * 返回创建后的活动（提交后进入待审核 status=pending）。
 */
export function createMyExhibitorActivity(
  input: ExhibitorActivityInput,
): Promise<ExhibitorActivity> {
  return http<ExhibitorActivity>({
    url: '/exhibitor/activity/create',
    method: 'POST',
    data: { ...input },
    mock: () => createMyExhibitorActivityMock(input),
  })
}

/** 编辑现场活动（US-063；仅本主体活动，保存后重新进入审核）。返回更新后的活动。 */
export function updateMyExhibitorActivity(
  id: string,
  input: ExhibitorActivityInput,
): Promise<ExhibitorActivity> {
  return http<ExhibitorActivity>({
    url: '/exhibitor/activity/update',
    method: 'POST',
    data: { id, ...input },
    mock: () => updateMyExhibitorActivityMock(id, input),
  })
}
