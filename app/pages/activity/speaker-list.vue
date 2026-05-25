<!--
  HICOOL 2026 · 活动嘉宾列表（移动，US-078）

  原型基线：E:\AI\summit_html_codex\speaker-list.html（逐区块/控件/状态/交互/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「活动嘉宾」（非 tab 页，自 活动管理首页 US-076 navigateTo 进入 → AppNavBar 默认 showBack）；
    右侧「新增」(+) 图标 → 新增嘉宾页（经 #right 插槽）。原型右侧另有【更多·圆点】装饰图标无功能 →【不渲染】（同「不臆造无功能控件」）。
  - 提示文案：「已添加 N 位嘉宾，拖动可排序」(N=嘉宾数)。
  - 嘉宾卡：拖动把手 + 头像(渐变首字母占位 / 上传图) + 姓名 + 「单位 · 职务」 + 操作(编辑/删除)。
  - 删除：底部确认弹层（1:1 原型 .confirm-overlay/.confirm-sheet：标题/说明/取消/确认删除）；破坏性不可逆，二次确认。
  - 拖动排序：拖把手上下拖动即时换位，松手持久化新顺序（reorderSpeakers）。

  门控（绑定即权限，同 US-076/062）：见 useSpeakerList。非负责人 → 渲染「仅活动负责人可访问」态。dev 预览 ?preview=1。
  三态：加载骨架 / 接口失败可重试 / 已授权但无嘉宾空态。

  【拖动跨输入·复用 SlideCaptcha 口径】触摸（@touchstart/move/end）覆盖小程序/移动端/移动 H5；桌面 H5
    uni 不转发 <view> @mousedown，故 H5 用条件编译挂原生 document 鼠标监听补全（mp/App 不打包该块）。
    排序的【规范业务路径】另有「编辑嘉宾页·排序权重」字段（数字越小越靠前，US-078 编辑页），拖动是其交互补充。
  【有意取舍·已决策】原型底部 4 项假底栏【不渲染】（非 tab 页，同登录/详情口径）；删除确认沿用原型【底部弹层】
    形态（区别 US-062 居中 Modal）以贴合本页原型，业务行为(删前确认)以 PRD/规范为准。
-->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useSpeakerList } from '@/composables/useSpeakerList'
import { pickText } from '@/utils/lang'
import type { Lang, LangText, ManagedSpeaker } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  speakers,
  activityId,
  isManager,
  isEmpty,
  load,
  removeSpeaker,
  moveSpeaker,
  commitOrder,
  setPreviewManager,
} = useSpeakerList()

/** 头像渐变（原型 4 组循环；无全局 token → 组件内具名常量，沿用 quickNav 取舍）。 */
const AVATAR_GRADIENTS = [
  'linear-gradient(135deg,#4f46e5,#7c3aed)',
  'linear-gradient(135deg,#7c3aed,#2563eb)',
  'linear-gradient(135deg,#2563eb,#06b6d4)',
  'linear-gradient(135deg,#f59e0b,#ef4444)',
]
function avatarGradient(i: number): string {
  return AVATAR_GRADIENTS[i % AVATAR_GRADIENTS.length]
}
function initial(name: LangText): string {
  const n = pickText(name, lang.value).trim()
  return n ? n.charAt(0).toUpperCase() : '?'
}
/** 「单位 · 职务」副行（1:1 原型 .speaker-org）。 */
function orgLine(s: ManagedSpeaker): string {
  return [pickText(s.company, lang.value), pickText(s.title, lang.value)].filter(Boolean).join(' · ')
}

// ── 轻提示（瞬时反馈，非表单错误）──
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = false
  nextTick(() => {
    toast.show = true
  })
}

// ── 新增 / 编辑跳转（携带 activityId 归属上下文）──
function goAdd(): void {
  uni.navigateTo({ url: `/pages/activity/speaker-edit?activityId=${activityId.value}` })
}
function goEdit(id: string): void {
  uni.navigateTo({
    url: `/pages/activity/speaker-edit?id=${id}&activityId=${activityId.value}`,
  })
}

// ── 删除确认（底部弹层 · 破坏性二次确认）──
const deleteSheet = reactive<{ show: boolean; id: string }>({ show: false, id: '' })
function askDelete(id: string): void {
  deleteSheet.id = id
  deleteSheet.show = true
}
function cancelDelete(): void {
  deleteSheet.show = false
  deleteSheet.id = ''
}
async function confirmDelete(): Promise<void> {
  const id = deleteSheet.id
  deleteSheet.show = false
  deleteSheet.id = ''
  if (!id) return
  const ok = await removeSpeaker(id)
  showToast(ok ? t('speakerList.deleted') : t('common.networkError'))
}

