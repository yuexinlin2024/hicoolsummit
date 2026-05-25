/**
 * 活动字典面板（US-086）与通用 ModuleListEditor 的桥接：
 * 域类型（AdminStage / AdminAgendaCategory）⇄ ListItem（id / sortOrder / visible / 字段）。
 * 约定：域字段 enabled（启停/显隐）映射到 ListItem.visible；保存时 sortOrder 按列表顺序归一为 i+1。
 * 独立 .ts 共享类型（避免从 .vue export 在 vue-tsc 下易碎）。
 */
import type { AdminAgendaCategory, AdminStage, LangText } from '@/types'
import { emptyLangText } from '@/utils/lang'
import type { ListItem } from '@/views/cms/listEditor'

function langOf(value: unknown): LangText {
  const lang = value as LangText | undefined
  return lang ? { zh: lang.zh ?? '', en: lang.en ?? '' } : emptyLangText()
}

/** 分舞台 → 列表条目（enabled→visible，携带备注）。 */
export function stagesToItems(stages: AdminStage[]): ListItem[] {
  return stages.map((s) => ({
    id: s.id,
    sortOrder: s.sortOrder,
    visible: s.enabled,
    name: { ...s.name },
    remark: s.remark,
  }))
}

/** 列表条目 → 分舞台（visible→enabled，sortOrder 按顺序归一）。 */
export function itemsToStages(items: ListItem[]): AdminStage[] {
  return items.map((item, i) => ({
    id: item.id,
    name: langOf(item.name),
    sortOrder: i + 1,
    enabled: Boolean(item.visible),
    remark: String(item.remark ?? ''),
  }))
}

/** 议程分类 → 列表条目（enabled→visible）。 */
export function categoriesToItems(categories: AdminAgendaCategory[]): ListItem[] {
  return categories.map((c) => ({
    id: c.id,
    sortOrder: c.sortOrder,
    visible: c.enabled,
    name: { ...c.name },
  }))
}

/** 列表条目 → 议程分类（visible→enabled，sortOrder 按顺序归一）。 */
export function itemsToCategories(items: ListItem[]): AdminAgendaCategory[] {
  return items.map((item, i) => ({
    id: item.id,
    name: langOf(item.name),
    sortOrder: i + 1,
    enabled: Boolean(item.visible),
  }))
}
