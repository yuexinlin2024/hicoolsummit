/**
 * 国家/地区区号参考数据（US-020）。
 * 1:1 取自原型 country-select.html：常用 10 国 + A-Z 字母分组全球列表（字母分组沿用原型口径）。
 * 这是静态参考数据（区号字典），故落 data/ 而非 services/（无需走后端/Mock）。
 * 名称用 {zh,en}（页面经 pickText 取当前语言）；code 含「+」前缀。
 */
import type { LangText } from '@/types/common'

/** 单个国家/地区区号项。 */
export interface CountryRegion {
  /** 名称（多语言）。 */
  name: LangText
  /** 国际区号，含「+」前缀，如 '+86'。 */
  code: string
}

/** 字母分组（letter 为 A-Z 锚点；items 为该组下国家）。 */
export interface CountryGroup {
  letter: string
  items: CountryRegion[]
}

/** 常用国家或地区（原型 commonCountries，10 项）。 */
export const COMMON_COUNTRIES: CountryRegion[] = [
  { name: { zh: '中国大陆', en: 'Chinese Mainland' }, code: '+86' },
  { name: { zh: '日本', en: 'Japan' }, code: '+81' },
  { name: { zh: '韩国', en: 'Korea' }, code: '+82' },
  { name: { zh: '新加坡', en: 'Singapore' }, code: '+65' },
  { name: { zh: '美国', en: 'United States' }, code: '+1' },
  { name: { zh: '加拿大', en: 'Canada' }, code: '+1' },
  { name: { zh: '澳大利亚', en: 'Australia' }, code: '+61' },
  { name: { zh: '德国', en: 'Germany' }, code: '+49' },
  { name: { zh: '英国', en: 'United Kingdom' }, code: '+44' },
  { name: { zh: '法国', en: 'France' }, code: '+33' },
]

