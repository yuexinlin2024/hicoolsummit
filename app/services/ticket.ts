/** 票务 service（ticket 接口组：门票/购票校验/集章/礼品核验）。 */
import { http } from '@/utils/request'
import type {
  GiftVerifyResult,
  PurchaseStatus,
  StampProgress,
  TicketInstance,
  TicketPurchaseInfo,
} from '@/types'
import {
  giftVerifyMock,
  myTicketsMock,
  purchaseStatusMock,
  stampProgressMock,
  ticketPurchaseInfoMock,
} from '@/mock/ticket.mock'

/** 我的门票（按持票关系，多票，按实例逐张）。 */
export function getMyTickets(): Promise<TicketInstance[]> {
  return http<TicketInstance[]>({ url: '/ticket/my', mock: () => myTicketsMock() })
}

/** 购票引导信息（购票页：票种权益/价格 + 须知 + 交通；仅引导购票）。 */
export function getTicketPurchaseInfo(): Promise<TicketPurchaseInfo> {
  return http<TicketPurchaseInfo>({
    url: '/ticket/purchase-info',
    mock: () => ticketPurchaseInfoMock(),
  })
}

/** 购票状态校验（报名前置）。 */
export function checkPurchaseStatus(): Promise<PurchaseStatus> {
  return http<PurchaseStatus>({ url: '/ticket/purchase-status', mock: () => purchaseStatusMock() })
}

/** 集章进度。 */
export function getStampProgress(): Promise<StampProgress> {
  return http<StampProgress>({ url: '/ticket/stamps', mock: () => stampProgressMock() })
}

/** 展台打卡（每个展台仅一次）。 */
export function stampBooth(boothId: string): Promise<{ success: boolean }> {
  return http<{ success: boolean }>({
    url: '/ticket/stamp',
    method: 'POST',
    data: { boothId },
    mock: () => ({ success: true }),
  })
}

/** 礼品核验查询（工作人员）。 */
export function verifyGift(redeemCode: string): Promise<GiftVerifyResult> {
  return http<GiftVerifyResult>({
    url: '/ticket/gift/verify',
    data: { redeemCode },
    mock: () => giftVerifyMock(redeemCode),
  })
}

/** 确认发放礼品（防重）。 */
export function deliverGift(redeemCode: string): Promise<{ delivered: boolean }> {
  return http<{ delivered: boolean }>({
    url: '/ticket/gift/deliver',
    method: 'POST',
    data: { redeemCode },
    loading: true,
    mock: () => ({ delivered: true }),
  })
}
