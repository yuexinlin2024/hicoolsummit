/**
 * 场馆域 baseline mock —— 1:1 承载 venue-nav.html 的总览图/A1馆/A2馆 标记、馆内外餐饮、周边酒店、展馆服务。
 * mock 即「后台默认配置」：文案/坐标对齐原型；底图用本地 static（H5/小程序均可加载，无外链依赖）。
 */
import type { VenueConfig, VenueMarker } from '@/types'
import { clone, failIfErrorScenario, isScenario } from './_shared'

/** 总览图热点（emoji 圆点）。坐标百分比 1:1 自原型 .hotspot 内联 style。 */
const overviewMarkers: VenueMarker[] = [
  // 出入口
  { type: 'entrance', kind: 'hotspot', icon: '🚪', top: 3, left: 82, label: { zh: '北1门', en: 'North Gate 1' } },
  { type: 'entrance', kind: 'hotspot', icon: '🚪', top: 8, left: 35, label: { zh: '北5门', en: 'North Gate 5' } },
  { type: 'entrance', kind: 'hotspot', icon: '🚪', top: 14, left: 60, label: { zh: '北3门', en: 'North Gate 3' } },
  { type: 'entrance', kind: 'hotspot', icon: '🚪', top: 38, left: 95, label: { zh: '东2门', en: 'East Gate 2' } },
  { type: 'entrance', kind: 'hotspot', icon: '🚪', top: 62, left: 95, label: { zh: '东3门', en: 'East Gate 3' } },
  // 停车区
  { type: 'parking', kind: 'hotspot', icon: '🅿', top: 22, left: 30, label: { zh: '停车区', en: 'Parking' } },
  { type: 'parking', kind: 'hotspot', icon: '🅿', top: 12, left: 88, label: { zh: '停车区', en: 'Parking' } },
  { type: 'parking', kind: 'hotspot', icon: '🅿', top: 68, left: 90, label: { zh: '停车区', en: 'Parking' } },
  { type: 'parking-ug', kind: 'hotspot', icon: '🅿', top: 16, left: 63, label: { zh: '地下停车场', en: 'Underground Parking' } },
  { type: 'parking-ug', kind: 'hotspot', icon: '🅿', top: 78, left: 67, label: { zh: '地下停车场', en: 'Underground Parking' } },
  // 票务中心
  { type: 'ticket', kind: 'hotspot', icon: '⭐', top: 20, left: 66, label: { zh: '北登录厅票务', en: 'North Hall Ticketing' } },
  { type: 'ticket', kind: 'hotspot', icon: '⭐', top: 66, left: 80, label: { zh: '票务中心', en: 'Ticket Center' } },
  // 餐饮区
  { type: 'dining', kind: 'hotspot', icon: '🍴', top: 34, left: 58, label: { zh: '二层餐饮区', en: '2F Dining Area' } },
  { type: 'dining', kind: 'hotspot', icon: '🍴', top: 28, left: 64, label: { zh: '餐饮', en: 'Dining' } },
  // 便利店
  { type: 'shop', kind: 'hotspot', icon: '🏪', top: 38, left: 62, label: { zh: '便利店', en: 'Convenience Store' } },
  // 自动贩卖机
  { type: 'vending', kind: 'hotspot', icon: '🧃', top: 28, left: 58, label: { zh: '自动贩卖机', en: 'Vending Machine' } },
  // 充电宝
  { type: 'charger', kind: 'hotspot', icon: '🔋', top: 42, left: 65, label: { zh: '充电宝', en: 'Power Bank' } },
  // 卫生间
  { type: 'restroom', kind: 'hotspot', icon: '🚻', top: 44, left: 57, label: { zh: '卫生间', en: 'Restroom' } },
  { type: 'restroom', kind: 'hotspot', icon: '🚻', top: 50, left: 64, label: { zh: '卫生间', en: 'Restroom' } },
]

/** A1 馆区域高亮（z-pink/z-green；原型 A1 区域无 zone-name 标签）。 */
const a1Markers: VenueMarker[] = [
  { type: 'main-hall', kind: 'zone', color: 'pink', top: 18, left: 53, width: 28, height: 64 },
  { type: 'eco-zone', kind: 'zone', color: 'green', top: 18, left: 22, width: 30, height: 64 },
]

