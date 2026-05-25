/**
 * 活动域后台配置契约（US-086 · 分舞台 / 议程分类字典）。
 *
 * 镜像 C 侧 app/types/activity.ts 的 Stage / AgendaCategory（id / name / sortOrder / enabled），
 * 保证后台录入的数据形态 = 前台消费契约：分舞台驱动【日程页分舞台筛选 + 活动编辑表单分舞台下拉】，
 * 议程分类驱动【议程编辑表单分类下拉 + AI 导入议程分类选择】。翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 *
 * AdminStage 在 C 侧 Stage 基础上加【运营备注 remark】超集（仅后台内部说明，不进前台 Stage 契约，
 * 沿用「后端为 AC 完整性做超集、前端按需暴露」既有范式）。
 */
import type { LangText } from './common'

/** 分舞台（后台配置 · 单活动仅归属 1 个）。enabled=启停/显隐；remark 仅后台内部备注。 */
export interface AdminStage {
  id: string
  name: LangText
  sortOrder: number
  enabled: boolean
  /** 运营备注（内部说明，不下发前台）。 */
  remark: string
}

/** 议程分类（后台配置 · 库中单选）。enabled=启停。 */
export interface AdminAgendaCategory {
  id: string
  name: LangText
  sortOrder: number
  enabled: boolean
}

/** 活动字典元信息（版本号，供页头展示与前台缓存失效）。 */
export interface ActivityDictMeta {
  version: string
}

/** 字典保存结果（刷新后的版本号）。 */
export interface ActivityDictSaveResult {
  version: string
}
