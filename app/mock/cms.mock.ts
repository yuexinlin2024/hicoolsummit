/**
 * CMS 首页配置 mock（US-115 主链路：home）。
 * 模块骨架顺序见 §4.3：hero → quickNav → highlights → impact → summitFormat
 *   → guests → media → sponsors → partners → assistantFab → ticketNotify。
 * 覆盖边界态：
 *  - 全模块铺满（默认招募期 recruitment）+ 三阶段 overrides（宣传/招募/冲刺浅覆盖）
 *  - 超长文案/中英混排（hero/ticketNotify）
 *  - 可选字段缺失（guest 无 company/title、highlight 无 desc/image、partner logo 为空→文字占位）
 * 场景：empty → 各列表型模块清空（演示空态/隐藏）；error → 抛错演示错误态。
 */
import type { HomeConfig, HomeModule } from '@/types'
import { clone, failIfErrorScenario, isScenario, placeholderImage } from './_shared'

const modules: HomeModule[] = [
  {
    type: 'hero',
    visible: true,
    sortOrder: 1,
    data: {
      title: { zh: 'HICOOL 2026 全球创业者峰会', en: 'HICOOL 2026 Global Entrepreneurship Summit' },
      subtitle: { zh: 'GLOBAL ENTREPRENEUR SUMMIT', en: 'GLOBAL ENTREPRENEUR SUMMIT' },
      date: { zh: '2026年8月18日 - 19日', en: 'Aug 18-19, 2026' },
      location: { zh: '中国·北京 国家会议中心', en: 'CNCC, Beijing, China' },
      background: 'linear-gradient(135deg,#4f46e5,#7c3aed)',
      decorImage: placeholderImage('hero-decor', 750, 480),
    },
    // 宣传期展示 CTA；冲刺期更换主标题文案。
    overrides: {
      promotion: {
        data: {
          title: {
            zh: '抢先预约 · HICOOL 2026 全球创业者峰会即将开启全球招募与早鸟通道',
            en: 'Save the date · HICOOL 2026 — early-bird and global recruitment opening soon',
          },
          cta: { text: { zh: '预约提醒', en: 'Notify me' }, link: '/pages/ticket/ticket', visible: true },
        },
      },
      sprint: {
        data: {
          title: { zh: '倒计时 · 峰会即将开幕', en: 'Final countdown · Summit starts soon' },
        },
      },
    },
  },
  {
    type: 'quickNav',
    visible: true,
    sortOrder: 2,
    data: {
      items: [
        { id: 'qn1', icon: 'ticket', label: { zh: '我的门票', en: 'My Ticket' }, link: '/pages/ticket/my-ticket', sortOrder: 1, visible: true },
        { id: 'qn2', icon: 'calendar', label: { zh: '日程', en: 'Schedule' }, link: '/pages/schedule/schedule', sortOrder: 2, visible: true },
        { id: 'qn3', icon: 'shop', label: { zh: '展商', en: 'Exhibitors' }, link: '/pages/exhibitor/exhibitor', sortOrder: 3, visible: true },
        { id: 'qn4', icon: 'map', label: { zh: '场馆', en: 'Venue' }, link: '/pages/venue/venue', sortOrder: 4, visible: true },
        { id: 'qn5', icon: 'gift', label: { zh: '集章', en: 'Stamps' }, link: '/pages/ticket/stamp', sortOrder: 5, visible: true },
      ],
    },
  },
  {
    type: 'highlights',
    visible: true,
    sortOrder: 3,
    data: {
      // 原型 4 大核心亮点（含 1 张可选字段缺失项验证降级 + 1 张 visible:false 验证显示开关过滤）。
      items: [
        {
          id: 'hl1',
          title: { zh: '资深产业专家观点分享', en: 'Insights from industry experts' },
          desc: {
            zh: '峰会将邀请国内外专家学者、产业领袖、投资大咖，现场分享前沿科技洞察、创新发展思路、创业路径探索。',
            en: 'Scholars, industry leaders and top investors share frontier tech insights and entrepreneurial paths.',
          },
          image: placeholderImage('hl1', 600, 420),
          sortOrder: 1,
          visible: true,
        },
        // 可选字段缺失：无 desc、无 image（boundary：回退品牌渐变底 + 仅标题）。
        { id: 'hl2', title: { zh: '科创未来之星汇聚一堂', en: 'Rising tech stars gather' }, sortOrder: 2, visible: true },
        {
          id: 'hl3',
          title: { zh: '创业生态资源精准匹配', en: 'Precise ecosystem matching' },
          desc: {
            zh: '峰会将邀请产业头部企业和创新生态机构，发布应用场景需求，实现创新技术与产业应用的精准对接。',
            en: 'Leading enterprises and ecosystem partners post real demand for precise tech-to-industry matching.',
          },
          image: placeholderImage('hl3', 600, 420),
          sortOrder: 3,
          visible: true,
        },
        {
          id: 'hl4',
          title: { zh: '系列配套活动精彩呈现', en: 'A series of vibrant side events' },
          desc: {
            zh: '峰会期间将举办校友欢聚之夜、科技文化消费节、人才北京行等丰富多元的配套活动，带来更强互动体验。',
            en: 'Alumni night, tech & culture festival and talent tours bring richer interactive experiences.',
          },
          image: placeholderImage('hl4', 600, 420),
          sortOrder: 4,
          visible: true,
        },
        // 显示开关边界：visible:false → 该卡片被过滤不渲染（验证后台单卡显隐）。
        {
          id: 'hl5',
          title: { zh: '【已隐藏】下线的亮点卡片', en: '[Hidden] disabled highlight' },
          image: placeholderImage('hl5', 600, 420),
          sortOrder: 5,
          visible: false,
        },
      ],
    },
  },
  {
    type: 'impact',
    visible: true,
    sortOrder: 4,
    data: {
      note: {
        zh: 'HICOOL全球创业者峰会已成功举办6届，吸引了来自德国、法国、加拿大、瑞典、荷兰、丹麦、伊朗、澳大利亚、墨西哥、巴西、南非、日本、新加坡等百余个国家和地区的2,000余家展商参展。',
        en: 'The HICOOL Global Entrepreneur Summit has been held 6 times, drawing 2,000+ exhibitors from 100+ countries and regions including Germany, France, Canada, Sweden, the Netherlands, Japan and Singapore.',
      },
      // 6 数据卡（3×2，按 sortOrder 升序、过滤 visible）；value 末尾的单位（㎡ / +）由组件解析为小字。
      // 末位 st7 visible:false → 被过滤不渲染（验证显示开关），可见仍 6 张 = 3×2。
      stats: [
        { id: 'st1', value: '40,000㎡', label: { zh: '总面积', en: 'Total area' }, sortOrder: 1, visible: true },
        { id: 'st2', value: '500+', label: { zh: '优秀展商', en: 'Exhibitors' }, sortOrder: 2, visible: true },
        { id: 'st3', value: '50,000+', label: { zh: '峰会观众', en: 'Visitors' }, sortOrder: 3, visible: true },
        { id: 'st4', value: '1,000+', label: { zh: '投资机构', en: 'Investors' }, sortOrder: 4, visible: true },
        { id: 'st5', value: '1000+', label: { zh: '合作媒体', en: 'Media partners' }, sortOrder: 5, visible: true },
        { id: 'st6', value: '120+', label: { zh: '同期活动', en: 'Side events' }, sortOrder: 6, visible: true },
        { id: 'st7', value: '0', label: { zh: '【已隐藏】下线数据卡', en: '[Hidden] stat' }, sortOrder: 7, visible: false },
      ],
      // 12 大核心方向（赛道列表，2 列渲染，按 sortOrder 升序、过滤 visible）。
      // 末位 tk13 visible:false → 被过滤不渲染（验证显示开关），可见仍 12 项。
      tracks: [
        { id: 'tk1', text: { zh: '集成电路 / 量子信息', en: 'ICs / Quantum Info' }, sortOrder: 1, visible: true },
        { id: 'tk2', text: { zh: '人工智能 / 机器人', en: 'AI / Robotics' }, sortOrder: 2, visible: true },
        { id: 'tk3', text: { zh: '5G / 6G / 物联网 / 智慧城市', en: '5G / 6G / IoT / Smart City' }, sortOrder: 3, visible: true },
        { id: 'tk4', text: { zh: '区块链 / 金融科技', en: 'Blockchain / Fintech' }, sortOrder: 4, visible: true },
        { id: 'tk5', text: { zh: '医药健康 / 医疗器械 / 脑机接口', en: 'Healthcare / Devices / BCI' }, sortOrder: 5, visible: true },
        { id: 'tk6', text: { zh: '生物技术 / 健康服务', en: 'Biotech / Health Services' }, sortOrder: 6, visible: true },
        { id: 'tk7', text: { zh: '高端仪器设备 / 通用型关键零部件', en: 'High-end Instruments / Core Parts' }, sortOrder: 7, visible: true },
        { id: 'tk8', text: { zh: '关键新材料 / 绿色先进能源', en: 'New Materials / Green Energy' }, sortOrder: 8, visible: true },
        { id: 'tk9', text: { zh: '智能装备 / 新能源智能汽车', en: 'Smart Equipment / NEV' }, sortOrder: 9, visible: true },
        { id: 'tk10', text: { zh: '软件和信息服务 / 科技服务', en: 'Software / Tech Services' }, sortOrder: 10, visible: true },
        { id: 'tk11', text: { zh: '现代农业 / 食品科技', en: 'Modern Agriculture / Food Tech' }, sortOrder: 11, visible: true },
        { id: 'tk12', text: { zh: '文化创意', en: 'Cultural & Creative' }, sortOrder: 12, visible: true },
        { id: 'tk13', text: { zh: '【已隐藏】下线赛道', en: '[Hidden] track' }, sortOrder: 13, visible: false },
      ],
    },
  },
  {
    type: 'summitFormat',
    visible: true,
    sortOrder: 5,
    data: {
      tabs: [
        {
          id: 'sf1',
          name: { zh: '10大展区', en: '10 Expo Zones' },
          display: 'list',
          items: [
            { id: 'sfi1', title: { zh: 'HICOOL服务首都高质量发展成果展区', en: 'Capital High-Quality Development Zone' }, sortOrder: 1, visible: true },
            { id: 'sfi2', title: { zh: 'HICOOL获奖项目展区', en: 'Award-Winning Projects Zone' }, sortOrder: 2, visible: true },
            { id: 'sfi3', title: { zh: 'HICOOL梦想计划展区', en: 'Dream Plan Zone' }, sortOrder: 3, visible: true },
            { id: 'sfi4', title: { zh: 'HICOOL优秀项目展区', en: 'Outstanding Projects Zone' }, sortOrder: 4, visible: true },
            { id: 'sfi5', title: { zh: '国际创投机构展区', en: 'Global VC Zone' }, sortOrder: 5, visible: true },
            { id: 'sfi6', title: { zh: '科技企业集群展区', en: 'Tech Cluster Zone' }, sortOrder: 6, visible: true },
            { id: 'sfi7', title: { zh: '世界一流高校展区', en: 'Top Universities Zone' }, sortOrder: 7, visible: true },
            { id: 'sfi8', title: { zh: '标杆孵化器和特色产业园', en: 'Incubators & Industry Parks' }, sortOrder: 8, visible: true },
            { id: 'sfi9', title: { zh: '国际人才服务展区', en: 'Global Talent Services Zone' }, sortOrder: 9, visible: true },
            { id: 'sfi10', title: { zh: '省区市展区', en: 'Provincial & City Zone' }, sortOrder: 10, visible: true },
            // 显示开关边界：visible:false 不渲染（验证 §4.3 显隐过滤）
            { id: 'sfi11', title: { zh: '【已隐藏】下线展区', en: '[Hidden] zone' }, sortOrder: 11, visible: false },
          ],
        },
        {
          id: 'sf2',
          name: { zh: '1大主舞台', en: 'Main Stage' },
          display: 'list',
          items: [
            { id: 'sfi12', title: { zh: '举办颁奖盛典', en: 'Awards Ceremony' }, sortOrder: 1, visible: true },
            { id: 'sfi13', title: { zh: '重大项目签约发布仪式', en: 'Major Project Signing' }, sortOrder: 2, visible: true },
            { id: 'sfi14', title: { zh: '高峰论坛等重量级活动', en: 'Summit Forums' }, sortOrder: 3, visible: true },
          ],
        },
        {
          id: 'sf3',
          name: { zh: '特色互动空间', en: 'Interactive Spaces' },
          display: 'tags',
          note: { zh: '聚焦创新创业人群的多元化需求，打造多层次交流平台。', en: 'Multi-level networking platforms for diverse innovation needs.' },
          items: [
            { id: 'sfi15', title: { zh: '新消费市集', en: 'New Consumer Market' }, sortOrder: 1, visible: true },
            { id: 'sfi16', title: { zh: '技术研讨会', en: 'Tech Seminars' }, sortOrder: 2, visible: true },
            { id: 'sfi17', title: { zh: '闭门交流会', en: 'Closed-door Sessions' }, sortOrder: 3, visible: true },
            { id: 'sfi18', title: { zh: '投资人休息区', en: 'Investor Lounge' }, sortOrder: 4, visible: true },
            { id: 'sfi19', title: { zh: '全球人才招聘市集', en: 'Global Talent Fair' }, sortOrder: 5, visible: true },
            { id: 'sfi20', title: { zh: '媒体休息区', en: 'Media Lounge' }, sortOrder: 6, visible: true },
            { id: 'sfi21', title: { zh: '出海沙龙', en: 'Going-Global Salon' }, sortOrder: 7, visible: true },
            { id: 'sfi22', title: { zh: '更多精彩活动', en: 'More Events' }, sortOrder: 8, visible: true },
          ],
        },
      ],
      venueMap: {
        image: placeholderImage('summit-venue-map', 690, 360),
        link: '/pages/venue/venue-nav',
      },
    },
  },
  {
    type: 'guests',
    visible: true,
    sortOrder: 6,
    data: {
      items: [
        { id: 'g1', name: { zh: '张未来', en: 'Zhang Future' }, avatar: placeholderImage('g1', 200, 200), company: { zh: '某科技集团', en: 'A Tech Group' }, title: { zh: '董事长', en: 'Chairman' }, sortOrder: 1, visible: true },
        { id: 'g2', name: { zh: '李远见', en: 'Li Vision' }, avatar: placeholderImage('g2', 200, 200), company: { zh: '远见资本', en: 'Vision Capital' }, title: { zh: '管理合伙人', en: 'Managing Partner' }, sortOrder: 2, visible: true },
        // 可选字段缺失：无 company、无 title（仅展示姓名+头像，验证优雅降级）。
        { id: 'g3', name: { zh: '王创新', en: 'Wang Innovate' }, avatar: placeholderImage('g3', 200, 200), sortOrder: 3, visible: true },
        { id: 'g4', name: { zh: '陈跨界', en: 'Chen Crossover' }, avatar: placeholderImage('g4', 200, 200), company: { zh: '跨界实验室', en: 'Crossover Lab' }, title: { zh: '创始人', en: 'Founder' }, sortOrder: 4, visible: true },
        { id: 'g5', name: { zh: '赵全球', en: 'Zhao Global' }, avatar: placeholderImage('g5', 200, 200), company: { zh: '全球加速器', en: 'Global Accelerator' }, title: { zh: 'CEO', en: 'CEO' }, sortOrder: 5, visible: true },
        { id: 'g6', name: { zh: '孙智造', en: 'Sun SmartMfg' }, avatar: placeholderImage('g6', 200, 200), company: { zh: '智造未来', en: 'SmartMfg' }, title: { zh: 'CTO', en: 'CTO' }, sortOrder: 6, visible: true },
        { id: 'g7', name: { zh: '周生命', en: 'Zhou Bio' }, avatar: placeholderImage('g7', 200, 200), company: { zh: '生命科学院', en: 'Bio Institute' }, title: { zh: '院长', en: 'Dean' }, sortOrder: 7, visible: true },
        { id: 'g8', name: { zh: '吴新能', en: 'Wu Energy' }, avatar: placeholderImage('g8', 200, 200), company: { zh: '绿能科技', en: 'GreenEnergy' }, title: { zh: '联合创始人', en: 'Co-founder' }, sortOrder: 8, visible: true },
        { id: 'g9', name: { zh: '郑硬核', en: 'Zheng DeepTech' }, avatar: placeholderImage('g9', 200, 200), company: { zh: '硬核基金', en: 'DeepTech Fund' }, title: { zh: '投资总监', en: 'Investment Director' }, sortOrder: 9, visible: true },
        // 显示开关边界：visible:false 不渲染（可见仍 9 宫格，验证 §4.3 显隐过滤）
        { id: 'g10', name: { zh: '【已隐藏】嘉宾', en: '[Hidden] guest' }, avatar: placeholderImage('g10', 200, 200), sortOrder: 10, visible: false },
      ],
    },
  },
  {
    type: 'media',
    visible: true,
    sortOrder: 7,
    data: {
      // 传播数据组（原型 .media-section 6 项 = 2 行 × 3 列）。
      stats: [
        { id: 'mst1', value: '80M+', label: { zh: '全网曝光', en: 'Impressions' }, sortOrder: 1, visible: true },
        { id: 'mst2', value: '5.5M+', label: { zh: '活跃观看', en: 'Active views' }, sortOrder: 2, visible: true },
        { id: 'mst3', value: '1000+', label: { zh: '媒体关注', en: 'Media attention' }, sortOrder: 3, visible: true },
        { id: 'mst4', value: '20M+', label: { zh: '社交互动', en: 'Social interactions' }, sortOrder: 4, visible: true },
        { id: 'mst5', value: '500+', label: { zh: '参展企业', en: 'Exhibitors' }, sortOrder: 5, visible: true },
        { id: 'mst6', value: '3000+', label: { zh: '参会代表', en: 'Delegates' }, sortOrder: 6, visible: true },
        // 显示开关边界：visible:false 不渲染（可见仍 6 项 = 3 列 2 行）。
        { id: 'mst7', value: '999', label: { zh: '【已隐藏】数据', en: '[Hidden] stat' }, sortOrder: 7, visible: false },
      ],
      cards: [
        // 视频卡：无封面图 → 品牌渐变底 + 播放按钮 + 标题置顶（原型 .video-placeholder）。
        { id: 'mc1', title: { zh: '新闻联播报道回顾', en: 'CCTV news coverage' }, image: '', video: true, link: 'https://example.com/news/1', sortOrder: 1, visible: true },
        // 点亮全球：图片裁切 + 标题 + 文案（原型 .global-light-card）。
        {
          id: 'mc2',
          title: { zh: '点亮全球', en: 'Lighting up the world' },
          image: placeholderImage('mediaGlobal', 600, 286),
          desc: {
            zh: 'HICOOL峰会宣传视频登陆纽约、多伦多、伦敦、巴黎等全球主要创新城市。',
            en: 'HICOOL promo videos lit up New York, Toronto, London, Paris and other global innovation hubs.',
          },
          sortOrder: 2,
          visible: true,
        },
        // 显示开关边界：visible:false 不渲染。
        { id: 'mc3', title: { zh: '【已隐藏】图卡', en: '[Hidden] card' }, image: placeholderImage('mc3', 600, 286), sortOrder: 3, visible: false },
      ],
    },
  },
  {
    type: 'sponsors',
    visible: true,
    sortOrder: 8,
    data: {
      logos: [
        { id: 'sp1', name: { zh: '赞助商 A', en: 'Sponsor A' }, logo: placeholderImage('sponsor1', 240, 120), link: 'https://example.com', sortOrder: 1, visible: true },
        { id: 'sp2', name: { zh: '赞助商 B', en: 'Sponsor B' }, logo: placeholderImage('sponsor2', 240, 120), sortOrder: 2, visible: true },
        // Logo 为空 → 前端用文字占位（name）。
        { id: 'sp3', name: { zh: '黄金赞助 C', en: 'Gold C' }, logo: '', sortOrder: 3, visible: true },
        // 显示开关边界：visible:false 不渲染。
        { id: 'sp4', name: { zh: '【已隐藏】赞助', en: '[Hidden] sponsor' }, logo: '', sortOrder: 4, visible: false },
      ],
      scale: { mobile: 1, mp: 0.9, pc: 1.1 },
    },
  },
  {
    type: 'partners',
    visible: true,
    sortOrder: 9,
    data: {
      // 分组结构（§4.2.9 / G2）：每组 分组名 + 伙伴列表；显示样式 row 横排 / grid-4 四列网格。
      // 分组按 sortOrder + visible 渲染；组内伙伴同样按 sortOrder + visible；Logo 空值文字占位。
      groups: [
        {
          id: 'pg1',
          groupName: { zh: '战略合作', en: 'Strategic Partners' },
          display: 'row',
          sortOrder: 1,
          visible: true,
          partners: [
            { id: 'pt1', name: { zh: '战略合作A', en: 'Strategic A' }, logo: placeholderImage('partner1', 240, 120), sortOrder: 1, visible: true },
            // Logo 空 → 文字占位。
            { id: 'pt2', name: { zh: '战略合作B', en: 'Strategic B' }, logo: '', sortOrder: 2, visible: true },
            { id: 'pt3', name: { zh: '战略合作C', en: 'Strategic C' }, logo: placeholderImage('partner3', 240, 120), sortOrder: 3, visible: true },
          ],
        },
        {
          id: 'pg2',
          groupName: { zh: '金牌合作伙伴', en: 'Gold Partners' },
          display: 'row',
          sortOrder: 2,
          visible: true,
          partners: [
            { id: 'pt4', name: { zh: '金牌伙伴A', en: 'Gold A' }, logo: placeholderImage('partner4', 240, 120), sortOrder: 1, visible: true },
            { id: 'pt5', name: { zh: '金牌伙伴B', en: 'Gold B' }, logo: placeholderImage('partner5', 240, 120), sortOrder: 2, visible: true },
            // 组内显示开关边界：visible:false 不渲染。
            { id: 'pt5h', name: { zh: '【已隐藏】伙伴', en: '[Hidden]' }, logo: '', sortOrder: 3, visible: false },
            { id: 'pt6', name: { zh: '金牌伙伴C', en: 'Gold C' }, logo: placeholderImage('partner6', 240, 120), sortOrder: 4, visible: true },
          ],
        },
        {
          id: 'pg3',
          groupName: { zh: '全球单位', en: 'Global Partners' },
          display: 'grid-4',
          sortOrder: 3,
          visible: true,
          partners: [
            { id: 'pt7', name: { zh: '全球A', en: 'Global A' }, logo: placeholderImage('partner7', 200, 100), sortOrder: 1, visible: true },
            { id: 'pt8', name: { zh: '全球B', en: 'Global B' }, logo: placeholderImage('partner8', 200, 100), sortOrder: 2, visible: true },
            { id: 'pt9', name: { zh: '全球C', en: 'Global C' }, logo: placeholderImage('partner9', 200, 100), sortOrder: 3, visible: true },
            { id: 'pt10', name: { zh: '全球D', en: 'Global D' }, logo: placeholderImage('partner10', 200, 100), sortOrder: 4, visible: true },
            { id: 'pt11', name: { zh: '全球E', en: 'Global E' }, logo: placeholderImage('partner11', 200, 100), sortOrder: 5, visible: true },
            { id: 'pt12', name: { zh: '全球F', en: 'Global F' }, logo: '', sortOrder: 6, visible: true },
            { id: 'pt13', name: { zh: '全球G', en: 'Global G' }, logo: placeholderImage('partner13', 200, 100), sortOrder: 7, visible: true },
            { id: 'pt14', name: { zh: '全球H', en: 'Global H' }, logo: placeholderImage('partner14', 200, 100), sortOrder: 8, visible: true },
          ],
        },
        // 分组显示开关边界：visible:false 整组不渲染。
        {
          id: 'pg4',
          groupName: { zh: '【已隐藏】分组', en: '[Hidden] group' },
          display: 'row',
          sortOrder: 4,
          visible: false,
          partners: [
            { id: 'pt15', name: { zh: '隐藏', en: 'Hidden' }, logo: '', sortOrder: 1, visible: true },
          ],
        },
      ],
      scale: { mobile: 1, mp: 0.9, pc: 1.1 },
    },
  },
  {
    type: 'assistantFab',
    visible: true,
    sortOrder: 10,
    data: { icon: 'robot', link: '/pages/assistant/assistant' },
  },
  {
    type: 'ticketNotify',
    visible: true,
    sortOrder: 11,
    data: {
      // 1:1 还原 index_招募.html 的 .ticket-notify 默认文案（标题 + 正文）。
      title: { zh: '活动即将开始', en: 'Event starting soon' },
      text: {
        zh: '「全球创业生态峰会」将于 30 分钟后在主论坛厅开始，点击一键导航',
        en: 'Global Startup Ecosystem Summit begins in 30 min at the Main Forum Hall — tap to navigate',
      },
      link: '/pages/ticket/ticket',
      icon: 'ticket',
      // 原型 .ticket-notify 深蓝渐变（区别于品牌渐变，使通知更醒目）。
      background: 'linear-gradient(135deg, #1e3a5f 0%, #1e40af 100%)',
    },
    // §3.2.3：宣传期不展示领票通知（演示 overrides 覆盖 显隐）；冲刺期改为售罄催促（演示覆盖 标题/正文）。
    overrides: {
      promotion: { visible: false },
      sprint: {
        data: {
          title: { zh: '最后一批门票即将售罄', en: 'Last batch selling out' },
          text: {
            zh: '冲刺期专属优惠仅剩今日，立即领取你的参会通行证',
            en: 'Final-day exclusive offer — claim your pass now',
          },
        },
      },
    },
  },
]

