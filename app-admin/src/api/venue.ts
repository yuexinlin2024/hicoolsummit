/**
 * 场馆配置域 api（后台 · US-098 场馆配置管理）。页面 / 面板只调这些函数；
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。真实端点对接后端 {@link \App\Api\Admin\Venue}：
 *  - 元信息：GET  /admin/venue/meta（mock 便利接口，控页头版本展示）
 *  - 全量读：GET  /admin/venue/config
 *  - 地图  ：POST /admin/venue/map/save
 *  - 标记  ：POST /admin/venue/marker/save
 *  - 服务  ：POST /admin/venue/service/save
 *  - 餐饮  ：POST /admin/venue/dining/save
 *  - 酒店  ：POST /admin/venue/hotel/save
 *  - 删除  ：POST /admin/venue/delete（kind + id）
 *
 * 写为【单条】upsert（空 id 新增 / 非空 id 更新），镜像后端 VenueAdminService 的 saveMap/saveMarker/…。
 * 必填校验镜像后端（业务键 / 标题(zh) / 名称(zh) / 所属地图为空抛错），违规 throw ApiError → 请求层提示、
 * 抽屉保持打开供修正。可翻译字段双语 {zh,en} 录入不降维。「写入实时生效」：venue 表无 version 列，后端读路径
 * 无缓存；mock 仍用进程内可变 store 模拟持久化（写即不可变替换并刷新便利 version 控页头展示），读返回深拷贝。
 * 初值镜像 C 侧 app/mock/venue.mock.ts（总览 / A1 / A2 地图、馆内外餐饮、周边酒店、展馆服务）。
 *
 * ⚠️ legends 入参以 JSON 串透传（对位后端 saveMap 的 string + json_decode 归一），其余 zh/en 字段拍平为
 * titleZh/titleEn 等扁平键（对位后端 getRules）；mock 直接对 Admin* 对象操作（store 即后台编辑契约形态）。
 */
import { http, ApiError } from '@/utils/request'
import type {
  AdminVenueConfig,
  AdminVenueDining,
  AdminVenueHotel,
  AdminVenueMap,
  AdminVenueMarker,
  AdminVenueService,
  VenueConfigMeta,
  VenueDeleteKind,
  VenueSaveResult,
} from '@/types'

/** 深拷贝（读取出参用，隔离 mock store 内部引用）。 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

/** 生成版本号：yyyy.MM.dd-N（N 为当日保存序号；mock 便利字段控页头展示，后端 venue 表实际无 version）。 */
function nextVersion(prev: string): string {
  const d = new Date()
  const day = `${d.getFullYear()}.${String(d.getMonth() + 1).padStart(2, '0')}.${String(
    d.getDate(),
  ).padStart(2, '0')}`
  const seq = prev.startsWith(day) ? Number(prev.slice(day.length + 1) || '0') + 1 : 1
  return `${day}-${seq}`
}

