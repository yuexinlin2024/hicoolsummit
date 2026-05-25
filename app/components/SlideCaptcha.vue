<!--
  HICOOL 2026 · SlideCaptcha —— 人机滑动验证（US-019）
  注册发码前置的「向右拖动滑块」人机验证：未通过不可发码不可提交。
  受控组件：v-model:visible 控制显隐；拖到末端校验通过 emit('success', token)，失败页面内提示引导重试。
  说明：
   - 第三方滑动验证（§1.6）走 US-013 适配层 + feature flag + Mock 兜底；本组件即「Mock 兜底」前端实现，
     真适配层就绪后页面只换 token 来源，签名不变（success 仍返回 token 字符串）。
   - 拖拽位移用实测 px（rpx 在大屏会放大，必须按 createSelectorQuery 实测宽度算 maxOffset，drag 数学才准）。
   - 触摸（@touchstart/move/end）覆盖小程序 / 移动端 / 移动 H5；桌面 H5 经实测 uni-app 不会把 <view> 的
     @mousedown 转发到 @-handler，故 H5 用条件编译挂原生 document 鼠标监听补全（mp/App 端不打包该块）。
   - 无 <transition>（小程序不支持）：用 .is-visible class 的 opacity/transform 过渡。
  样式只引 token，无裸值。
-->
<template>
  <view class="captcha" :class="{ 'is-visible': visible }">
    <view class="captcha__mask" @tap="onClose" />
    <view class="captcha__panel">
      <view class="captcha__header">
        <text class="captcha__title">{{ title || t('auth.captchaTitle') }}</text>
        <view
          class="captcha__close"
          hover-class="captcha__close--active"
          :hover-stay-time="80"
          @tap="onClose"
        >
          <Icon name="close" :size="20" color="#9ca3af" />
        </view>
      </view>

      <view class="captcha__track" :class="{ 'is-pass': passed }" @touchmove.stop.prevent="onTouchMove" @touchend="onTouchEnd">
        <view class="captcha__fill" :style="{ width: offset + 'px' }" />
        <text class="captcha__tip">{{ passed ? t('auth.captchaSuccess') : t('auth.captchaTip') }}</text>
        <view
          class="captcha__handle"
          :class="{ 'is-pass': passed }"
          :style="{ transform: 'translateX(' + offset + 'px)' }"
          @touchstart.stop.prevent="onTouchStart"
          @touchmove.stop.prevent="onTouchMove"
          @touchend="onTouchEnd"
        >
          <Icon :name="passed ? 'check' : 'arrowRight'" :size="20" :color="passed ? '#ffffff' : '#6b7280'" />
        </view>
      </view>

      <InlineError :message="errorMsg" />
    </view>
  </view>
</template>