/** A2 馆区域高亮（含 zone-name）。 */
const a2Markers: VenueMarker[] = [
  { type: 'zone-talent', kind: 'zone', color: 'cyan', top: 8, left: 8, width: 28, height: 38, label: { zh: '国际人才服务展区', en: 'Intl Talent Services' } },
  { type: 'zone-uni', kind: 'zone', color: 'teal', top: 8, left: 37, width: 26, height: 38, label: { zh: '世界一流高校展区', en: 'World-Class Universities' } },
  { type: 'zone-dream', kind: 'zone', color: 'orange', top: 8, left: 64, width: 14, height: 18, label: { zh: '梦想计划', en: 'Dream Program' } },
  { type: 'zone-vc', kind: 'zone', color: 'blue', top: 48, left: 8, width: 18, height: 42, label: { zh: '国际创投展区', en: 'Intl Venture Capital' } },
  { type: 'zone-tech', kind: 'zone', color: 'purple', top: 48, left: 27, width: 32, height: 20, label: { zh: '科技企业集群展区', en: 'Tech Enterprise Cluster' } },
  { type: 'zone-hicool', kind: 'zone', color: 'red', top: 70, left: 27, width: 32, height: 22, label: { zh: 'HICOOL优秀项目展区', en: 'HICOOL Top Projects' } },
  { type: 'zone-award', kind: 'zone', color: 'pink', top: 28, left: 64, width: 14, height: 20, label: { zh: '获奖项目展区', en: 'Award-Winning Projects' } },
  { type: 'zone-award', kind: 'zone', color: 'pink', top: 48, left: 60, width: 14, height: 42, label: { zh: '获奖项目展区', en: 'Award-Winning Projects' } },
  { type: 'zone-theme', kind: 'zone', color: 'purple', top: 28, left: 78, width: 12, height: 20, label: { zh: '主题区', en: 'Theme Zone' } },
]