// —— mock 种子：镜像 C 侧 venue.mock.ts（id = 后端主键，业务键单列：mapKey/markerKey/serviceKey）——
const initialMaps: AdminVenueMap[] = [
  {
    id: '1',
    mapKey: 'overview',
    title: { zh: '总览图', en: 'Overview' },
    badgeText: { zh: '全景', en: 'Panorama' },
    badgeColor: '#6366f1',
    image: '/static/venue/zhaqu1.png',
    legends: [
      { filter: 'entrance', label: { zh: '出入口', en: 'Entrances' } },
      { filter: 'parking', label: { zh: '停车区', en: 'Parking' } },
      { filter: 'ticket', label: { zh: '票务中心', en: 'Ticketing' } },
      { filter: 'dining', label: { zh: '餐饮区', en: 'Dining' } },
      { filter: 'shop', label: { zh: '便利店', en: 'Store' } },
      { filter: 'restroom', label: { zh: '卫生间', en: 'Restroom' } },
    ],
    sortOrder: 1,
    enabled: true,
  },
  {
    id: '2',
    mapKey: 'a1',
    title: { zh: 'A1馆', en: 'Hall A1' },
    badgeText: { zh: '展位详图', en: 'Booth Map' },
    badgeColor: '#ec4899',
    image: '/static/venue/zhaqu1-a1.png',
    legends: [
      { filter: 'main-hall', label: { zh: '主会场', en: 'Main Hall' } },
      { filter: 'eco-zone', label: { zh: '生态联动展区', en: 'Eco Zone' } },
    ],
    sortOrder: 2,
    enabled: true,
  },
  {
    id: '3',
    mapKey: 'a2',
    title: { zh: 'A2馆', en: 'Hall A2' },
    badgeText: { zh: '展位详图', en: 'Booth Map' },
    badgeColor: '#ec4899',
    image: '/static/venue/zhaqu1-a2.png',
    legends: [
      { filter: 'zone-talent', label: { zh: '国际人才服务', en: 'Talent Services' } },
      { filter: 'zone-vc', label: { zh: '国际创投', en: 'Venture Capital' } },
      { filter: 'zone-award', label: { zh: '获奖项目', en: 'Awards' } },
    ],
    sortOrder: 3,
    enabled: true,
  },
]

const initialMarkers: AdminVenueMarker[] = [
  { id: '4', markerKey: 'ov-entrance-n1', parentKey: 'overview', kind: 'hotspot', label: { zh: '北1门', en: 'North Gate 1' }, icon: '🚪', color: '', top: 3, left: 82, width: 0, height: 0, sortOrder: 1, enabled: true },
  { id: '5', markerKey: 'ov-parking-1', parentKey: 'overview', kind: 'hotspot', label: { zh: '停车区', en: 'Parking' }, icon: '🅿', color: '', top: 22, left: 30, width: 0, height: 0, sortOrder: 2, enabled: true },
  { id: '6', markerKey: 'ov-dining-1', parentKey: 'overview', kind: 'hotspot', label: { zh: '二层餐饮区', en: '2F Dining Area' }, icon: '🍴', color: '', top: 34, left: 58, width: 0, height: 0, sortOrder: 3, enabled: true },
  { id: '7', markerKey: 'a1-main-hall', parentKey: 'a1', kind: 'zone', label: { zh: '', en: '' }, icon: '', color: 'pink', top: 18, left: 53, width: 28, height: 64, sortOrder: 1, enabled: true },
  { id: '8', markerKey: 'a1-eco-zone', parentKey: 'a1', kind: 'zone', label: { zh: '', en: '' }, icon: '', color: 'green', top: 18, left: 22, width: 30, height: 64, sortOrder: 2, enabled: true },
  { id: '9', markerKey: 'a2-zone-talent', parentKey: 'a2', kind: 'zone', label: { zh: '国际人才服务展区', en: 'Intl Talent Services' }, icon: '', color: 'cyan', top: 8, left: 8, width: 28, height: 38, sortOrder: 1, enabled: true },
  { id: '10', markerKey: 'a2-zone-dream', parentKey: 'a2', kind: 'zone', label: { zh: '梦想计划', en: 'Dream Program' }, icon: '', color: 'orange', top: 8, left: 64, width: 14, height: 18, sortOrder: 2, enabled: true },
]

const initialServices: AdminVenueService[] = [
  { id: '11', serviceKey: 'medical', name: { zh: '医疗急救', en: 'Medical Aid' }, desc: { zh: '急救站位于 Hall A 东侧 1F，配备专业医护人员', en: 'First-aid station at Hall A East 1F, with medical staff' }, icon: '🏥', iconColor: 'red', sortOrder: 1, enabled: true },
  { id: '12', serviceKey: 'lost', name: { zh: '失物招领', en: 'Lost & Found' }, desc: { zh: '登记失物或查询认领，服务台位于主入口处', en: 'Register or claim items at the main entrance desk' }, icon: '📦', iconColor: 'yellow', sortOrder: 2, enabled: true },
  { id: '13', serviceKey: 'contact', name: { zh: '联系会务', en: 'Contact Organizer' }, desc: { zh: '在线客服 · 电话支持 400-888-0000', en: 'Online support · Tel 400-888-0000' }, icon: '📞', iconColor: 'blue', sortOrder: 3, enabled: true },
]

