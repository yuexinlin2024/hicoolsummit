/** 商务连接 service（social 接口组：名片/交流意向/名片交换/联系记录）。 */
import { http } from '@/utils/request'
import type {
  AudienceCard,
  AudienceListQuery,
  CardExchangeParams,
  CardExchangeRespondParams,
  CardExchangeStatus,
  IntentionParams,
  MessageRecord,
} from '@/types'
import {
  audienceListMock,
  cardDetailMock,
  messageDetailMock,
  messageListMock,
  requestCardExchangeMock,
  respondCardExchangeMock,
  submitIntentionMock,
  toggleFavoriteMock,
} from '@/mock/social.mock'

/** 峰会观众列表（仅已报名 + 已填姓名 + 允许对外展示名片）。 */
export function getAudienceList(query?: AudienceListQuery): Promise<AudienceCard[]> {
  return http<AudienceCard[]>({
    url: '/social/audience',
    data: query ? { ...query } : undefined,
    mock: () => audienceListMock(query),
  })
}

/** 名片详情（contact-card / audience-card 共用）。 */
export function getCard(userId: string): Promise<AudienceCard> {
  return http<AudienceCard>({
    url: '/social/card',
    data: { userId },
    mock: () => cardDetailMock(userId),
  })
}

/** 提交交流意向（进后台处理池）。 */
export function submitIntention(params: IntentionParams): Promise<{ success: boolean }> {
  return http<{ success: boolean }>({
    url: '/social/intention',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => submitIntentionMock(params),
  })
}

/** 收藏 / 取消收藏。 */
export function toggleFavorite(userId: string, favorited: boolean): Promise<{ favorited: boolean }> {
  return http<{ favorited: boolean }>({
    url: '/social/favorite',
    method: 'POST',
    data: { userId, favorited },
    mock: () => toggleFavoriteMock(userId, favorited),
  })
}

/** 发起名片交换申请（仅向已公开名片嘉宾）。 */
export function requestCardExchange(params: CardExchangeParams): Promise<{ status: CardExchangeStatus }> {
  return http<{ status: CardExchangeStatus }>({
    url: '/social/card-exchange',
    method: 'POST',
    data: { ...params },
    mock: () => requestCardExchangeMock(params),
  })
}

/** 处理名片交换申请（同意/拒绝；US-050 后端，前台 message-detail 调用）。 */
export function respondCardExchange(
  params: CardExchangeRespondParams,
): Promise<{ status: CardExchangeStatus }> {
  return http<{ status: CardExchangeStatus }>({
    url: '/social/card-exchange/respond',
    method: 'POST',
    data: { ...params },
    mock: () => respondCardExchangeMock(params),
  })
}

/** 联系记录列表。 */
export function getMessageList(): Promise<MessageRecord[]> {
  return http<MessageRecord[]>({ url: '/social/messages', mock: () => messageListMock() })
}

/** 联系记录详情。 */
export function getMessageDetail(id: string): Promise<MessageRecord> {
  return http<MessageRecord>({
    url: '/social/message',
    data: { id },
    mock: () => messageDetailMock(id),
  })
}
