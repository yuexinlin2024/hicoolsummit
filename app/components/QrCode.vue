<!--
  HICOOL 2026 · QrCode —— 二维码视觉矩阵（US-041）
  以【确定性矩阵】渲染二维码外观（3 角定位图案 + 由内容派生的伪随机模块），四端均稳：
  纯 <view> 网格、无 <svg>（微信小程序不支持）、无第三方依赖、无 canvas。
  说明：真实可扫码 QR 生成属端能力 / 第三方能力（与 保存图片 / 扫码 同口径），后续经 US-013 适配层接入；
        本组件提供视觉表达——同一 content 渲染稳定一致、不同 content 各异，编码内容由 content 决定。
  用法：<QrCode :content="ticket.qrContent" :size="150" />
-->
<template>
  <view class="qrcode" :style="frameStyle">
    <view v-for="(row, r) in matrix" :key="r" class="qrcode__row">
      <view
        v-for="(on, c) in row"
        :key="c"
        class="qrcode__cell"
        :style="{ background: on ? dark : light }"
      />
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  /** 二维码编码内容（票号 / 邀请链接等）；同内容渲染稳定一致。 */
  content: string
  /** 边长（px，@375 基准，内部转 rpx）。 */
  size?: number
  /** 模块色 / 底色。 */
  dark?: string
  light?: string
}

const props = withDefaults(defineProps<Props>(), {
  size: 150,
  dark: '#111827',
  light: 'transparent',
})

/** 模块数（含 3 角定位图案）。 */
const N = 25

const frameStyle = computed(() => {
  const px = `${props.size * 2}rpx`
  return { width: px, height: px }
})

/** FNV-1a 风格哈希 → 32 位无符号整数种子（确定性、四端一致）。 */
function hashSeed(str: string): number {
  let h = 2166136261
  for (let i = 0; i < str.length; i++) {
    h ^= str.charCodeAt(i)
    h = (h + ((h << 1) + (h << 4) + (h << 7) + (h << 8) + (h << 24))) >>> 0
  }
  return h >>> 0 || 1
}

/** 确定性 LCG（无第三方依赖）；返回 [0,1) 伪随机。 */
function makeRng(seed: number): () => number {
  let s = seed
  return () => {
    s = (s * 1103515245 + 12345) & 0x7fffffff
    return s / 0x7fffffff
  }
}

/** 在 (top,left) 处写入 7×7 定位图案（外环 + 3×3 内芯）。 */
function stampFinder(grid: boolean[][], top: number, left: number): void {
  for (let r = 0; r < 7; r++) {
    for (let c = 0; c < 7; c++) {
      const edge = r === 0 || r === 6 || c === 0 || c === 6
      const core = r >= 2 && r <= 4 && c >= 2 && c <= 4
      grid[top + r][left + c] = edge || core
    }
  }
}

/** 定位图案 8×8 保留区（含 1 模块分隔）：随机填充时跳过，避免破坏识别区视觉。 */
function isReserved(r: number, c: number): boolean {
  const inBox = (t: number, l: number): boolean => r >= t && r < t + 8 && c >= l && c < l + 8
  return inBox(0, 0) || inBox(0, N - 8) || inBox(N - 8, 0)
}

const matrix = computed<boolean[][]>(() => {
  const grid: boolean[][] = Array.from({ length: N }, () =>
    Array.from({ length: N }, () => false),
  )
  const rng = makeRng(hashSeed(props.content || 'HICOOL'))
  for (let r = 0; r < N; r++) {
    for (let c = 0; c < N; c++) {
      if (isReserved(r, c)) continue
      grid[r][c] = rng() > 0.52
    }
  }
  stampFinder(grid, 0, 0)
  stampFinder(grid, 0, N - 7)
  stampFinder(grid, N - 7, 0)
  return grid
})
</script>

<style lang="scss" scoped>
.qrcode {
  display: flex;
  flex-direction: column;

  &__row {
    display: flex;
    flex: 1;
  }

  &__cell {
    flex: 1;
  }
}
</style>
