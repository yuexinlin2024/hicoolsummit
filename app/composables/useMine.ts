/**
 * useMine —— 「我的」个人中心数据装配（US-071）。
 *
 * 单页多角色态（未登录/观众/嘉宾/展商/工作人员）由【真实数据】驱动：
 *  - 登录态：useUserStore().isLoggedIn（未登录 → 仅渲染登录引导 + 公共功能入口，不拉数据）；
 *  - 用户身份：getProfile()（name/avatar/effectiveRoleCode/staffLinked/boundExhibitorId）；
 *  - 个人中心聚合：getMineOverview()（计数 + 打卡进度 + 我的日程入口显隐 §3.3.2）；
 *  - 展商卡：仅 effectiveRoleCode==='exhibitor' 且已绑定主体时，getMyExhibitor() 派生（展位/布展须知）。
 *
 * dev 预览：load(preview) 接受 ?state=guest|audience|speaker|exhibitor|staff（对齐原型 my.html 的 ?state= 参数；
 *   guest=未登录、speaker=嘉宾），仅用于 agent-browser / 真机预览各角色态，真实数据由登录态 + 后端驱动（不传即真实）。
 *
 * 翻 VITE_USE_MOCK=false 即接真后端，service / 页面签名不变。
 */
import { ref } from 'vue'
import { getProfile } from '@/services/user'
import { getMyExhibitor } from '@/services/exhibitor'
import { getMineOverview } from '@/services/mine'
import { useUserStore } from '@/stores/user'
import type { ExhibitorDetail, LangText, MineOverview, RoleCode, User } from '@/types'

/** dev 预览角色态（对齐原型 my.html ?state=；guest=未登录, speaker=嘉宾）。 */
export type MinePreviewState = 'guest' | 'audience' | 'speaker' | 'exhibitor' | 'staff'

/** 角色键：'none'=未登录；其余对齐 RoleCode（guest=嘉宾）。 */
export type MineRoleKey = 'none' | RoleCode

/** 展商卡视图模型（展位信息 + 布展须知，§3.10.1/§5.3.3）。 */
export interface MineExhibitorVM {
  exhibitorId: string
  name: LangText
  /** 展馆位置 */
  venueName?: LangText
  /** 展位号 */
  boothNo?: string
  /** 布展须知文档（LangText URL；未配则入口置灰提示） */
  setupGuideDoc?: LangText
}

/** 「我的」页视图模型（装配后供页面消费，屏蔽真实/预览来源差异）。 */
export interface MineVM {
  loggedIn: boolean
  roleKey: MineRoleKey
  name: string
  org: string
  avatar: string
  messagePending: number
  noticeUnread: number
  stampCollected: number
  stampTotal: number
  /** 我的日程入口显隐（§3.3.2，默认开启） */
  myScheduleEntryVisible: boolean
  /** 展商卡（仅展商态非 null） */
  exhibitor: MineExhibitorVM | null
  /** 观众邀请（内部）入口：后台已完成账号关联的内部员工 */
  inviteVisible: boolean
  /** 领奖核验入口：工作人员 */
  verifyVisible: boolean
}

/** 未登录视图模型：仅登录引导 + 公共功能入口（我的日程入口默认开启，目标页自行登录门控）。 */
function guestVM(): MineVM {
  return {
    loggedIn: false,
    roleKey: 'none',
    name: '',
    org: '',
    avatar: '',
    messagePending: 0,
    noticeUnread: 0,
    stampCollected: 0,
    stampTotal: 0,
    myScheduleEntryVisible: true,
    exhibitor: null,
    inviteVisible: false,
    verifyVisible: false,
  }
}

function toExhibitorVM(ex: ExhibitorDetail): MineExhibitorVM {
  return {
    exhibitorId: ex.id,
    name: ex.name,
    venueName: ex.venueName,
    boothNo: ex.boothNo,
    setupGuideDoc: ex.setupGuideDoc,
  }
}

function buildVM(profile: User, overview: MineOverview, exhibitor: MineExhibitorVM | null): MineVM {
  return {
    loggedIn: true,
    roleKey: profile.effectiveRoleCode,
    name: profile.name,
    org: profile.company,
    avatar: profile.avatar,
    messagePending: overview.messagePending,
    noticeUnread: overview.noticeUnread,
    stampCollected: overview.stamp.collected,
    stampTotal: overview.stamp.total,
    myScheduleEntryVisible: overview.myScheduleEntryVisible,
    exhibitor,
    inviteVisible: !!profile.staffLinked,
    verifyVisible: profile.effectiveRoleCode === 'staff',
  }
}

/** dev 预览：按 ?state= 合成各角色态视图模型（仅预览，数值仿真原型 my.html 各态示例）。 */
function buildPreviewVM(state: MinePreviewState): MineVM {
  if (state === 'guest') return guestVM()
  const common = { ...guestVM(), loggedIn: true }
  if (state === 'audience') {
    return {
      ...common,
      roleKey: 'audience',
      name: '张伟',
      org: '峰会观众',
      messagePending: 1,
      noticeUnread: 1,
      stampCollected: 0,
      stampTotal: 5,
    }
  }
  if (state === 'speaker') {
    return {
      ...common,
      roleKey: 'guest',
      name: '张伟教授',
      org: '清华大学 · 计算机系',
      messagePending: 3,
      noticeUnread: 2,
      stampCollected: 2,
      stampTotal: 5,
    }
  }
  if (state === 'exhibitor') {
    return {
      ...common,
      roleKey: 'exhibitor',
      name: '张伟',
      org: '阳光电源科技有限公司',
      messagePending: 1,
      noticeUnread: 1,
      stampCollected: 3,
      stampTotal: 5,
      exhibitor: {
        exhibitorId: 'ex_self',
        name: { zh: '阳光电源科技有限公司', en: 'Sunshine Power Tech Co., Ltd.' },
        venueName: { zh: 'A2 馆 · 科技企业集群展区', en: 'Hall A2 · Tech Enterprise Cluster' },
        boothNo: 'A2-18',
        setupGuideDoc: {
          zh: 'https://example.com/files/hicool2026-setup-guide.pdf',
          en: 'https://example.com/files/hicool2026-setup-guide-en.pdf',
        },
      },
    }
  }
  // staff
  return {
    ...common,
    roleKey: 'staff',
    name: '张伟',
    org: 'HICOOL 运营团队 · 峰会执行',
    messagePending: 1,
    noticeUnread: 2,
    stampCollected: 0,
    stampTotal: 5,
    inviteVisible: true,
    verifyVisible: true,
  }
}

export function useMine() {
  const userStore = useUserStore()
  const loading = ref(true)
  const loadError = ref(false)
  const vm = ref<MineVM>(guestVM())

  /**
   * 加载个人中心：preview 传入则走 dev 预览态（不拉网络）；否则按真实登录态 + 后端装配。
   * 未登录不拉数据（仅渲染登录引导 + 公共入口）；登录后并行拉 profile + overview，展商态再拉 myExhibitor。
   */
  async function load(preview?: MinePreviewState): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      if (preview) {
        vm.value = buildPreviewVM(preview)
        return
      }
      if (!userStore.isLoggedIn) {
        vm.value = guestVM()
        return
      }
      const [profile, overview] = await Promise.all([getProfile(), getMineOverview()])
      let exhibitor: MineExhibitorVM | null = null
      if (profile.effectiveRoleCode === 'exhibitor' && profile.boundExhibitorId) {
        const ex = await getMyExhibitor()
        if (ex) exhibitor = toExhibitorVM(ex)
      }
      vm.value = buildVM(profile, overview, exhibitor)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  return { loading, loadError, vm, load }
}