const venueConfig: VenueConfig = {
  maps: [
    {
      id: 'overview',
      title: { zh: '总览图', en: 'Overview' },
      badge: { text: { zh: '全景', en: 'Panorama' }, color: '#6366f1' },
      image: '/static/venue/zhaqu1.png',
      legends: [
        { filter: 'entrance', label: { zh: '出入口', en: 'Entrances' } },
        { filter: 'parking', label: { zh: '停车区', en: 'Parking' } },
        { filter: 'ticket', label: { zh: '票务中心', en: 'Ticketing' } },
        { filter: 'dining', label: { zh: '餐饮区', en: 'Dining' } },
        { filter: 'shop', label: { zh: '便利店', en: 'Store' } },
        { filter: 'vending', label: { zh: '贩卖机', en: 'Vending' } },
        { filter: 'charger', label: { zh: '充电宝', en: 'Charging' } },
        { filter: 'restroom', label: { zh: '卫生间', en: 'Restroom' } },
      ],
      markers: overviewMarkers,
    },
    {
      id: 'a1',
      title: { zh: 'A1馆', en: 'Hall A1' },
      badge: { text: { zh: '展位详图', en: 'Booth Map' }, color: '#ec4899' },
      image: '/static/venue/zhaqu1-a1.png',
      legends: [
        { filter: 'main-hall', label: { zh: '主会场', en: 'Main Hall' } },
        { filter: 'eco-zone', label: { zh: '生态联动展区', en: 'Eco Zone' } },
      ],
      markers: a1Markers,
    },
    {
      id: 'a2',
      title: { zh: 'A2馆', en: 'Hall A2' },
      badge: { text: { zh: '展位详图', en: 'Booth Map' }, color: '#ec4899' },
      image: '/static/venue/zhaqu1-a2.png',
      legends: [
        { filter: 'zone-talent', label: { zh: '国际人才服务', en: 'Talent Services' } },
        { filter: 'zone-uni', label: { zh: '世界高校', en: 'Universities' } },
        { filter: 'zone-dream', label: { zh: '梦想计划', en: 'Dream Program' } },
        { filter: 'zone-vc', label: { zh: '国际创投', en: 'Venture Capital' } },
        { filter: 'zone-tech', label: { zh: '科技企业集群', en: 'Tech Cluster' } },
        { filter: 'zone-hicool', label: { zh: 'HICOOL优秀项目', en: 'HICOOL Projects' } },
        { filter: 'zone-award', label: { zh: '获奖项目', en: 'Awards' } },
        { filter: 'zone-theme', label: { zh: '主题区', en: 'Theme' } },
      ],
      markers: a2Markers,
    },
  ],
  dining: [
    // 馆内
    { id: 'di1', group: 'inside', icon: '🍜', iconColor: 'orange', open: true, name: { zh: '主餐厅 · 中西自助', en: 'Main Restaurant · Buffet' }, meta: { zh: 'Hall B 1F · 11:00-14:00 / 17:00-20:00 · 电话 400-888-1001', en: 'Hall B 1F · 11:00-14:00 / 17:00-20:00 · Tel 400-888-1001' } },
    { id: 'di2', group: 'inside', icon: '☕', iconColor: 'green', open: true, name: { zh: '咖啡茶歇区', en: 'Coffee & Tea Break' }, meta: { zh: 'Hall A 大厅 · 全天供应 · 电话 400-888-1002', en: 'Hall A Lobby · All day · Tel 400-888-1002' } },
    { id: 'di3', group: 'inside', icon: '🥡', iconColor: 'blue', open: true, name: { zh: '轻食简餐区', en: 'Light Meals' }, meta: { zh: 'Hall C 2F · 10:00-16:00 · 电话 400-888-1003', en: 'Hall C 2F · 10:00-16:00 · Tel 400-888-1003' } },
    { id: 'di4', group: 'inside', icon: '🍱', iconColor: 'orange', open: true, name: { zh: 'VIP专属餐厅', en: 'VIP Restaurant' }, meta: { zh: 'Hall A 3F · 凭VIP证入场 · 电话 400-888-1004', en: 'Hall A 3F · VIP pass only · Tel 400-888-1004' } },
    // 馆外
    { id: 'do1', group: 'outside', icon: '🍔', iconColor: 'orange', open: true, name: { zh: '麦当劳 · 首都机场T3店', en: "McDonald's · Airport T3" }, meta: { zh: '距会场 800m · 06:00-23:00 · 电话 400-920-0208', en: '800m away · 06:00-23:00 · Tel 400-920-0208' } },
    { id: 'do2', group: 'outside', icon: '🍲', iconColor: 'green', open: true, name: { zh: '海底捞火锅 · 天竺店', en: 'Haidilao Hotpot · Tianzhu' }, meta: { zh: '距会场 1.2km · 09:00-03:00 · 电话 400-888-8888', en: '1.2km away · 09:00-03:00 · Tel 400-888-8888' } },
    { id: 'do3', group: 'outside', icon: '🍕', iconColor: 'blue', open: false, name: { zh: '必胜客 · 祥云小镇店', en: 'Pizza Hut · Xiangyun' }, meta: { zh: '距会场 2.5km · 暂停营业 · 电话 400-883-0909', en: '2.5km away · Temporarily closed · Tel 400-883-0909' } },
    { id: 'do4', group: 'outside', icon: '🍣', iconColor: 'orange', open: true, name: { zh: '和风料理 · 国展店', en: 'Japanese Cuisine · Expo' }, meta: { zh: '距会场 1.5km · 11:00-21:30 · 电话 010-6458-8888', en: '1.5km away · 11:00-21:30 · Tel 010-6458-8888' } },
  ],
  hotels: [
    { id: 'ho1', navKeyword: '北京国际饭店', name: { zh: '北京国际饭店', en: 'Beijing International Hotel' }, meta: { zh: '距会场 500m · 步行约7分钟 · 价位 ¥800-1200/晚', en: '500m · 7 min walk · ¥800-1200/night' }, address: { zh: '朝阳区建国门内大街9号', en: 'No.9 Jianguomennei St, Chaoyang' } },
    { id: 'ho2', navKeyword: '亚奥商务酒店', name: { zh: '亚奥商务酒店', en: 'Yaao Business Hotel' }, meta: { zh: '距会场 800m · 步行约10分钟 · 价位 ¥400-600/晚', en: '800m · 10 min walk · ¥400-600/night' }, address: { zh: '朝阳区安立路66号', en: 'No.66 Anli Rd, Chaoyang' } },
    { id: 'ho3', navKeyword: '奥林匹克花园酒店', name: { zh: '奥林匹克花园酒店', en: 'Olympic Garden Hotel' }, meta: { zh: '距会场 1.2km · 驾车约5分钟 · 价位 ¥600-900/晚', en: '1.2km · 5 min drive · ¥600-900/night' }, address: { zh: '朝阳区奥林匹克公园中心区', en: 'Olympic Park Central, Chaoyang' } },
  ],
  services: [
    { id: 'sv1', type: 'medical', icon: '🏥', iconColor: 'red', name: { zh: '医疗急救', en: 'Medical Aid' }, desc: { zh: '急救站位于 Hall A 东侧 1F，配备专业医护人员', en: 'First-aid station at Hall A East 1F, with medical staff' } },
    { id: 'sv2', type: 'lost', icon: '📦', iconColor: 'yellow', name: { zh: '失物招领', en: 'Lost & Found' }, desc: { zh: '登记失物或查询认领，服务台位于主入口处', en: 'Register or claim items at the main entrance desk' } },
    { id: 'sv3', type: 'contact', icon: '📞', iconColor: 'blue', name: { zh: '联系会务', en: 'Contact Organizer' }, desc: { zh: '在线客服 · 电话支持 400-888-0000', en: 'Online support · Tel 400-888-0000' } },
  ],
}

const emptyConfig: VenueConfig = { maps: [], dining: [], hotels: [], services: [] }

export function venueConfigMock(): VenueConfig {
  failIfErrorScenario('场馆信息加载失败，请稍后重试')
  return clone(isScenario('empty') ? emptyConfig : venueConfig)
}