<script setup lang="ts">
import { getCurrentInstance, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Icon from './Icon.vue'
import InlineError from './InlineError.vue'

interface Props {
  visible?: boolean
  title?: string
}

const props = withDefaults(defineProps<Props>(), {
  visible: false,
  title: '',
})

const emit = defineEmits<{
  (e: 'update:visible', value: boolean): void
  (e: 'success', token: string): void
}>()

const { t } = useI18n()
const instance = getCurrentInstance()

/** 拖拽到末端的容差（px） */
const PASS_TOLERANCE = 4

const offset = ref(0)
const passed = ref(false)
const errorMsg = ref('')
const maxOffset = ref(0)

let dragging = false
let startX = 0
let startOffset = 0

/** 从 uni touch 事件安全取出 clientX（避免 any，narrow unknown）。 */
function getClientX(e: unknown): number | null {
  if (e && typeof e === 'object') {
    const ev = e as {
      touches?: Array<{ clientX?: number }>
      changedTouches?: Array<{ clientX?: number }>
    }
    const point = ev.touches?.[0] ?? ev.changedTouches?.[0]
    if (point && typeof point.clientX === 'number') return point.clientX
  }
  return null
}

/** 实测轨道/滑块渲染宽度，算出可拖动最大位移（rpx 在大屏放大，必须按 px 实测）。 */
function measure(): void {
  nextTick(() => {
    const proxy = instance?.proxy
    if (!proxy) return
    uni
      .createSelectorQuery()
      .in(proxy)
      .select('.captcha__track')
      .boundingClientRect()
      .select('.captcha__handle')
      .boundingClientRect()
      .exec((res: UniApp.NodeInfo[]) => {
        const track = res?.[0]
        const handle = res?.[1]
        const trackWidth = track && typeof track.width === 'number' ? track.width : 0
        const handleWidth = handle && typeof handle.width === 'number' ? handle.width : 0
        maxOffset.value = Math.max(0, trackWidth - handleWidth)
      })
  })
}

/** 拖拽核心（平台无关）：开始 / 移动 / 结束 —— 触摸与鼠标路径共用。 */
function beginDrag(x: number): void {
  if (passed.value) return
  dragging = true
  startX = x
  startOffset = offset.value
  errorMsg.value = ''
}

function moveDrag(x: number): void {
  if (!dragging || passed.value) return
  const next = startOffset + (x - startX)
  offset.value = Math.min(Math.max(next, 0), maxOffset.value)
}

function finishDrag(): void {
  if (!dragging) return
  dragging = false
  if (maxOffset.value > 0 && offset.value >= maxOffset.value - PASS_TOLERANCE) {
    passed.value = true
    offset.value = maxOffset.value
    emit('success', `captcha-${Date.now()}`)
  } else {
    offset.value = 0
    errorMsg.value = t('auth.captchaFail')
  }
}

/** 触摸路径（小程序 / 移动端 / 移动 H5） */
function onTouchStart(e: unknown): void {
  const x = getClientX(e)
  if (x !== null) beginDrag(x)
}
function onTouchMove(e: unknown): void {
  const x = getClientX(e)
  if (x !== null) moveDrag(x)
}
function onTouchEnd(): void {
  finishDrag()
}

function onClose(): void {
  emit('update:visible', false)
}

watch(
  () => props.visible,
  (v) => {
    if (v) {
      offset.value = 0
      passed.value = false
      errorMsg.value = ''
      dragging = false
      measure()
    }
  },
)

// 桌面 H5 鼠标拖拽：uni-app H5 不转发 <view> 的 @mousedown，改挂原生 document 监听（仅 H5 打包）
// #ifdef H5
function onDocMouseMove(e: MouseEvent): void {
  moveDrag(e.clientX)
}
function onDocMouseUp(): void {
  document.removeEventListener('mousemove', onDocMouseMove)
  document.removeEventListener('mouseup', onDocMouseUp)
  finishDrag()
}
function onDocMouseDown(e: MouseEvent): void {
  if (!props.visible || passed.value) return
  const target = e.target as HTMLElement | null
  if (target && typeof target.closest === 'function' && target.closest('.captcha__handle')) {
    e.preventDefault()
    beginDrag(e.clientX)
    document.addEventListener('mousemove', onDocMouseMove)
    document.addEventListener('mouseup', onDocMouseUp)
  }
}
onMounted(() => {
  document.addEventListener('mousedown', onDocMouseDown)
})
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onDocMouseDown)
  document.removeEventListener('mousemove', onDocMouseMove)
  document.removeEventListener('mouseup', onDocMouseUp)
})
// #endif
</script>

<style lang="scss" scoped>
.captcha {
  position: fixed;
  inset: 0;
  z-index: $z-modal;
  display: flex;
  align-items: center;
  justify-content: center;
  visibility: hidden;
  pointer-events: none;

  &.is-visible {
    visibility: visible;
    pointer-events: auto;

    .captcha__mask {
      opacity: 1;
    }
    .captcha__panel {
      opacity: 1;
      transform: scale(1);
    }
  }

  &__mask {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.45);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  &__panel {
    position: relative;
    width: rpx(320);
    max-width: 86%;
    padding: $space-5;
    border-radius: $radius-lg;
    background: $color-surface;
    box-shadow: $elev-2;
    opacity: 0;
    transform: scale(0.92);
    transition: opacity $motion-base $ease-standard, transform $motion-base $ease-standard;
  }

  &__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: $space-4;
  }

  &__title {
    @include text($fs-h3, $lh-h3, $fw-semibold);
  }

  &__close {
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(28);
    height: rpx(28);
    flex-shrink: 0;
    transition: opacity $motion-fast $ease-standard;

    &--active {
      opacity: 0.6;
    }
  }

  /* 滑动轨道 */
  &__track {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    height: rpx(44);
    border-radius: $radius-sm;
    background: $color-bg-subtle;
    border: $border-width solid $color-divider;
    overflow: hidden;

    &.is-pass {
      border-color: $color-success;
    }
  }

  &__fill {
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    background: $gradient-brand;

    .captcha__track.is-pass & {
      background: $color-success;
    }
  }

  &__tip {
    position: relative;
    @include text($fs-body, 1, $fw-regular, $color-text-tertiary);

    .captcha__track.is-pass & {
      color: $color-text-inverse;
    }
  }

  /* 拖动手柄 */
  &__handle {
    position: absolute;
    left: 0;
    top: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(44);
    height: rpx(44);
    border-radius: $radius-sm;
    background: $color-surface;
    box-shadow: $elev-1;

    &.is-pass {
      background: $color-success;
    }
  }
}
</style>
