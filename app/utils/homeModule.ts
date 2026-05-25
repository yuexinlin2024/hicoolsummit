/**
 * 首页模块「三阶段渲染」解析（US-024 骨架核心）。
 *
 * 后台以 stage 驱动「基础配置 + 阶段覆盖」：每个模块的 data 为基础配置，
 * overrides[stage] 在对应运营阶段（宣传 / 招募 / 冲刺）优先生效（浅覆盖 visible / data）。
 * 这里把「合并阶段覆盖 → 过滤显隐 → 按 sortOrder 升序」收敛为纯函数，
 * 供首页与各子模块 story（US-025~029/116）复用，且不可变（始终返回新对象，见 coding-style）。
 */
import type { HomeModule, OperatingStage } from '@/types'

/**
 * 将某模块的 overrides[stage] 浅合并进基础配置，返回新模块（不修改入参）。
 * - visible：阶段覆盖优先，未覆盖则用基础值
 * - data：阶段覆盖的字段浅覆盖同名基础字段（Partial<本模块 data>）
 */
export function resolveHomeModule(module: HomeModule, stage: OperatingStage): HomeModule {
  const override = module.overrides?.[stage]
  if (!override) return module
  const merged = {
    ...module,
    visible: override.visible ?? module.visible,
    data: override.data ? { ...module.data, ...override.data } : module.data,
  }
  // overrides[stage].data 与基础 data 同型浅合并；TS 无法跨判别联合自动收窄
  // type↔data 的对应关系，故此处单点断言收口（结构由上面的构造保证正确）。
  return merged as HomeModule
}

/**
 * 解析整页模块列表：逐项合并阶段覆盖 → 仅保留 visible → 按 sortOrder 升序。
 * 返回新数组，入参不被修改。
 */
export function resolveHomeModules(
  modules: HomeModule[],
  stage: OperatingStage,
): HomeModule[] {
  return modules
    .map((m) => resolveHomeModule(m, stage))
    .filter((m) => m.visible)
    .sort((a, b) => a.sortOrder - b.sortOrder)
}

/** 合法运营阶段集合（用于校验 dev 预览的 ?stage= 入参）。 */
const STAGES: readonly OperatingStage[] = ['promotion', 'recruitment', 'sprint']

/** 把任意字符串收窄为 OperatingStage（非法返回 null）。 */
export function toOperatingStage(value: unknown): OperatingStage | null {
  return typeof value === 'string' && (STAGES as readonly string[]).includes(value)
    ? (value as OperatingStage)
    : null
}
