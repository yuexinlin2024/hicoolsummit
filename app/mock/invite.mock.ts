/** 邀请域 baseline mock。二维码内容 = 邀请链接。 */
import type { InviteParams, InviteRecord, InviteResult, StaffRelation } from '@/types'
import { clone } from './_shared'

const records: InviteRecord[] = [
  {
    id: 'inv1',
    pageType: 'h5',
    lang: 'zh',
    targetPage: '/pages/index/index',
    remark: '朋友圈推广',
    status: 'registered',
    isInternalStaff: true,
    staffName: '林越',
    department: '运营部',
    invitedUser: '陈观众',
    succeededAt: '2026-08-10 12:00',
    createdAt: '2026-08-09 09:00',
  },
  {
    id: 'inv2',
    pageType: 'mp',
    lang: 'en',
    targetPage: '/pages/index/index',
    status: 'visited',
    isInternalStaff: false,
    createdAt: '2026-08-11 10:00',
  },
]

export function staffRelationMock(): StaffRelation {
  return { linked: true, staffName: '林越', department: '运营部' }
}

export function generateInviteMock(params: InviteParams): InviteResult {
  const link = `https://hicool.com/invite?p=${params.pageType}&lang=${params.lang}&to=${encodeURIComponent(params.targetPage)}`
  return { link, qrContent: link }
}

export function inviteRecordsMock(): InviteRecord[] {
  return clone(records)
}