// ─────────────────────────────────────────────────────────────────────────────
// 拖动排序：触摸 + 桌面 H5 鼠标双路径，共用 begin/move/finish 核心（复用 SlideCaptcha 口径）。
// 卡槽位置在拖动期间固定（重排的是数据非槽位）→ 槽顶 Y 实测一次复用；按指针 Y 命中目标槽。
// ─────────────────────────────────────────────────────────────────────────────
/** 当前被拖动项的视图索引（驱动 .is-dragging 抬起态）；-1=未拖动。 */
const dragIndex = ref(-1)
let dragging = false
let snapshot: ManagedSpeaker[] = []
let slotTops: number[] = []
let slotH = 72

/** 从 uni touch 事件安全取出 clientY（避免 any，narrow unknown，同 SlideCaptcha.getClientX）。 */
function getClientY(e: unknown): number | null {
  if (e && typeof e === 'object') {
    const ev = e as {
      touches?: Array<{ clientY?: number }>
      changedTouches?: Array<{ clientY?: number }>
    }
    const point = ev.touches?.[0] ?? ev.changedTouches?.[0]
    if (point && typeof point.clientY === 'number') return point.clientY
  }
  return null
}

/** 实测各嘉宾卡槽顶部 Y 与槽高（px，clientY 同口径）。rpx 大屏会放大，drag 数学须按 px 实测。 */
function measureSlots(): void {
  nextTick(() => {
    uni
      .createSelectorQuery()
      .selectAll('.speaker-card')
      .boundingClientRect((res: UniApp.NodeInfo | UniApp.NodeInfo[]) => {
        const list = Array.isArray(res) ? res : [res]
        const tops = list.map((r) => (typeof r.top === 'number' ? r.top : 0))
        if (!tops.length) return
        slotTops = tops
        if (list.length >= 2) slotH = Math.max(1, tops[1] - tops[0])
        else if (typeof list[0].height === 'number') slotH = list[0].height as number
      })
      .exec()
  })
}

/** 由指针 Y 命中目标槽索引（clamp 到 [0, n-1]）。 */
function indexFromY(y: number): number {
  const n = speakers.value.length
  if (!slotTops.length || n === 0) return dragIndex.value
  for (let k = 0; k < slotTops.length && k < n; k++) {
    if (y < slotTops[k] + slotH) return k
  }
  return n - 1
}

function beginDrag(index: number): void {
  if (index < 0) return
  dragging = true
  dragIndex.value = index
  snapshot = [...speakers.value]
  measureSlots()
}
function moveDrag(y: number): void {
  if (!dragging) return
  const target = indexFromY(y)
  if (target >= 0 && target !== dragIndex.value) {
    moveSpeaker(dragIndex.value, target)
    dragIndex.value = target
  }
}
async function finishDrag(): Promise<void> {
  if (!dragging) return
  dragging = false
  const moved = dragIndex.value
  dragIndex.value = -1
  // 顺序是否变化：与快照逐位比对 id。
  const changed = speakers.value.some((s, i) => s.id !== snapshot[i]?.id)
  if (moved >= 0 && changed) {
    const ok = await commitOrder(snapshot)
    if (!ok) showToast(t('common.networkError'))
  }
  snapshot = []
}

// 触摸路径（小程序 / 移动端 / 移动 H5）。
function onTouchStart(index: number): void {
  beginDrag(index)
}
function onTouchMove(e: unknown): void {
  const y = getClientY(e)
  if (y !== null) moveDrag(y)
}
function onTouchEnd(): void {
  void finishDrag()
}

