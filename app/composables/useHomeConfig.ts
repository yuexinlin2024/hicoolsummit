/**
 * useHomeConfig —— 首页配置加载与三阶段渲染状态（US-024）。
 *
 * 首个真正消费 cms service + home mock 多模块的页面。负责：
 *  - 拉取 GET /home/config（version/stage/lang/modules/bottomNav），管理 loading / error 三态；
 *  - 以当前 stage 解析模块（合并 overrides[stage] + 过滤显隐 + sortOrder 排序，见 utils/homeModule）；
 *  - 暴露 bottomNav 配置（固定 4 项；日程 Tab 的后台开关由 scheduleTabVisible 派生）。
 *
 * stage 取值优先级：dev 预览覆盖（?stage=）> 后台返回 config.stage > 招募兜底。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 cms.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getHomeConfig } from '@/services/cms'
import { resolveHomeModules } from '@/utils/homeModule'
import type { BottomNavItem, HomeConfig, HomeModule, OperatingStage } from '@/types'

export function useHomeConfig() {
  const loading = ref(true)
  const loadError = ref(false)
  const config = ref<HomeConfig | null>(null)
  /** dev 预览用的阶段覆盖（来自 ?stage=）；为空则用后台返回的 stage。 */
  const stageOverride = ref<OperatingStage | null>(null)

  const stage = computed<OperatingStage>(
    () => stageOverride.value ?? config.value?.stage ?? 'recruitment',
  )

  /** 已解析模块：合并阶段覆盖 + 过滤显隐 + 按 sortOrder 升序。 */
  const modules = computed<HomeModule[]>(() =>
    config.value ? resolveHomeModules(config.value.modules, stage.value) : [],
  )

  const bottomNav = computed<BottomNavItem[]>(() => config.value?.bottomNav ?? [])

  /** 日程 Tab 是否显示（后台开关，§3.3.1）。缺配置时默认显示。 */
  const scheduleTabVisible = computed<boolean>(() => {
    const item = bottomNav.value.find((n) => n.key === 'schedule')
    return item ? item.visible : true
  })

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      config.value = await getHomeConfig()
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /** 设置/清除 dev 阶段覆盖（传 null 还原为后台 stage）。 */
  function setStage(next: OperatingStage | null): void {
    stageOverride.value = next
  }

  return {
    loading,
    loadError,
    config,
    stage,
    modules,
    bottomNav,
    scheduleTabVisible,
    load,
    setStage,
  }
}
