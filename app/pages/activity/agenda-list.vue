<!--
  HICOOL 2026 · 活动议程列表（移动，US-079）

  原型基线：E:\AI\summit_html_codex\agenda-list.html（逐区块/控件/状态/交互/文案 1:1 还原）。
  - 顶部品牌渐变标题栏（非 tab 页，自 活动管理首页 US-076 navigateTo 进入 → AppNavBar 默认 showBack）；
    右侧「新增」(+) 图标 → 新增议程页（经 #right 插槽）。原型右侧另有【更多·三点】装饰图标无功能 →【不渲染】
    （同 US-078「不臆造无功能控件」口径）。
  - 提示文案：「已添加 N 项议程」（原型 .list-hint，N=议程数）。
  - 议程时间轴：左竖线 + 每行 时间列(startTime) + 圆点 + 内容卡。
    内容卡：分类标签(type chip) + 标题 + 副行(关联嘉宾名) + 操作(编辑/删除) + 描述(2 行截断)。
  - 圆点两态（1:1 原型）：常规项 = 实心品牌圆点；末项 = 空心灰圆点（时间轴终点标记）。
  - 删除：底部确认弹层（1:1 原型 confirm('确认删除该议程？')，改为页面内底部弹层，破坏性二次确认；同 US-078）。

  门控（绑定即权限，同 US-076/078）：见 useAgendaList。非负责人 → 渲染「仅活动负责人可访问」态。dev 预览 ?preview=1。
  三态：加载骨架 / 接口失败可重试 / 已授权但无议程空态。

  【有意决策·已记录】
  ① 列表 nav 标题用「活动议程」：原型 .nav-title 文案为「添加议程」，与列表语义 + 原型文档 <title>「活动议程」
     自相矛盾（列表页已另有独立 +新增 按钮）→ 取文档 title「活动议程」（文案冲突时取语义自洽者，业务语义看 PRD）。
  ② 圆点末项空心：原型末项(其他·活动结束)为灰空心圆，余为实心；按【时间轴终点】通用约定取「末项空心」
     （确定性、与原型该数据 1:1，不依赖分类语义猜测）。
  ③ 副行 = 关联嘉宾名（speakerIds 解析）；原型末项「全体嘉宾」为演示自由文案、非嘉宾实体 → 末项无关联嘉宾时副行不渲染。
  ④ 议程恒按 startTime 升序，无拖动排序（区别 US-078 嘉宾，原型本页亦无拖动把手）。
-->
<script setup lang="ts">
import { computed, nextTick, reactive } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useAgendaList } from '@/composables/useAgendaList'
import { pickText } from '@/utils/lang'
import type { Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  agendas,
  categories,
  speakers,
  activityId,
  isManager,
  isEmpty,
  load,
  removeAgenda,
  setPreviewManager,
} = useAgendaList()

/** 时间轴行视图模型（页面侧按当前语言解析分类名 + 关联嘉宾名 + 末项标记，同 detail.vue agendaItems 口径）。 */
const rows = computed(() => {
  const catMap = new Map(categories.value.map((c) => [c.id, c]))
  const spkMap = new Map(speakers.value.map((s) => [s.id, s]))
  const n = agendas.value.length
  return agendas.value.map((a, i) => ({
    id: a.id,
    startTime: a.startTime,
    isLast: i === n - 1,
    category: pickText(catMap.get(a.categoryId)?.name, lang.value),
    title: pickText(a.title, lang.value),
    speakerText: a.speakerIds
      .map((id) => pickText(spkMap.get(id)?.name, lang.value))
      .filter(Boolean)
      .join(' / '),
    desc: pickText(a.description, lang.value),
  }))
})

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
  uni.navigateTo({ url: `/pages/activity/agenda-edit?activityId=${activityId.value}` })
}
function goEdit(id: string): void {
  uni.navigateTo({
    url: `/pages/activity/agenda-edit?id=${id}&activityId=${activityId.value}`,
  })
}

// ── 删除确认（底部弹层 · 破坏性二次确认；同 US-078）──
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
  const ok = await removeAgenda(id)
  showToast(ok ? t('agendaList.deleted') : t('common.networkError'))
}

onLoad((query) => {
  // dev 预览：?preview=1 强制管理分支（同 US-076/078，放 HASH 段）。
  if (query?.preview === '1') setPreviewManager(true)
  load(query?.id)
})
</script>

