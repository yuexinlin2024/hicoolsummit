<!--
  HICOOL 2026 · 展商活动管理页（移动，US-062）

  原型基线：E:\AI\summit_html_codex\exhibitor-manage.html（逐区块/控件/状态 1:1 还原）。
  - 顶部品牌渐变标题栏「展商管理」（自 展商频道 / 展商详情 navigateTo 进入 → AppNavBar 默认 showBack）；
  - 区块头：标题「现场活动」+「添加活动」按钮（+ 图标渐变胶囊）→ 展商活动编辑页（US-063，未建则降级提示）；
  - 说明文案：展商可发布现场活动，提交后需主办方审核，通过后按开启/关闭控制前台展示；
  - 活动卡：标题 + 简介(2 行) + 时间(日历图标 + 起止时间) + 底栏（状态徽标 + 编辑/启停/删除）；
    · 状态四态：待审核(pending·warning) / 已开启(open·success) / 已关闭(closed·default) / 审核驳回(rejected·error)；
    · 启停：仅【已通过审核】活动可启停（open↔closed）；待审核/驳回不显示启停按钮；
    · 删除：建议仅【未通过/误建】场景开放（pending/rejected 显示删除；已通过活动不显示删除，须联系主办方）；
    · 编辑：各状态均可编辑（修正信息或修复驳回后重新提交）。

  门控（AC#2）：入口仅对【已登录 + 已绑定展商主体】用户显示（见 useExhibitorManage）。未绑定 → 渲染「仅展商账号可访问」态。
  跳转目标（展商活动编辑 US-063）未建时优雅降级为「敬请期待」轻提示。

  三态：加载骨架 / 接口失败可重试 / 已绑定但无活动空态。

  【有意偏离原型·已决策】原型删除为【一键即删 + Toast】（静态 mock 演示）；本期删除属【不可逆破坏性操作】，
    按全局「破坏性操作须二次确认」与同域管理页（US-078/079 删除确认弹层）口径，补一个删除确认 Modal——
    布局元素 1:1 沿用原型，业务行为（删除前确认）以 PRD/规范为准，同既有「业务行为看 PRD、布局看原型」取舍。
-->
<script setup lang="ts">
import { computed, nextTick, reactive } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useExhibitorManage } from '@/composables/useExhibitorManage'
import { pickText } from '@/utils/lang'
import { navigateToLink } from '@/utils/nav'
import type { ExhibitorActivity, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  activities,
  bound,
  isEmpty,
  load,
  toggleActivity,
  deleteActivity,
  setPreviewBound,
} = useExhibitorManage()

type StatusType = 'default' | 'brand' | 'success' | 'warning' | 'error' | 'info'
type ActStatus = ExhibitorActivity['status']

/** 状态 → 徽标语义色（1:1 原型 status-on=success/绿、status-review=warning/橙、status-off=default/灰；驳回取 error/红）。 */
const STATUS_TYPE: Record<ActStatus, StatusType> = {
  pending: 'warning',
  open: 'success',
  closed: 'default',
  rejected: 'error',
}

function statusLabel(status: ActStatus): string {
  return t(`exhibitorManage.status.${status}`)
}

/** 启停按钮：仅【已通过审核】活动（open/closed）可启停。 */
function canToggle(status: ActStatus): boolean {
  return status === 'open' || status === 'closed'
}

/** 启停按钮文案：已开启→关闭，已关闭→开启（1:1 原型 toggle 文案）。 */
function toggleLabel(status: ActStatus): string {
  return status === 'open' ? t('exhibitorManage.close') : t('exhibitorManage.open')
}

/** 删除按钮：建议仅【未通过/误建】场景开放（待审核/审核驳回）。 */
function canDelete(status: ActStatus): boolean {
  return status === 'pending' || status === 'rejected'
}