const initialDining: AdminVenueDining[] = [
  { id: '1', group: 'inside', name: { zh: '主餐厅 · 中西自助', en: 'Main Restaurant · Buffet' }, meta: { zh: 'Hall B 1F · 11:00-14:00 / 17:00-20:00 · 电话 400-888-1001', en: 'Hall B 1F · 11:00-14:00 / 17:00-20:00 · Tel 400-888-1001' }, icon: '🍜', iconColor: 'orange', open: true, sortOrder: 1 },
  { id: '2', group: 'inside', name: { zh: '咖啡茶歇区', en: 'Coffee & Tea Break' }, meta: { zh: 'Hall A 大厅 · 全天供应 · 电话 400-888-1002', en: 'Hall A Lobby · All day · Tel 400-888-1002' }, icon: '☕', iconColor: 'green', open: true, sortOrder: 2 },
  { id: '3', group: 'inside', name: { zh: '轻食简餐区', en: 'Light Meals' }, meta: { zh: 'Hall C 2F · 10:00-16:00 · 电话 400-888-1003', en: 'Hall C 2F · 10:00-16:00 · Tel 400-888-1003' }, icon: '🥡', iconColor: 'blue', open: true, sortOrder: 3 },
  { id: '4', group: 'inside', name: { zh: 'VIP专属餐厅', en: 'VIP Restaurant' }, meta: { zh: 'Hall A 3F · 凭VIP证入场 · 电话 400-888-1004', en: 'Hall A 3F · VIP pass only · Tel 400-888-1004' }, icon: '🍱', iconColor: 'orange', open: true, sortOrder: 4 },
  { id: '5', group: 'outside', name: { zh: '麦当劳 · 首都机场T3店', en: "McDonald's · Airport T3" }, meta: { zh: '距会场 800m · 06:00-23:00 · 电话 400-920-0208', en: '800m away · 06:00-23:00 · Tel 400-920-0208' }, icon: '🍔', iconColor: 'orange', open: true, sortOrder: 1 },
  { id: '6', group: 'outside', name: { zh: '海底捞火锅 · 天竺店', en: 'Haidilao Hotpot · Tianzhu' }, meta: { zh: '距会场 1.2km · 09:00-03:00 · 电话 400-888-8888', en: '1.2km away · 09:00-03:00 · Tel 400-888-8888' }, icon: '🍲', iconColor: 'green', open: true, sortOrder: 2 },
  { id: '7', group: 'outside', name: { zh: '必胜客 · 祥云小镇店', en: 'Pizza Hut · Xiangyun' }, meta: { zh: '距会场 2.5km · 暂停营业 · 电话 400-883-0909', en: '2.5km away · Temporarily closed · Tel 400-883-0909' }, icon: '🍕', iconColor: 'blue', open: false, sortOrder: 3 },
  { id: '8', group: 'outside', name: { zh: '和风料理 · 国展店', en: 'Japanese Cuisine · Expo' }, meta: { zh: '距会场 1.5km · 11:00-21:30 · 电话 010-6458-8888', en: '1.5km away · 11:00-21:30 · Tel 010-6458-8888' }, icon: '🍣', iconColor: 'orange', open: true, sortOrder: 4 },
]

