<!--
  HICOOL 2026 · 观众邀请页（US-046）

  原型基线：E:\AI\summit_html_codex\audience-invite.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「观众邀请」（非 tab 页，自「我的」navigateTo 进入，保留返回箭头）；
    原型右侧的「i」装饰图标无功能 → 不渲染（沿用「不臆造无功能控件」口径）；
    原型底部 4 项假底栏不渲染（非 tab 页，同登录/详情口径）。
  - 邀请设置卡：页面类型 / 页面语种 / 跳转页面 三个选择行（点开底部 ActionSheet 选择）+ 邀请备注；
  - 生成按钮（首次「生成邀请」→ 已生成「重新生成」）；
  - 生成前空状态（虚线圆 + 文案）；生成后结果区（设置标签 + 二维码 + 邀请链接 + 复制 + 分享/重新生成）。

  业务行为（以 PRD/AC 为准）：
  - 入口仅对【已完成账号关联的内部员工】显示（§在「我的」页 US-071）；本页用 getStaffRelation 作页面级守卫：
    未关联渲染未开放态（dev 预览 ?unlinked=1）。
  - 配置邀请参数：页面类型(英文页/小程序/H5)*、语种(zh/en)*、跳转页面*、邀请备注；
    选项集合见 data/invite.ts（页面类型/语种以 AC + invite 契约为准，非原型字面 APP/中英双语，有意取舍）。
  - 二维码内容 = 邀请链接（QrCode 由 qrContent 派生确定性矩阵，四端稳）。
  - 可查看本人邀请记录列表与状态（未访问/已访问/已注册成功）。
  - 复制走 uni.setClipboardData；分享属端能力/第三方能力，本期 comingSoon Toast 降级（同保利威/导航/分享口径）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useInvite } from '@/composables/useInvite'
import { pickText } from '@/utils/lang'
import {
  DEFAULT_LANG,
  DEFAULT_PAGE_TYPE,
  DEFAULT_TARGET_PAGE,
  LANG_OPTIONS,
  PAGE_TYPE_OPTIONS,
  TARGET_PAGE_OPTIONS,
  langLabel,
  pageTypeLabel,
  targetPageLabel,
} from '@/data/invite'
import type { InviteParams, InvitePageType, InviteResult, InviteStatus, Lang } from '@/types'

/** ActionSheet 选项形状（与 ActionSheet.vue 的 props 对齐，避免从 .vue 导入类型）。 */
interface PickerOption {
  label: string
  value: string | number
}

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, records, linked, recordsEmpty, load, generate } = useInvite()

// 邀请参数（本地表单态；默认与原型选中一致：H5 / 中文 / 报名页面）。
const params = reactive<InviteParams>({
  pageType: DEFAULT_PAGE_TYPE,
  lang: DEFAULT_LANG,
  targetPage: DEFAULT_TARGET_PAGE,
  remark: '',
})

// 生成结果（null = 未生成，展示空状态；非空 = 展示结果区）。
const result = ref<InviteResult | null>(null)
// 生成时的参数快照（结果区标签/链接读快照，避免改设置未重生成时联动变化）。
const generatedParams = ref<InviteParams | null>(null)
const generating = ref(false)

// ── 选择器（ActionSheet）──
type PickerKind = 'pageType' | 'lang' | 'targetPage'
const activePicker = ref<PickerKind | null>(null)

const pickerOptions = computed<PickerOption[]>(() => {
  const src =
    activePicker.value === 'pageType'
      ? PAGE_TYPE_OPTIONS
      : activePicker.value === 'lang'
        ? LANG_OPTIONS
        : activePicker.value === 'targetPage'
          ? TARGET_PAGE_OPTIONS
          : []
  return src.map((o) => ({ label: pickText(o.label, lang.value), value: o.value }))
})

const pickerTitle = computed(() => {
  if (activePicker.value === 'pageType') return t('audienceInvite.pickPageType')
  if (activePicker.value === 'lang') return t('audienceInvite.pickLang')
  if (activePicker.value === 'targetPage') return t('audienceInvite.pickTargetPage')
  return ''
})

function openPicker(kind: PickerKind): void {
  activePicker.value = kind
}

function onPickerVisible(v: boolean): void {
  if (!v) activePicker.value = null
}

function onSelect(opt: PickerOption): void {
  const v = String(opt.value)
  if (activePicker.value === 'pageType') params.pageType = v as InvitePageType
  else if (activePicker.value === 'lang') params.lang = v as Lang
  else if (activePicker.value === 'targetPage') params.targetPage = v
  activePicker.value = null
}