/** 时间：完整起止「YYYY-MM-DD HH:mm ~ YYYY-MM-DD HH:mm」（1:1 原型 activity-time）。 */
function timeRange(a: ExhibitorActivity): string {
  return `${a.startTime} ~ ${a.endTime}`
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

/** 添加活动 → 展商活动编辑页（US-063，未建则降级提示）。 */
function goAdd(): void {
  navigateToLink('/pages/exhibitor/exhibitor-activity-edit', t('exhibitorManage.comingSoon'))
}

/** 编辑活动 → 展商活动编辑页（带 id；US-063，未建则降级提示）。 */
function goEdit(id: string): void {
  navigateToLink(
    `/pages/exhibitor/exhibitor-activity-edit?id=${id}`,
    t('exhibitorManage.comingSoon'),
  )
}

/** 启停活动：乐观更新（composable），按结果轻提示。 */
async function onToggle(id: string): Promise<void> {
  const res = await toggleActivity(id)
  if (res === 'open') showToast(t('exhibitorManage.toggledOn'))
  else if (res === 'closed') showToast(t('exhibitorManage.toggledOff'))
  else showToast(t('common.networkError'))
}

// ── 删除确认 Modal（破坏性操作二次确认）──
const deleteModal = reactive<{ show: boolean; id: string }>({ show: false, id: '' })
function askDelete(id: string): void {
  deleteModal.id = id
  deleteModal.show = true
}
async function confirmDelete(): Promise<void> {
  const id = deleteModal.id
  deleteModal.show = false
  if (!id) return
  const ok = await deleteActivity(id)
  showToast(ok ? t('exhibitorManage.deleted') : t('common.networkError'))
}

onLoad((query) => {
  // dev 预览：?preview=1 强制 bound（验证管理分支，同 US-060 ?manage=1 口径，放 HASH 段）。
  if (query?.preview === '1') setPreviewBound(true)
  load()
})
</script>

<template>
  <view class="emg">
    <AppNavBar :title="t('exhibitorManage.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="emg__loading">
      <Skeleton variant="card" :count="3" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('exhibitorManage.loadError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 未绑定展商主体：门控态（不展示活动列表） -->
    <EmptyState
      v-else-if="!bound"
      :text="t('exhibitorManage.gated')"
      :desc="t('exhibitorManage.gatedDesc')"
    />

    <!-- 已绑定：区块头 + 说明 + 列表/空态 -->
    <template v-else>
      <view class="emg__header">
        <text class="emg__header-title">{{ t('exhibitorManage.sectionTitle') }}</text>
        <view
          class="emg__add"
          hover-class="emg__add--press"
          :hover-stay-time="80"
          @tap="goAdd"
        >
          <text class="emg__add-icon"><Icon name="add" :size="8" /></text>
          <text class="emg__add-text">{{ t('exhibitorManage.add') }}</text>
        </view>
      </view>
      <text class="emg__copy">{{ t('exhibitorManage.copy') }}</text>

      <!-- 空态（已绑定但名下无活动） -->
      <EmptyState
        v-if="isEmpty"
        :text="t('exhibitorManage.empty')"
        :action-text="t('exhibitorManage.add')"
        @action="goAdd"
      />

      <!-- 活动列表 -->
      <view v-else class="emg__list">
        <view v-for="act in activities" :key="act.id" class="emg-card">
          <view class="emg-card__body">
            <text class="emg-card__name">{{ pickText(act.title, lang) }}</text>
            <text v-if="act.summary" class="emg-card__desc">{{ pickText(act.summary, lang) }}</text>
            <view class="emg-card__time">
              <text class="emg-card__time-icon"><Icon name="calendar" :size="7" /></text>
              <text class="emg-card__time-text">{{ timeRange(act) }}</text>
            </view>
          </view>
          <view class="emg-card__footer">
            <StatusTag :type="STATUS_TYPE[act.status]" :text="statusLabel(act.status)" />
            <view class="emg-card__spacer" />
            <view
              class="emg-act emg-act--edit"
              hover-class="emg-act--press"
              :hover-stay-time="80"
              @tap="goEdit(act.id)"
            >
              <text class="emg-act__text">{{ t('exhibitorManage.edit') }}</text>
            </view>
            <view
              v-if="canToggle(act.status)"
              class="emg-act"
              :class="act.status === 'open' ? 'emg-act--toggle-on' : 'emg-act--toggle-off'"
              hover-class="emg-act--press"
              :hover-stay-time="80"
              @tap="onToggle(act.id)"
            >
              <text class="emg-act__text">{{ toggleLabel(act.status) }}</text>
            </view>
            <view
              v-if="canDelete(act.status)"
              class="emg-act emg-act--delete"
              hover-class="emg-act--press"
              :hover-stay-time="80"
              @tap="askDelete(act.id)"
            >
              <text class="emg-act__text">{{ t('exhibitorManage.delete') }}</text>
            </view>
          </view>
        </view>
      </view>
    </template>

    <!-- 删除确认（破坏性操作二次确认） -->
    <Modal
      v-model:visible="deleteModal.show"
      :title="t('exhibitorManage.deleteTitle')"
      :content="t('exhibitorManage.deleteConfirm')"
      :confirm-text="t('exhibitorManage.delete')"
      :cancel-text="t('common.cancel')"
      show-cancel
      @confirm="confirmDelete"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.emg {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-5 $page-padding;
  }

  /* 区块头（原型 .section-header） */
  &__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: $space-4 $space-4 $space-2;
  }

  &__header-title {
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
  }

  /* 添加活动按钮（原型 .add-btn，渐变胶囊 + 图标） */
  &__add {
    display: flex;
    align-items: center;
    gap: $space-1;
    height: rpx(56);
    padding: 0 $space-4;
    border-radius: $radius-pill;
    background: $gradient-brand;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.96);
    }
  }

  &__add-icon {
    display: inline-flex;
    color: $color-text-inverse;
  }

  &__add-text {
    @include text($fs-caption, 1, $fw-semibold, $color-text-inverse);
  }

  /* 说明文案（原型 .section-header-copy） */
  &__copy {
    display: block;
    padding: 0 $space-4 $space-2;
    @include text($fs-caption, 1.65, $fw-regular, $color-text-secondary);
  }

  &__list {
    padding: $space-1 $space-4 0;
    display: flex;
    flex-direction: column;
    gap: $space-3;
  }
}