/** A-Z 字母分组全球列表（字母分组与顺序沿用原型 alphaData）。 */
export const ALPHA_GROUPS: CountryGroup[] = [
  {
    letter: 'A',
    items: [
      { name: { zh: '澳大利亚', en: 'Australia' }, code: '+61' },
      { name: { zh: '阿富汗', en: 'Afghanistan' }, code: '+93' },
      { name: { zh: '阿尔巴尼亚', en: 'Albania' }, code: '+355' },
      { name: { zh: '阿尔及利亚', en: 'Algeria' }, code: '+213' },
      { name: { zh: '安道尔', en: 'Andorra' }, code: '+376' },
      { name: { zh: '安哥拉', en: 'Angola' }, code: '+244' },
      { name: { zh: '安圭拉', en: 'Anguilla' }, code: '+1264' },
      { name: { zh: '安提瓜和巴布达', en: 'Antigua and Barbuda' }, code: '+1268' },
      { name: { zh: '阿根廷', en: 'Argentina' }, code: '+54' },
    ],
  },
  {
    letter: 'B',
    items: [
      { name: { zh: '巴西', en: 'Brazil' }, code: '+55' },
      { name: { zh: '白俄罗斯', en: 'Belarus' }, code: '+375' },
    ],
  },
  {
    letter: 'C',
    items: [
      { name: { zh: '加拿大', en: 'Canada' }, code: '+1' },
      { name: { zh: '智利', en: 'Chile' }, code: '+56' },
    ],
  },
  {
    letter: 'D',
    items: [{ name: { zh: '丹麦', en: 'Denmark' }, code: '+45' }],
  },
  {
    letter: 'E',
    items: [
      { name: { zh: '埃及', en: 'Egypt' }, code: '+20' },
      { name: { zh: '厄瓜多尔', en: 'Ecuador' }, code: '+593' },
    ],
  },
  {
    letter: 'F',
    items: [
      { name: { zh: '法国', en: 'France' }, code: '+33' },
      { name: { zh: '芬兰', en: 'Finland' }, code: '+358' },
    ],
  },
  {
    letter: 'G',
    items: [
      { name: { zh: '德国', en: 'Germany' }, code: '+49' },
      { name: { zh: '加纳', en: 'Ghana' }, code: '+233' },
    ],
  },
  {
    letter: 'H',
    items: [
      { name: { zh: '匈牙利', en: 'Hungary' }, code: '+36' },
      { name: { zh: '洪都拉斯', en: 'Honduras' }, code: '+504' },
    ],
  },
  {
    letter: 'I',
    items: [
      { name: { zh: '印度', en: 'India' }, code: '+91' },
      { name: { zh: '印度尼西亚', en: 'Indonesia' }, code: '+62' },
    ],
  },
  {
    letter: 'J',
    items: [
      { name: { zh: '日本', en: 'Japan' }, code: '+81' },
      { name: { zh: '约旦', en: 'Jordan' }, code: '+962' },
    ],
  },
  {
    letter: 'K',
    items: [
      { name: { zh: '韩国', en: 'Korea' }, code: '+82' },
      { name: { zh: '科威特', en: 'Kuwait' }, code: '+965' },
    ],
  },
  {
    letter: 'L',
    items: [
      { name: { zh: '老挝', en: 'Laos' }, code: '+856' },
      { name: { zh: '黎巴嫩', en: 'Lebanon' }, code: '+961' },
    ],
  },
  {
    letter: 'M',
    items: [
      { name: { zh: '马来西亚', en: 'Malaysia' }, code: '+60' },
      { name: { zh: '墨西哥', en: 'Mexico' }, code: '+52' },
    ],
  },
  {
    letter: 'N',
    items: [
      { name: { zh: '荷兰', en: 'Netherlands' }, code: '+31' },
      { name: { zh: '新西兰', en: 'New Zealand' }, code: '+64' },
    ],
  },
  {
    letter: 'O',
    items: [{ name: { zh: '阿曼', en: 'Oman' }, code: '+968' }],
  },
  {
    letter: 'P',
    items: [
      { name: { zh: '巴基斯坦', en: 'Pakistan' }, code: '+92' },
      { name: { zh: '菲律宾', en: 'Philippines' }, code: '+63' },
    ],
  },
  {
    letter: 'Q',
    items: [{ name: { zh: '卡塔尔', en: 'Qatar' }, code: '+974' }],
  },
  {
    letter: 'R',
    items: [
      { name: { zh: '俄罗斯', en: 'Russia' }, code: '+7' },
      { name: { zh: '罗马尼亚', en: 'Romania' }, code: '+40' },
    ],
  },
  {
    letter: 'S',
    items: [
      { name: { zh: '新加坡', en: 'Singapore' }, code: '+65' },
      { name: { zh: '西班牙', en: 'Spain' }, code: '+34' },
      { name: { zh: '瑞典', en: 'Sweden' }, code: '+46' },
    ],
  },
  {
    letter: 'T',
    items: [
      { name: { zh: '泰国', en: 'Thailand' }, code: '+66' },
      { name: { zh: '土耳其', en: 'Turkey' }, code: '+90' },
    ],
  },
  {
    letter: 'U',
    items: [
      { name: { zh: '英国', en: 'United Kingdom' }, code: '+44' },
      { name: { zh: '美国', en: 'United States' }, code: '+1' },
    ],
  },
  {
    letter: 'V',
    items: [{ name: { zh: '越南', en: 'Vietnam' }, code: '+84' }],
  },
  {
    letter: 'W',
    items: [{ name: { zh: '乌克兰', en: 'Ukraine' }, code: '+380' }],
  },
  {
    letter: 'X',
    items: [{ name: { zh: '希腊', en: 'Greece' }, code: '+30' }],
  },
  {
    letter: 'Y',
    items: [{ name: { zh: '也门', en: 'Yemen' }, code: '+967' }],
  },
  {
    letter: 'Z',
    items: [
      { name: { zh: '赞比亚', en: 'Zambia' }, code: '+260' },
      { name: { zh: '津巴布韦', en: 'Zimbabwe' }, code: '+263' },
    ],
  },
]

/** 默认区号（中国大陆 +86）。 */
export const DEFAULT_REGION: CountryRegion = COMMON_COUNTRIES[0]

/**
 * 国家选择回传事件名（country-select → 调用页）。
 * 调用页在 navigateTo 前 `uni.$once(COUNTRY_SELECT_EVENT, cb)`，选择页选中后 `uni.$emit` 再 navigateBack。
 */
export const COUNTRY_SELECT_EVENT = 'auth:country-selected'