// 当前各行展示值（编辑区，跟随 params 实时变化）。
const pageTypeText = computed(() => pickText(pageTypeLabel(params.pageType), lang.value))
const langText = computed(() => pickText(langLabel(params.lang), lang.value))
const targetPageText = computed(() => pickText(targetPageLabel(params.targetPage), lang.value))

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

// ── 生成 / 复制 / 分享 ──
async function onGenerate(): Promise<void> {
  if (generating.value) return
  generating.value = true
  try {
    const snapshot: InviteParams = { ...params, remark: params.remark?.trim() || undefined }
    const r = await generate(snapshot)
    result.value = r
    generatedParams.value = snapshot
  } catch {
    showToast(t('audienceInvite.generateError'))
  } finally {
    generating.value = false
  }
}

/** 修改设置：回到编辑/空状态（设置项保持不变，位于上方设置卡）。 */
function resetToEdit(): void {
  result.value = null
}

function onCopy(): void {
  const link = result.value?.link
  if (!link) return
  uni.setClipboardData({
    data: link,
    success: () => showToast(t('audienceInvite.copied')),
    fail: () => showToast(t('audienceInvite.copyError')),
  })
}

function onShare(): void {
  showToast(t('audienceInvite.shareComingSoon'))
}

// 结果区标签（读生成时快照）。
const resultPageType = computed(() =>
  generatedParams.value ? pickText(pageTypeLabel(generatedParams.value.pageType), lang.value) : '',
)
const resultLang = computed(() =>
  generatedParams.value ? pickText(langLabel(generatedParams.value.lang), lang.value) : '',
)
const resultTargetPage = computed(() =>
  generatedParams.value
    ? pickText(targetPageLabel(generatedParams.value.targetPage), lang.value)
    : '',
)

// ── 邀请记录 ──
function statusType(status: InviteStatus): 'default' | 'info' | 'success' {
  if (status === 'registered') return 'success'
  if (status === 'visited') return 'info'
  return 'default'
}
function statusText(status: InviteStatus): string {
  const map: Record<InviteStatus, string> = {
    not_visited: t('audienceInvite.statusNotVisited'),
    visited: t('audienceInvite.statusVisited'),
    registered: t('audienceInvite.statusRegistered'),
  }
  return map[status]
}
function recordTags(record: { pageType: InvitePageType; lang: Lang; targetPage: string }): string[] {
  return [
    pickText(pageTypeLabel(record.pageType), lang.value),
    pickText(langLabel(record.lang), lang.value),
    pickText(targetPageLabel(record.targetPage), lang.value),
  ]
}

// dev 预览：?unlinked=1 演示未关联（未开放）态。
const forceUnlinked = ref(false)
onLoad((query) => {
  if (query?.unlinked === '1') forceUnlinked.value = true
  load(forceUnlinked.value)
})
</script>