/* ───────── 活动卡片（原型 .activity-card） ───────── */
.emg-card {
  @include card;
  overflow: hidden;

  &__body {
    padding: $space-3 $space-4 0;
  }

  &__name {
    display: block;
    @include text($fs-body, 1.4, $fw-bold, $color-text-title);
    margin-bottom: $space-2;
  }

  &__desc {
    display: block;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
    @include ellipsis-lines(2);
    margin-bottom: $space-2;
  }

  &__time {
    display: flex;
    align-items: center;
    gap: $space-1;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
  }

  &__time-icon {
    display: inline-flex;
    color: $color-text-tertiary;
  }

  &__time-text {
    color: $color-text-tertiary;
  }

  /* 底栏（原型 .activity-footer：状态徽标 + 占位 + 编辑/启停/删除） */
  &__footer {
    display: flex;
    align-items: center;
    gap: $space-2;
    padding: $space-3 $space-4;
  }

  &__spacer {
    flex: 1;
  }
}

/* ───────── 操作按钮（原型 .act-btn，语义色 token 12% 底 + 实色字，不引原型裸值） ───────── */
.emg-act {
  height: rpx(56);
  padding: 0 $space-3;
  border-radius: $radius-sm;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &__text {
    @include text($fs-caption, 1, $fw-semibold);
  }

  /* 编辑（蓝/info） */
  &--edit {
    background: rgba($color-info, 0.1);

    .emg-act__text {
      color: $color-info;
    }
  }

  /* 启停 · 已开启 → 关闭按钮（绿/success） */
  &--toggle-on {
    background: rgba($color-success, 0.1);

    .emg-act__text {
      color: $color-success;
    }
  }

  /* 启停 · 已关闭 → 开启按钮（灰/中性） */
  &--toggle-off {
    background: $color-bg-page;

    .emg-act__text {
      color: $color-text-secondary;
    }
  }

  /* 删除（红/error） */
  &--delete {
    background: rgba($color-error, 0.1);

    .emg-act__text {
      color: $color-error;
    }
  }
}
</style>