<template>
  <view class="agl">
    <AppNavBar :title="t('agendaList.navTitle')">
      <template #right>
        <view
          class="agl-add"
          hover-class="agl-add--press"
          :hover-stay-time="80"
          @tap="goAdd"
        >
          <Icon name="add" :size="22" color="#ffffff" />
        </view>
      </template>
    </AppNavBar>

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="agl__loading">
      <Skeleton variant="list" :count="4" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('agendaList.loadError')"
      :retry-text="t('common.retry')"
      @retry="load()"
    />

    <!-- 非活动负责人：门控态 -->
    <EmptyState
      v-else-if="!isManager"
      :text="t('agendaList.gated')"
      :desc="t('agendaList.gatedDesc')"
    />

    <!-- 负责人：提示 + 时间轴/空态 -->
    <template v-else>
      <text class="agl__hint">{{ t('agendaList.hint', { n: agendas.length }) }}</text>

      <!-- 空态（已授权但无议程） -->
      <EmptyState
        v-if="isEmpty"
        :text="t('agendaList.empty')"
        :action-text="t('agendaList.add')"
        @action="goAdd"
      />

      <!-- 议程时间轴 -->
      <view v-else class="agenda-timeline">
        <view v-for="row in rows" :key="row.id" class="agenda-row">
          <text class="agenda-time">{{ row.startTime }}</text>
          <view
            class="agenda-dot"
            :class="row.isLast ? 'agenda-dot--gray' : 'agenda-dot--primary'"
          />
          <view class="agenda-card">
            <view class="agenda-card__top">
              <view class="agenda-card__info">
                <text v-if="row.category" class="agenda-card__type">{{ row.category }}</text>
                <text class="agenda-card__title">{{ row.title }}</text>
                <text v-if="row.speakerText" class="agenda-card__sub">{{ row.speakerText }}</text>
              </view>
              <view class="agenda-card__actions">
                <view
                  class="action-btn"
                  hover-class="action-btn--press"
                  :hover-stay-time="80"
                  @tap="goEdit(row.id)"
                >
                  <Icon name="edit" :size="15" color="#6b7280" />
                </view>
                <view
                  class="action-btn"
                  hover-class="action-btn--press"
                  :hover-stay-time="80"
                  @tap="askDelete(row.id)"
                >
                  <Icon name="close" :size="15" color="#d1d5db" />
                </view>
              </view>
            </view>
            <text v-if="row.desc" class="agenda-card__desc">{{ row.desc }}</text>
          </view>
        </view>
      </view>
    </template>

    <!-- 删除确认底部弹层（破坏性二次确认；无 transition，用 .is-visible CSS 过渡，同 US-078） -->
    <view class="confirm" :class="{ 'is-visible': deleteSheet.show }">
      <view class="confirm__mask" @tap="cancelDelete" />
      <view class="confirm__sheet">
        <text class="confirm__title">{{ t('agendaList.deleteTitle') }}</text>
        <text class="confirm__desc">{{ t('agendaList.deleteDesc') }}</text>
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
            {{ t('agendaList.deleteConfirm') }}
          </view>
        </view>
      </view>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.agl {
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
}

/* 顶栏右侧「新增」按钮（原型 .nav-add） */
.agl-add {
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

/* ───────── 议程时间轴（原型 .agenda-timeline） ───────── */
.agenda-timeline {
  position: relative;
  padding: 0 $space-4;

  /* 时间轴竖线（原型 ::before：left = 16px padding + 36px 时间列宽） */
  &::before {
    content: '';
    position: absolute;
    left: calc(#{$space-4} + #{rpx(36)});
    top: rpx(8);
    bottom: rpx(24);
    width: $border-width;
    background: $color-divider;
  }
}

.agenda-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  margin-bottom: $space-3;
}

/* 时间列（原型 .agenda-time） */
.agenda-time {
  flex-shrink: 0;
  width: rpx(36);
  padding-top: rpx(14);
  @include text($fs-caption, 1.4, $fw-bold, $color-brand-primary);
}

/* 时间点（原型 .agenda-dot；实心品牌 / 空心灰 末点） */
.agenda-dot {
  position: relative;
  z-index: 1;
  flex-shrink: 0;
  width: rpx(14);
  height: rpx(14);
  margin-top: rpx(14);
  border-radius: 50%;

  &--primary {
    background: $color-brand-primary;
  }

  &--gray {
    background: $color-surface;
    border: rpx(2) solid $color-divider;
  }
}

/* 内容卡（原型 .agenda-card） */
.agenda-card {
  flex: 1;
  min-width: 0;
  margin-left: $space-2;
  padding: $space-3 $space-3 $space-3 rpx(14);
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
}

.agenda-card__top {
  display: flex;
  align-items: flex-start;
  gap: $space-2;
  width: 100%;
}

.agenda-card__info {
  flex: 1;
  min-width: 0;
}

/* 分类标签（原型 .agenda-card-type） */
.agenda-card__type {
  display: inline-block;
  margin-bottom: rpx(4);
  padding: rpx(1) $space-2;
  border-radius: rpx(4);
  background: rgba(79, 70, 229, 0.08);
  @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
}

.agenda-card__title {
  display: block;
  margin-bottom: rpx(4);
  @include text($fs-body, 1.4, $fw-semibold, $color-text-title);
}

/* 副行：关联嘉宾名（原型 .agenda-card-sub 灰色） */
.agenda-card__sub {
  display: block;
  @include text($fs-caption, 1.3, $fw-regular, $color-text-tertiary);
}

/* 描述（原型 .agenda-card-desc，2 行截断） */
.agenda-card__desc {
  display: block;
  margin-top: $space-2;
  width: 100%;
  @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
  @include ellipsis-lines(2);
}

/* 操作按钮（原型 .agenda-card-actions / .action-btn） */
.agenda-card__actions {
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

/* ───────── 删除确认底部弹层（同 US-078 .confirm） ───────── */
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
