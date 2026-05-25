/** 邀请 service（invite 接口组）。 */
import { http } from '@/utils/request'
import type { InviteParams, InviteRecord, InviteResult, StaffRelation } from '@/types'
import { generateInviteMock, inviteRecordsMock, staffRelationMock } from '@/mock/invite.mock'

/** 内部员工关联状态（控制观众邀请入口显隐）。 */
export function getStaffRelation(): Promise<StaffRelation> {
  return http<StaffRelation>({ url: '/invite/staff-relation', mock: () => staffRelationMock() })
}

/** 生成邀请链接 + 二维码（二维码内容 = 邀请链接）。 */
export function generateInvite(params: InviteParams): Promise<InviteResult> {
  return http<InviteResult>({
    url: '/invite/generate',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => generateInviteMock(params),
  })
}

/** 我的邀请记录。 */
export function getInviteRecords(): Promise<InviteRecord[]> {
  return http<InviteRecord[]>({ url: '/invite/records', mock: () => inviteRecordsMock() })
}