// 桌面 H5 鼠标拖拽：uni 不转发 <view> @mousedown，挂原生 document 监听（仅 H5 打包）。
// #ifdef H5
function handleIndexFromTarget(target: EventTarget | null): number {
  const el = target as HTMLElement | null
  if (!el || typeof el.closest !== 'function') return -1
  const card = el.closest('.speaker-card') as HTMLElement | null
  if (!card || !card.parentElement) return -1
  const cards = Array.from(card.parentElement.querySelectorAll('.speaker-card'))
  return cards.indexOf(card)
}
function onDocMouseMove(e: MouseEvent): void {
  moveDrag(e.clientY)
}
function onDocMouseUp(): void {
  document.removeEventListener('mousemove', onDocMouseMove)
  document.removeEventListener('mouseup', onDocMouseUp)
  void finishDrag()
}
function onDocMouseDown(e: MouseEvent): void {
  const target = e.target as HTMLElement | null
  if (!target || typeof target.closest !== 'function') return
  if (!target.closest('.drag-handle')) return
  const index = handleIndexFromTarget(target)
  if (index < 0) return
  e.preventDefault()
  beginDrag(index)
  document.addEventListener('mousemove', onDocMouseMove)
  document.addEventListener('mouseup', onDocMouseUp)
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

onLoad((query) => {
  // dev 预览：?preview=1 强制管理分支（同 US-076/062，放 HASH 段）。
  if (query?.preview === '1') setPreviewManager(true)
  load(query?.id)
})
</script>

<template>
  <view class="spk">
    <AppNavBar :title="t('speakerList.navTitle')">
      <template #right>
        <view
          class="spk-add"
          hover-class="spk-add--press"
          :hover-stay-time="80"
          @tap="goAdd"
        >
          <Icon name="add" :size="22" color="#ffffff" />
        </view>
      </template>
    </AppNavBar>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="spk__loading">
      <Skeleton variant="list" :count="4" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('speakerList.loadError')"
      :retry-text="t('common.retry')"
      @retry="load()"
    />

    <!-- 非活动负责人：门控态 -->
    <EmptyState
      v-else-if="!isManager"
      :text="t('speakerList.gated')"
      :desc="t('speakerList.gatedDesc')"
    />

    <!-- 负责人：提示 + 列表/空态 -->
    <template v-else>
      <text class="spk__hint">{{ t('speakerList.hint', { n: speakers.length }) }}</text>

      <!-- 空态（已授权但无嘉宾） -->
      <EmptyState
        v-if="isEmpty"
        :text="t('speakerList.empty')"
        :action-text="t('speakerList.add')"
        @action="goAdd"
      />

      <!-- 嘉宾列表 -->
      <view v-else class="spk__list">
        <view
          v-for="(s, i) in speakers"
          :key="s.id"
          class="speaker-card"
          :class="{ 'is-dragging': dragIndex === i }"
        >
          <!-- 拖动把手（3 条横杠；触摸拖动，桌面 H5 走 document 鼠标监听） -->
          <view
            class="drag-handle"
            @touchstart="onTouchStart(i)"
            @touchmove.stop.prevent="onTouchMove"
            @touchend="onTouchEnd"
            @touchcancel="onTouchEnd"
          >
            <view class="drag-handle__bar" />
            <view class="drag-handle__bar" />
            <view class="drag-handle__bar" />
          </view>

          <!-- 头像：上传图 / 渐变首字母占位 -->
          <view
            class="speaker-avatar"
            :style="s.avatar ? undefined : { background: avatarGradient(i) }"
          >
            <image
              v-if="s.avatar"
              class="speaker-avatar__img"
              :src="s.avatar"
              mode="aspectFill"
              :lazy-load="true"
            />
            <text v-else class="speaker-avatar__initial">{{ initial(s.name) }}</text>
          </view>

          <!-- 信息 -->
          <view class="speaker-info">
            <text class="speaker-name">{{ pickText(s.name, lang) }}</text>
            <text class="speaker-org">{{ orgLine(s) }}</text>
          </view>

          <!-- 操作：编辑 / 删除 -->
          <view class="speaker-actions">
            <view
              class="action-btn"
              hover-class="action-btn--press"
              :hover-stay-time="80"
              @tap="goEdit(s.id)"
            >
              <Icon name="edit" :size="16" color="#6b7280" />
            </view>
            <view
              class="action-btn"
              hover-class="action-btn--press"
              :hover-stay-time="80"
              @tap="askDelete(s.id)"
            >
              <Icon name="close" :size="16" color="#d1d5db" />
            </view>
          </view>
        </view>
      </view>
    </template>

    <!-- 删除确认底部弹层（1:1 原型 .confirm-overlay/.confirm-sheet；无 transition，用 .is-visible CSS 过渡） -->
    <view class="confirm" :class="{ 'is-visible': deleteSheet.show }">
      <view class="confirm__mask" @tap="cancelDelete" />
      <view class="confirm__sheet">
        <text class="confirm__title">{{ t('speakerList.deleteTitle') }}</text>
        <text class="confirm__desc">{{ t('speakerList.deleteDesc') }}</text>
        <view class="confirm__btns">
          <view
            class="confirm__btn confirm__btn--cancel"
            hover-class="confirm__btn--press"
            :hover-stay-time="80"
            @tap="cancelDelete"
          >
            {{ t('common.cancel') }}
          </view>
          <view
            class="confirm__btn confirm__btn--del"
            hover-class="confirm__btn--press"
            :hover-stay-time="80"
            @tap="confirmDelete"
          >
            {{ t('speakerList.deleteConfirm') }}
          </view>
        </view>
      </view>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.spk {
  min-height: 100vh;
  background: $color-surface;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-4 $space-4 0;
  }

  /* 提示（原型 .list-hint） */
  &__hint {
    display: block;
    padding: $space-4 $space-4 $space-2;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  &__list {
    padding: 0 $space-4;
    display: flex;
    flex-direction: column;
    gap: $space-2;
  }
}

/* 顶栏右侧「新增」按钮（原型 .nav-add） */
.spk-add {
  display: flex;
  align-items: center;
  justify-content: center;
  width: $tap-min;
  height: $tap-min;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.6;
  }
}

