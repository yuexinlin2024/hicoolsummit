/** 场馆 service（venue 接口组）。 */
import { http } from '@/utils/request'
import type { VenueConfig } from '@/types'
import { venueConfigMock } from '@/mock/venue.mock'

/** 场馆整体配置（馆区/楼层/设施/餐饮/酒店/底图）。 */
export function getVenueConfig(): Promise<VenueConfig> {
  return http<VenueConfig>({ url: '/venue/config', mock: () => venueConfigMock() })
}
