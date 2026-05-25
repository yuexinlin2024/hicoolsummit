/** CMS service（首页配置 cms 接口组）。 */
import { http } from '@/utils/request'
import type { HomeConfig, HomeModule } from '@/types'
import { homeConfigMock } from '@/mock/cms.mock'

/** 获取首页完整配置（version/stage/lang/modules/bottomNav）。 */
export function getHomeConfig(): Promise<HomeConfig> {
  return http<HomeConfig>({ url: '/home/config', mock: () => homeConfigMock() })
}

/** 获取单个首页模块配置。 */
export function getHomeModule(moduleType: HomeModule['type']): Promise<HomeModule> {
  return http<HomeModule>({
    url: `/home/config/${moduleType}`,
    mock: () => {
      const cfg = homeConfigMock()
      const found = cfg.modules.find((m) => m.type === moduleType)
      if (!found) throw new Error(`module not found: ${moduleType}`)
      return found
    },
  })
}