/* ───────── 嘉宾卡（原型 .speaker-card） ───────── */
.speaker-card {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
  transition: box-shadow $motion-fast $ease-standard, transform $motion-fast $ease-standard,
    opacity $motion-fast $ease-standard;

  /* 拖动中：抬起态（阴影加重 + 轻微放大 + 半透明） */
  &.is-dragging {
    box-shadow: $elev-2;
    transform: scale(1.02);
    opacity: 0.96;
    position: relative;
    z-index: $z-sticky;
  }
}

/* 拖动把手（原型 .drag-handle：3 条 16×2 灰杠） */
.drag-handle {
  display: flex;
  flex-direction: column;
  gap: rpx(3);
  flex-shrink: 0;
  padding: $space-1 rpx(2);

  &__bar {
    width: rpx(16);
    height: rpx(2);
    border-radius: rpx(1);
    background: $color-divider;
  }
}

/* 头像（原型 .speaker-avatar：40 圆形，渐变 + 白色首字母 / 上传图） */
.speaker-avatar {
  position: relative;
  width: rpx(40);
  height: rpx(40);
  border-radius: 50%;
  flex-shrink: 0;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;

  &__img {
    width: 100%;
    height: 100%;
  }

  &__initial {
    @include text($fs-body, 1, $fw-bold, $color-text-inverse);
  }
}

/* 信息（原型 .speaker-info） */
.speaker-info {
  flex: 1;
  min-width: 0;
}

.speaker-name {
  display: block;
  @include text($fs-body, 1.4, $fw-semibold, $color-text-title);
  margin-bottom: rpx(3);
}

.speaker-org {
  display: block;
  @include text($fs-caption, 1.3, $fw-regular, $color-text-secondary);
  @include ellipsis-lines(1);
}

/* 操作按钮（原型 .speaker-actions / .action-btn） */
.speaker-actions {
  display: flex;
  align-items: center;
  gap: $space-3;
  flex-shrink: 0;
}

.action-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: rpx(28);
  height: rpx(28);
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.6;
  }
}

/* ───────── 删除确认底部弹层（原型 .confirm-overlay/.confirm-sheet） ───────── */
.confirm {
  position: fixed;
  inset: 0;
  z-index: $z-modal;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  visibility: hidden;
  pointer-events: none;

  &.is-visible {
    visibility: visible;
    pointer-events: auto;

    .confirm__mask {
      opacity: 1;
    }
    .confirm__sheet {
      transform: translateY(0);
    }
  }

  &__mask {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.45);
    opacity: 0;
    transition: opacity $motion-base $ease-standard;
  }

  &__sheet {
    position: relative;
    width: 100%;
    max-width: $page-max-width;
    padding: $space-5 $space-4;
    padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-5});
    border-radius: rpx(16) rpx(16) 0 0;
    background: $color-surface;
    transform: translateY(100%);
    transition: transform $motion-base $ease-standard;
  }

  &__title {
    display: block;
    text-align: center;
    margin-bottom: $space-2;
    @include text($fs-h3, 1.3, $fw-bold, $color-text-title);
  }

  &__desc {
    display: block;
    text-align: center;
    margin-bottom: $space-5;
    @include text($fs-body, 1.5, $fw-regular, $color-text-secondary);
  }

  &__btns {
    display: flex;
    gap: $space-3;
  }

  &__btn {
    flex: 1;
    height: rpx(46);
    border-radius: $radius-pill;
    display: flex;
    align-items: center;
    justify-content: center;
    @include text($fs-body, 1, $fw-semibold);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.8;
    }

    &--cancel {
      background: $color-bg-page;
      color: $color-text-secondary;
    }

    &--del {
      background: $color-error;
      color: $color-text-inverse;
    }
  }
}
</style>