const bottomNav: HomeConfig['bottomNav'] = [
  { key: 'home', label: { zh: '首页', en: 'Home' }, icon: 'home', visible: true },
  { key: 'schedule', label: { zh: '日程', en: 'Schedule' }, icon: 'calendar', visible: true },
  { key: 'exhibitor', label: { zh: '展商', en: 'Exhibitors' }, icon: 'shop', visible: true },
  { key: 'mine', label: { zh: '我的', en: 'Mine' }, icon: 'user', visible: true },
]

const homeConfig: HomeConfig = {
  version: '2026.05.22-1',
  stage: 'recruitment',
  lang: 'zh',
  modules,
  bottomNav,
}

/**
 * empty 场景：清空各列表型模块的内层数据，演示模块空态/隐藏；保留 hero 与 bottomNav。
 */
function emptyHomeConfig(): HomeConfig {
  const cfg = clone(homeConfig)
  cfg.version = '2026.05.22-empty'
  cfg.modules = cfg.modules.map((m) => {
    switch (m.type) {
      case 'quickNav':
        return { ...m, data: { items: [] } }
      case 'highlights':
        return { ...m, data: { items: [] } }
      case 'guests':
        return { ...m, data: { items: [] } }
      case 'media':
        return { ...m, data: { stats: [], cards: [] } }
      case 'sponsors':
        return { ...m, data: { logos: [], scale: m.data.scale } }
      case 'partners':
        return { ...m, data: { groups: [], scale: m.data.scale } }
      case 'impact':
        return { ...m, data: { stats: [], tracks: [] } }
      case 'summitFormat':
        return { ...m, data: { tabs: [] } }
      default:
        return m
    }
  })
  return cfg
}

export function homeConfigMock(): HomeConfig {
  failIfErrorScenario('首页配置加载失败')
  return isScenario('empty') ? emptyHomeConfig() : clone(homeConfig)
}
