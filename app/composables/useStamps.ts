/**
 * useStamps —— 展台集章加载与打卡（US-042）。
 * 拉取 GET /ticket/stamps（getStampProgress）：进度（collected/total）+ 展台集章状态 + 活动规则 +
 * 兑换码/二维码/已领取态；翻 VITE_USE_MOCK=false 即接真后端，service / 页面签名不变（mock 见 ticket.mock.ts）。
 *
 * 打卡（stamp）：调 POST /ticket/stamp（stampBooth），成功后【乐观更新】本地进度（不可变新对象，同 schedule.markSigned）：
 *  - 标记该展台 stamped、collected+1；
 *  - 集齐（collected≥total）且后端尚未下发兑换码时，本地生成占位兑换码（同原型，真实由后端在集齐时下发）。
 * 「每个展台仅可打卡一次」：已打卡展台返回 'already' 不重复计数（端上守卫，后端同样幂等）。
 *
 * dev 预览：load(scene) 接受 ?scene=full|redeemed|empty|error，仅用于 agent-browser / 真机预览各边界态，
 *           真实数据由后端返回（不传 scene 即真实加载）。
 */
import { computed, ref } from 'vue'
import { getStampProgress, stampBooth } from '@/services/ticket'
import type { StampProgress } from '@/types'

/** 打卡结果（页面据此决定提示文案）。 */
export type StampResult =
  | { status: 'ok'; boothName: string; justCompleted: boolean }
  | { status: 'already' }
  | { status: 'full' }
  | { status: 'error' }

/** dev 预览固定兑换码 / 时间（保证截图二维码稳定）。 */
const PREVIEW_CODE = 'HC-GIFT26'
const PREVIEW_TIME = '2026-08-18 15:30'

/** 生成兑换码（'HC-' + 6 位）；真实由后端在集齐时下发，本地仅作乐观流程占位（同原型）。 */
function genRedeemCode(): string {
  return 'HC-' + Math.random().toString(36).slice(2, 8).toUpperCase()
}

/** 当前时间戳（YYYY-MM-DD HH:mm）。 */
function nowStr(): string {
  const d = new Date()
  const p = (n: number): string => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

/** dev 预览：按 scene 覆盖加载数据（不可变），仅用于预览边界态。 */
function applyPreviewScene(data: StampProgress, scene?: string): StampProgress {
  if (!scene) return data
  if (scene === 'empty') return { ...data, total: 0, collected: 0, booths: [] }
  if (scene === 'full' || scene === 'redeemed') {
    const booths = data.booths.map((b) => ({
      ...b,
      stamped: true,
      stampedAt: b.stampedAt ?? PREVIEW_TIME,
    }))
    const code = data.redeemCode ?? PREVIEW_CODE
    return {
      ...data,
      collected: data.total,
      booths,
      redeemCode: code,
      redeemQr: data.redeemQr ?? `HICOOL-GIFT-${code}`,
      redeemed: scene === 'redeemed',
      redeemedAt: scene === 'redeemed' ? (data.redeemedAt ?? PREVIEW_TIME) : data.redeemedAt,
    }
  }
  return data
}

export function useStamps() {
  const loading = ref(true)
  const loadError = ref(false)
  const data = ref<StampProgress | null>(null)
  /** 打卡进行中（防重复触发）。 */
  const checking = ref(false)

  const total = computed(() => data.value?.total ?? 0)
  const collected = computed(() => data.value?.collected ?? 0)
  const booths = computed(() => data.value?.booths ?? [])
  const rules = computed(() => data.value?.rules ?? [])
  const allCollected = computed(() => total.value > 0 && collected.value >= total.value)
  /** 已加载但活动未开放（total=0），区别于加载 / 错误态。 */
  const isEmpty = computed(
    () => !loading.value && !loadError.value && total.value === 0,
  )
  /** 进度比例 [0,1]，驱动进度环角度。 */
  const ratio = computed(() => (total.value > 0 ? Math.min(collected.value / total.value, 1) : 0))
  const redeemed = computed(() => data.value?.redeemed ?? false)
  const redeemCode = computed(() => data.value?.redeemCode ?? '')
  const redeemQr = computed(() => data.value?.redeemQr || redeemCode.value)
  const redeemedAt = computed(() => data.value?.redeemedAt ?? '')

  async function load(scene?: string): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      if (scene === 'error') throw new Error('preview-error')
      const raw = await getStampProgress()
      data.value = applyPreviewScene(raw, scene)
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  /**
   * 打卡某展台：调后端 stampBooth，成功后乐观更新本地进度（不可变）。
   * 已打卡 → 'already'；已集齐 → 'full'；后端失败 → 'error'。
   */
  async function stamp(boothId: string): Promise<StampResult> {
    const d = data.value
    if (!d) return { status: 'error' }
    if (d.collected >= d.total) return { status: 'full' }
    const target = d.booths.find((b) => b.boothId === boothId)
    if (!target) return { status: 'error' }
    if (target.stamped) return { status: 'already' }
    if (checking.value) return { status: 'error' }

    checking.value = true
    try {
      const res = await stampBooth(boothId)
      if (!res.success) return { status: 'already' }

      const newBooths = d.booths.map((b) =>
        b.boothId === boothId ? { ...b, stamped: true, stampedAt: nowStr() } : b,
      )
      const newCollected = newBooths.filter((b) => b.stamped).length
      const justCompleted = newCollected >= d.total
      // 集齐且后端尚未下发兑换码 → 本地生成占位码（真实由后端下发）。
      const code = d.redeemCode || (justCompleted ? genRedeemCode() : undefined)
      data.value = {
        ...d,
        booths: newBooths,
        collected: newCollected,
        redeemCode: code,
        redeemQr: d.redeemQr || (code ? `HICOOL-GIFT-${code}` : undefined),
      }
      return {
        status: 'ok',
        boothName: target.name.zh || boothId,
        justCompleted,
      }
    } catch {
      return { status: 'error' }
    } finally {
      checking.value = false
    }
  }

  return {
    loading,
    loadError,
    checking,
    total,
    collected,
    booths,
    rules,
    allCollected,
    isEmpty,
    ratio,
    redeemed,
    redeemCode,
    redeemQr,
    redeemedAt,
    load,
    stamp,
  }
}