const initialHotels: AdminVenueHotel[] = [
  { id: '1', name: { zh: '北京国际饭店', en: 'Beijing International Hotel' }, meta: { zh: '距会场 500m · 步行约7分钟 · 价位 ¥800-1200/晚', en: '500m · 7 min walk · ¥800-1200/night' }, address: { zh: '朝阳区建国门内大街9号', en: 'No.9 Jianguomennei St, Chaoyang' }, navKeyword: '北京国际饭店', sortOrder: 1, enabled: true },
  { id: '2', name: { zh: '亚奥商务酒店', en: 'Yaao Business Hotel' }, meta: { zh: '距会场 800m · 步行约10分钟 · 价位 ¥400-600/晚', en: '800m · 10 min walk · ¥400-600/night' }, address: { zh: '朝阳区安立路66号', en: 'No.66 Anli Rd, Chaoyang' }, navKeyword: '亚奥商务酒店', sortOrder: 2, enabled: true },
  { id: '3', name: { zh: '奥林匹克花园酒店', en: 'Olympic Garden Hotel' }, meta: { zh: '距会场 1.2km · 驾车约5分钟 · 价位 ¥600-900/晚', en: '1.2km · 5 min drive · ¥600-900/night' }, address: { zh: '朝阳区奥林匹克公园中心区', en: 'Olympic Park Central, Chaoyang' }, navKeyword: '奥林匹克花园酒店', sortOrder: 3, enabled: true },
]

/**
 * 进程内可变 store（mock 持久化模拟）。
 * facilitySeq 为 map/marker/service 共用主键序列（对位后端 hc_venue_facility）；dining/hotel 各自序列。
 */
const store: {
  version: string
  maps: AdminVenueMap[]
  markers: AdminVenueMarker[]
  services: AdminVenueService[]
  dining: AdminVenueDining[]
  hotels: AdminVenueHotel[]
  facilitySeq: number
  diningSeq: number
  hotelSeq: number
} = {
  version: '2026.05.25-1',
  maps: clone(initialMaps),
  markers: clone(initialMarkers),
  services: clone(initialServices),
  dining: clone(initialDining),
  hotels: clone(initialHotels),
  facilitySeq: 13,
  diningSeq: 8,
  hotelSeq: 3,
}

function bumpVersion(): void {
  store.version = nextVersion(store.version)
}

function trimText(value: string | undefined | null): string {
  return (value ?? '').trim()
}

/** 必填文本校验：trim 后为空抛 ApiError（镜像后端 422）。 */
function requireText(value: string | undefined | null, message: string): string {
  const text = trimText(value)
  if (text === '') throw new ApiError(message)
  return text
}

// ───────────────────────── 元信息 / 全量读 ─────────────────────────

/** 场馆域配置元信息（版本号），供页头展示。 */
export function getVenueMeta(): Promise<VenueConfigMeta> {
  return http<VenueConfigMeta>({
    url: '/admin/venue/meta',
    silent: true,
    mock: () => ({ version: store.version }),
  })
}

/** 后台场馆配置全量读（含停用 / 关闭项；各列表按 sortOrder 升序）。 */
export function getVenueConfig(): Promise<AdminVenueConfig> {
  return http<AdminVenueConfig>({
    url: '/admin/venue/config',
    mock: () => ({
      maps: clone(store.maps).sort((a, b) => a.sortOrder - b.sortOrder),
      markers: clone(store.markers).sort((a, b) => a.sortOrder - b.sortOrder),
      services: clone(store.services).sort((a, b) => a.sortOrder - b.sortOrder),
      dining: clone(store.dining).sort((a, b) => a.sortOrder - b.sortOrder),
      hotels: clone(store.hotels).sort((a, b) => a.sortOrder - b.sortOrder),
    }),
  })
}

// ───────────────────────── 设施写：地图 / 标记 / 服务 ─────────────────────────

