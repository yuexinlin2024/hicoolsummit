/**
 * 阶段覆盖工具（US-085）：把 ModuleConfig.overrides 与「模块显隐 + 各阶段显隐覆盖」草稿互转。
 * 多数内容模块的阶段覆盖只需「该阶段是否覆盖模块显隐」，对位 C 侧 overrides[stage].visible。
 * Hero（US-084）/ 领票通知做字段级 data 覆盖，不复用本工具。
 */
import type { ModuleConfig, OperatingStage } from '@/types'

/** 运营阶段固定顺序（宣传 → 招募 → 冲刺）。 */
export const OPERATING_STAGES: OperatingStage[] = ['promotion', 'recruitment', 'sprint']

/** 单阶段显隐覆盖草稿：是否覆盖 + 覆盖值。 */
export interface StageVisibilityDraft {
  override: boolean
  visible: boolean
}

export type StageVisibilityDrafts = Record<OperatingStage, StageVisibilityDraft>

/** 构造空草稿（默认不覆盖、显示）。 */
export function emptyStageVisibilityDrafts(): StageVisibilityDrafts {
  return {
    promotion: { override: false, visible: true },
    recruitment: { override: false, visible: true },
    sprint: { override: false, visible: true },
  }
}

/** 从 ModuleConfig.overrides 还原显隐覆盖草稿（仅读 visible 字段）。 */
export function visibilityDraftsFromConfig<T>(cfg: ModuleConfig<T>): StageVisibilityDrafts {
  const drafts = emptyStageVisibilityDrafts()
  OPERATING_STAGES.forEach((stage) => {
    const ov = cfg.overrides[stage]
    if (ov && ov.visible !== undefined) {
      drafts[stage] = { override: true, visible: ov.visible }
    }
  })
  return drafts
}

/**
 * 把显隐覆盖草稿编译回 overrides（仅写已勾选阶段的 visible）。
 * 与既有 data 覆盖合并：保留 base.overrides[stage].data，仅更新/清除 visible。
 */
export function applyVisibilityDrafts<T>(
  base: ModuleConfig<T>['overrides'],
  drafts: StageVisibilityDrafts,
): ModuleConfig<T>['overrides'] {
  const result: ModuleConfig<T>['overrides'] = {}
  OPERATING_STAGES.forEach((stage) => {
    const draft = drafts[stage]
    const existing = base[stage]
    const data = existing?.data
    if (draft.override) {
      result[stage] = data ? { visible: draft.visible, data } : { visible: draft.visible }
    } else if (data) {
      result[stage] = { data }
    }
  })
  return result
}