<template>
  <view class="invite">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；原型「i」装饰图标不渲染） -->
    <AppNavBar :title="t('audienceInvite.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="invite__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('audienceInvite.loadError')"
      :retry-text="t('common.retry')"
      @retry="load(forceUnlinked)"
    />

    <!-- 未关联内部员工：未开放态 -->
    <view v-else-if="!linked" class="invite__notlinked">
      <EmptyState :text="t('audienceInvite.notLinked')" />
    </view>

    <!-- 正常 -->
    <template v-else>
      <!-- 邀请设置 -->
      <text class="section-label">{{ t('audienceInvite.settingsLabel') }}</text>
      <view class="settings-card">
        <view
          class="setting-row"
          hover-class="setting-row--press"
          :hover-stay-time="80"
          @tap="openPicker('pageType')"
        >
          <text class="setting-row__label">{{ t('audienceInvite.rowPageType') }}</text>
          <text class="setting-row__value">{{ pageTypeText }}</text>
          <Icon name="arrowRight" :size="16" color="#d1d5db" />
        </view>
        <view
          class="setting-row"
          hover-class="setting-row--press"
          :hover-stay-time="80"
          @tap="openPicker('lang')"
        >
          <text class="setting-row__label">{{ t('audienceInvite.rowLang') }}</text>
          <text class="setting-row__value">{{ langText }}</text>
          <Icon name="arrowRight" :size="16" color="#d1d5db" />
        </view>
        <view
          class="setting-row"
          hover-class="setting-row--press"
          :hover-stay-time="80"
          @tap="openPicker('targetPage')"
        >
          <text class="setting-row__label">{{ t('audienceInvite.rowTargetPage') }}</text>
          <text class="setting-row__value">{{ targetPageText }}</text>
          <Icon name="arrowRight" :size="16" color="#d1d5db" />
        </view>
        <!-- 邀请备注（AC#3 配置项：原型未含，按 AC + invite 契约 remark? 补为选填行） -->
        <view class="setting-row setting-row--input">
          <text class="setting-row__label">{{ t('audienceInvite.rowRemark') }}</text>
          <input
            v-model="params.remark"
            class="setting-row__input"
            type="text"
            :placeholder="t('audienceInvite.remarkPlaceholder')"
            placeholder-class="setting-row__placeholder"
            :maxlength="50"
          />
        </view>
      </view>

      <!-- 生成按钮 -->
      <view class="generate-wrap">
        <AppButton
          type="primary"
          size="lg"
          block
          gradient
          :loading="generating"
          @click="onGenerate"
        >
          {{ result ? t('audienceInvite.regenerate') : t('audienceInvite.generate') }}
        </AppButton>
      </view>

      <!-- 生成前：空状态 -->
      <view v-if="!result" class="empty-state">
        <view class="empty-state__circle">
          <Icon name="add" :size="24" color="#9ca3af" />
        </view>
        <text class="empty-state__main">{{ t('audienceInvite.emptyMain') }}</text>
        <text class="empty-state__sub">{{ t('audienceInvite.emptySub') }}</text>
      </view>

      <!-- 生成后：结果区 -->
      <view v-else class="result">
        <!-- 当前设置标签 -->
        <view class="result__tags">
          <text class="result__tag">{{ resultPageType }}</text>
          <text class="result__tag">{{ resultLang }}</text>
          <text class="result__tag">{{ resultTargetPage }}</text>
          <text class="result__edit" @tap="resetToEdit">{{
            t('audienceInvite.editSettings')
          }}</text>
        </view>

        <!-- 二维码卡片（二维码内容 = 邀请链接） -->
        <view class="qr-card">
          <view class="qr-card__frame">
            <QrCode :content="result.qrContent" :size="160" />
          </view>
          <text class="qr-card__hint">{{ t('audienceInvite.qrHint') }}</text>
        </view>

        <!-- 邀请链接 -->
        <view class="link-card">
          <view class="link-card__main">
            <text class="link-card__label">{{ t('audienceInvite.linkLabel') }}</text>
            <text class="link-card__url">{{ result.link }}</text>
          </view>
          <view
            class="link-card__copy"
            hover-class="link-card__copy--press"
            :hover-stay-time="80"
            @tap="onCopy"
          >
            <text class="link-card__copy-text">{{ t('audienceInvite.copy') }}</text>
          </view>
        </view>

        <!-- 底部操作 -->
        <view class="result__actions">
          <AppButton type="primary" size="lg" block gradient @click="onShare">
            {{ t('audienceInvite.share') }}
          </AppButton>
          <AppButton type="ghost" size="lg" block @click="onGenerate">
            {{ t('audienceInvite.regenerate') }}
          </AppButton>
        </view>
      </view>

      <!-- 我的邀请记录 -->
      <text class="section-label">{{ t('audienceInvite.recordsLabel') }}</text>
      <view v-if="recordsEmpty" class="records-empty">
        <EmptyState :text="t('audienceInvite.recordsEmpty')" />
      </view>
      <view v-else class="records">
        <view v-for="record in records" :key="record.id" class="record-card">
          <view class="record-card__head">
            <view class="record-card__tags">
              <text v-for="(tag, i) in recordTags(record)" :key="i" class="record-card__tag">{{
                tag
              }}</text>
            </view>
            <StatusTag :type="statusType(record.status)" :text="statusText(record.status)" />
          </view>
          <text v-if="record.remark" class="record-card__remark">{{ record.remark }}</text>
          <view class="record-card__meta">
            <text
              v-if="record.invitedUser"
              class="record-card__meta-item record-card__meta-item--accent"
            >
              {{ t('audienceInvite.recordInvitedUser') }}：{{ record.invitedUser }}
            </text>
            <text v-if="record.succeededAt" class="record-card__meta-item">
              {{ t('audienceInvite.recordSucceededAt') }}：{{ record.succeededAt }}
            </text>
            <text class="record-card__meta-item">
              {{ t('audienceInvite.recordCreatedAt') }}：{{ record.createdAt }}
            </text>
          </view>
        </view>
      </view>
    </template>

    <!-- 选择器 -->
    <ActionSheet
      :visible="activePicker !== null"
      :options="pickerOptions"
      :title="pickerTitle"
      :cancel-text="t('common.cancel')"
      @update:visible="onPickerVisible"
      @select="onSelect"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.invite {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__loading {
    padding: $space-4 rpx(14) 0;
  }

  &__notlinked {
    padding-top: $space-10;
  }
}