/** 保存场馆地图（空 id 新增 / 非空 id 更新；按 facility 主键 upsert）。 */
export function saveVenueMap(input: AdminVenueMap): Promise<VenueSaveResult> {
  return http<VenueSaveResult>({
    url: '/admin/venue/map/save',
    method: 'POST',
    data: {
      id: input.id,
      mapKey: input.mapKey,
      titleZh: input.title.zh,
      titleEn: input.title.en,
      badgeTextZh: input.badgeText.zh,
      badgeTextEn: input.badgeText.en,
      badgeColor: input.badgeColor,
      image: input.image,
      legends: JSON.stringify(
        input.legends.map((l) => ({ filter: l.filter, labelZh: l.label.zh, labelEn: l.label.en })),
      ),
      sortOrder: input.sortOrder,
      enabled: input.enabled,
    },
    loading: true,
    mock: () => {
      const key = requireText(input.mapKey, '请填写地图业务键')
      requireText(input.title.zh, '请填写地图标题')
      const record: AdminVenueMap = {
        ...clone(input),
        mapKey: key,
        legends: input.legends
          .filter((l) => trimText(l.filter) !== '')
          .map((l) => ({ filter: trimText(l.filter), label: { zh: trimText(l.label.zh), en: trimText(l.label.en) } })),
      }
      return upsertFacility(store.maps, record, '场馆地图不存在', key)
    },
  })
}

/** 保存地图标记（热点 / 区域；空 id 新增 / 非空 id 更新）。 */
export function saveVenueMarker(input: AdminVenueMarker): Promise<VenueSaveResult> {
  return http<VenueSaveResult>({
    url: '/admin/venue/marker/save',
    method: 'POST',
    data: {
      id: input.id,
      markerKey: input.markerKey,
      parentKey: input.parentKey,
      kind: input.kind,
      labelZh: input.label.zh,
      labelEn: input.label.en,
      icon: input.icon,
      color: input.color,
      top: input.top,
      left: input.left,
      width: input.width,
      height: input.height,
      sortOrder: input.sortOrder,
      enabled: input.enabled,
    },
    loading: true,
    mock: () => {
      const key = requireText(input.markerKey, '请填写标记业务键')
      const parentKey = requireText(input.parentKey, '请选择标记所属地图')
      const kind = input.kind === 'zone' ? 'zone' : 'hotspot'
      const record: AdminVenueMarker = { ...clone(input), markerKey: key, parentKey, kind }
      return upsertFacility(store.markers, record, '场馆标记不存在', key)
    },
  })
}

/** 保存展馆服务（空 id 新增 / 非空 id 更新）。 */
export function saveVenueService(input: AdminVenueService): Promise<VenueSaveResult> {
  return http<VenueSaveResult>({
    url: '/admin/venue/service/save',
    method: 'POST',
    data: {
      id: input.id,
      serviceKey: input.serviceKey,
      nameZh: input.name.zh,
      nameEn: input.name.en,
      descZh: input.desc.zh,
      descEn: input.desc.en,
      icon: input.icon,
      iconColor: input.iconColor,
      sortOrder: input.sortOrder,
      enabled: input.enabled,
    },
    loading: true,
    mock: () => {
      const key = requireText(input.serviceKey, '请填写服务业务键')
      requireText(input.name.zh, '请填写服务名称')
      const record: AdminVenueService = { ...clone(input), serviceKey: key }
      return upsertFacility(store.services, record, '展馆服务不存在', key)
    },
  })
}

// ───────────────────────── 餐饮 / 酒店写 ─────────────────────────

/** 保存餐饮点（空 id 新增 / 非空 id 更新）。 */
export function saveVenueDining(input: AdminVenueDining): Promise<VenueSaveResult> {
  return http<VenueSaveResult>({
    url: '/admin/venue/dining/save',
    method: 'POST',
    data: {
      id: input.id,
      group: input.group,
      nameZh: input.name.zh,
      nameEn: input.name.en,
      metaZh: input.meta.zh,
      metaEn: input.meta.en,
      icon: input.icon,
      iconColor: input.iconColor,
      isOpen: input.open,
      sortOrder: input.sortOrder,
    },
    loading: true,
    mock: () => {
      requireText(input.name.zh, '请填写餐饮名称')
      const group = input.group === 'outside' ? 'outside' : 'inside'
      const record: AdminVenueDining = { ...clone(input), group }
      return upsertSimple(store.dining, record, () => String(++store.diningSeq), '餐饮点不存在')
    },
  })
}

