/** 合作 service（cooperation 接口组：入口配置 + 统一提交）。 */
import { http } from '@/utils/request'
import type {
  CooperationEntry,
  CooperationSubmitParams,
  CooperationSubmitResult,
} from '@/types'
import { cooperationEntriesMock, submitCooperationMock } from '@/mock/cooperation.mock'

/** 合作入口配置（显隐/排序/zh-en 文案）。 */
export function getCooperationEntries(): Promise<CooperationEntry[]> {
  return http<CooperationEntry[]>({ url: '/cooperation/entries', mock: () => cooperationEntriesMock() })
}

/** 统一合作申请提交（applicationType + contentPayload）。 */
export function submitCooperation(params: CooperationSubmitParams): Promise<CooperationSubmitResult> {
  return http<CooperationSubmitResult>({
    url: '/cooperation/apply',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => submitCooperationMock(params),
  })
}
