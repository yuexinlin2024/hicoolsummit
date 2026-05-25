/**
 * 场馆配置面板共享工具（US-098）：空白草稿工厂 + 启用态标签类型。
 * 共享类型 / 纯函数放独立 .ts（避免从 .vue export type 在 vue-tsc 下易碎）。
 */
import type {
  AdminVenueDining,
  AdminVenueHotel,
  AdminVenueMap,
  AdminVenueMarker,
  AdminVenueService,
} from '@/types'

/** 启用 / 关闭 → Naive NTag 类型（启用绿 / 停用灰）。 */
export function enabledTagType(enabled: boolean): 'success' | 'default' {
  return enabled ? 'success' : 'default'
}

export function blankMap(): AdminVenueMap {
  return {
    id: '',
    mapKey: '',
    title: { zh: '', en: '' },
    badgeText: { zh: '', en: '' },
    badgeColor: '#6366f1',
    image: '',
    legends: [],
    sortOrder: 0,
    enabled: true,
  }
}

export function blankMarker(): AdminVenueMarker {
  return {
    id: '',
    markerKey: '',
    parentKey: '',
    kind: 'hotspot',
    label: { zh: '', en: '' },
    icon: '',
    color: '',
    top: 0,
    left: 0,
    width: 0,
    height: 0,
    sortOrder: 0,
    enabled: true,
  }
}

export function blankService(): AdminVenueService {
  return {
    id: '',
    serviceKey: '',
    name: { zh: '', en: '' },
    desc: { zh: '', en: '' },
    icon: '',
    iconColor: '',
    sortOrder: 0,
    enabled: true,
  }
}

export function blankDining(): AdminVenueDining {
  return {
    id: '',
    group: 'inside',
    name: { zh: '', en: '' },
    meta: { zh: '', en: '' },
    icon: '',
    iconColor: '',
    open: true,
    sortOrder: 0,
  }
}

export function blankHotel(): AdminVenueHotel {
  return {
    id: '',
    name: { zh: '', en: '' },
    meta: { zh: '', en: '' },
    address: { zh: '', en: '' },
    navKeyword: '',
    sortOrder: 0,
    enabled: true,
  }
}