/** 保存周边酒店（空 id 新增 / 非空 id 更新）。 */
export function saveVenueHotel(input: AdminVenueHotel): Promise<VenueSaveResult> {
  return http<VenueSaveResult>({
    url: '/admin/venue/hotel/save',
    method: 'POST',
    data: {
      id: input.id,
      nameZh: input.name.zh,
      nameEn: input.name.en,
      metaZh: input.meta.zh,
      metaEn: input.meta.en,
      addressZh: input.address.zh,
      addressEn: input.address.en,
      navKeyword: input.navKeyword,
      sortOrder: input.sortOrder,
      enabled: input.enabled,
    },
    loading: true,
    mock: () => {
      requireText(input.name.zh, '请填写酒店名称')
      return upsertSimple(store.hotels, clone(input), () => String(++store.hotelSeq), '酒店不存在')
    },
  })
}

// ───────────────────────── 删除 ─────────────────────────

/** 删除一项场馆配置（kind ∈ map/marker/service/dining/hotel）。 */
export function removeVenueItem(kind: VenueDeleteKind, id: string): Promise<{ kind: string; id: string }> {
  return http<{ kind: string; id: string }>({
    url: '/admin/venue/delete',
    method: 'POST',
    data: { kind, id },
    loading: true,
    mock: () => {
      const list = listOf(kind)
      if (!list.some((x) => x.id === id)) throw new ApiError(notFoundMessage(kind))
      removeFrom(kind, id)
      bumpVersion()
      return { kind, id }
    },
  })
}

// ───────────────────────── 内部工具 ─────────────────────────

/**
 * 设施 upsert（map/marker/service 共用 facility 主键序列）：空 id 新增、非空 id 找不到抛错。
 * 写为不可变替换并刷新 version。
 */
function upsertFacility<T extends { id: string }>(
  list: T[],
  record: T,
  notFound: string,
  key: string,
): VenueSaveResult {
  const id = trimText(record.id)
  if (id === '') {
    const newId = String(++store.facilitySeq)
    const created = { ...record, id: newId }
    list.push(created)
    bumpVersion()
    return { id: newId, key }
  }
  const index = list.findIndex((x) => x.id === id)
  if (index < 0) throw new ApiError(notFound)
  list[index] = { ...record, id }
  bumpVersion()
  return { id, key }
}

/** 餐饮 / 酒店 upsert（各自主键序列）。 */
function upsertSimple<T extends { id: string }>(
  list: T[],
  record: T,
  genId: () => string,
  notFound: string,
): VenueSaveResult {
  const id = trimText(record.id)
  if (id === '') {
    const newId = genId()
    list.push({ ...record, id: newId })
    bumpVersion()
    return { id: newId }
  }
  const index = list.findIndex((x) => x.id === id)
  if (index < 0) throw new ApiError(notFound)
  list[index] = { ...record, id }
  bumpVersion()
  return { id }
}

function listOf(kind: VenueDeleteKind): { id: string }[] {
  switch (kind) {
    case 'map':
      return store.maps
    case 'marker':
      return store.markers
    case 'service':
      return store.services
    case 'dining':
      return store.dining
    default:
      return store.hotels
  }
}

function removeFrom(kind: VenueDeleteKind, id: string): void {
  switch (kind) {
    case 'map':
      store.maps = store.maps.filter((x) => x.id !== id)
      break
    case 'marker':
      store.markers = store.markers.filter((x) => x.id !== id)
      break
    case 'service':
      store.services = store.services.filter((x) => x.id !== id)
      break
    case 'dining':
      store.dining = store.dining.filter((x) => x.id !== id)
      break
    default:
      store.hotels = store.hotels.filter((x) => x.id !== id)
      break
  }
}

function notFoundMessage(kind: VenueDeleteKind): string {
  switch (kind) {
    case 'dining':
      return '餐饮点不存在'
    case 'hotel':
      return '酒店不存在'
    default:
      return '场馆设施不存在'
  }
}