/* 分区标签 */
.section-label {
  display: block;
  padding: $space-4 rpx(14) $space-2;
  @include text($fs-caption, $lh-caption, $fw-semibold, $color-text-tertiary);
}

/* 设置卡片 */
.settings-card {
  margin: 0 rpx(14);
  border-radius: $radius-lg;
  background: $color-surface;
  box-shadow: $elev-1;
  overflow: hidden;
}

.setting-row {
  display: flex;
  align-items: center;
  min-height: rpx(52);
  padding: rpx(14) $space-4;

  & + & {
    border-top: $hairline;
  }

  &--press {
    background: $color-bg-subtle;
  }

  &__label {
    flex-shrink: 0;
    @include text($fs-body, 1.4, $fw-regular, $color-text-secondary);
  }

  &__value {
    flex: 1;
    text-align: right;
    margin-right: $space-2;
    @include text($fs-body, 1.4, $fw-medium, $color-brand-primary);
  }

  &__input {
    flex: 1;
    text-align: right;
    @include text($fs-body, 1.4, $fw-regular, $color-text-title);
  }

  &__placeholder {
    color: $color-text-tertiary;
  }
}

/* 生成按钮 */
.generate-wrap {
  margin: $space-5 rpx(14) 0;
}

/* 空状态 */
.empty-state {
  margin: rpx(28) rpx(14) 0;
  padding: rpx(36) $space-5;
  display: flex;
  flex-direction: column;
  align-items: center;

  &__circle {
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(52);
    height: rpx(52);
    border: rpx(2) dashed $color-divider;
    border-radius: $radius-pill;
  }

  &__main {
    margin-top: $space-4;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-tertiary);
  }

  &__sub {
    margin-top: $space-1;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
    opacity: 0.7;
  }
}

/* 结果区 */
.result {
  &__tags {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: $space-2;
    margin: $space-4 rpx(14) 0;
  }

  &__tag {
    padding: rpx(4) $space-3;
    border-radius: $radius-sm;
    background: rgba($color-brand-primary, 0.08);
    @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
  }

  &__edit {
    margin-left: auto;
    @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
  }

  &__actions {
    display: flex;
    gap: $space-3;
    margin: $space-4 rpx(14) 0;
  }
}

/* 二维码卡片 */
.qr-card {
  margin: $space-3 rpx(14) 0;
  padding: $space-6 $space-4;
  border-radius: $radius-lg;
  background: $color-surface;
  box-shadow: $elev-1;
  display: flex;
  flex-direction: column;
  align-items: center;

  &__frame {
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-surface;
  }

  &__hint {
    margin-top: $space-3;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }
}

/* 邀请链接卡片 */
.link-card {
  display: flex;
  align-items: center;
  gap: $space-3;
  margin: $space-3 rpx(14) 0;
  padding: rpx(14) $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__main {
    flex: 1;
    min-width: 0;
  }

  &__label {
    display: block;
    margin-bottom: $space-1;
    @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
  }

  &__url {
    display: block;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-title);
  }

  &__copy {
    flex-shrink: 0;
    padding: $space-2 $space-4;
    border-radius: $radius-sm;
    background: $gradient-brand;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.9;
    }
  }

  &__copy-text {
    @include text($fs-caption, 1, $fw-semibold, $color-text-inverse);
  }
}

/* 邀请记录 */
.records {
  display: flex;
  flex-direction: column;
  gap: $space-3;
  margin: 0 rpx(14);
}

.records-empty {
  padding-top: $space-4;
}

.record-card {
  padding: rpx(14) $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: $space-2;
  }

  &__tags {
    display: flex;
    flex-wrap: wrap;
    gap: $space-2;
  }

  &__tag {
    padding: rpx(2) $space-2;
    border-radius: $radius-sm;
    background: $color-bg-page;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  &__remark {
    display: block;
    margin-top: $space-2;
    @include text($fs-body, 1.5, $fw-regular, $color-text-title);
  }

  &__meta {
    display: flex;
    flex-direction: column;
    gap: $space-1;
    margin-top: $space-2;
  }

  &__meta-item {
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);

    &--accent {
      color: $color-text-secondary;
    }
  }
}
</style>
