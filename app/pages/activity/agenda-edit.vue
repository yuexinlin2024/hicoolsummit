<!--
  HICOOL 2026 · 新增/编辑议程页（移动，US-079）

  原型基线：E:\AI\summit_html_codex\agenda-edit.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏（自 议程列表 navigateTo 进入 → AppNavBar 默认 showBack）；标题随模式切「新增议程 / 编辑议程」。
    原型 .sub-header（取消｜新增议程｜保存）仅有样式【未在 body 渲染】→ 不渲染（同 US-077/078 仅 CSS 未渲染口径）。
  - 基本信息卡：议程标题* / 开始时间* / 结束时间（label 左 + 内联无边框输入 + 逐行发丝线，1:1 原型 .form-card/.form-row）。
  - 议程类型卡：类型 chips 单选（原型 .type-chips）；chip 集合取【议程分类库】getAgendaCategories（业务集合看 PRD「库中单选」，
    布局/交互看原型 chips；同 US-036/077 字典选择不裸用 select）。
  - 关联嘉宾 + 描述卡：关联嘉宾（多选 → Modal 复选列表，数据 getMyActivitySpeakers）/ 议程描述（textarea，maxlength 300 + 字数统计）。
  - 上传 BP（原型 .upload-area 虚线框）：H5 走原生 file 选择（accept PDF/PPT）即时回显文件名；其余端先降级提示（真实上传走 US-100）。
  - 底部固定操作栏：仅一枚「保存」（原型 body 仅渲染 btn-save）。

  业务行为（以 PRD/AC 为准）：
  - 新增：getEditableAgenda 不调用（空表单直渲，类型默认选库首项，同原型首 chip 预选），createAgenda(activityId, input)；
    编辑：getEditableAgenda(id) 回填，updateAgenda(id, input)。
  - 校验（1:1 原型 saveAgenda）：议程标题/开始时间必填；另补防御性「类型必选」「结束须晚于开始（同日 HH:mm 比较）」。
    原型 showToast 校验改为页面内 InlineError + 行底红边 + @input 清错（严禁原生弹窗，同 US-018/036/077/078）；提交结果走轻量 Toast。
  - 单语输入 → 落库 LangText：标题/描述仅单输入框（原型如此），入参用 string，服务端/mock 包装 {zh,en}（同 US-063/077/078）。
  - 保存成功后 setTimeout(navigateBack, 800)（1:1 原型 800ms 后返回列表；agent-browser 直开页无栈→navigateBack 不跳属正常）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import {
  createAgenda,
  getAgendaCategories,
  getEditableAgenda,
  getMyActivitySpeakers,
  updateAgenda,
} from '@/services/activity'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { AgendaCategory, AgendaEditInput, Lang, ManagedSpeaker } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const mode = ref<'new' | 'edit'>('new')
const editId = ref('')
const activityId = ref('')
const loading = ref(true)
const loadError = ref(false)
const submitting = ref(false)

const DESC_MAX = 300

// 议程分类库 + 当前活动嘉宾（编辑/新增均加载）。
const categories = ref<AgendaCategory[]>([])
const speakers = ref<ManagedSpeaker[]>([])

/** 表单字段（单语输入，提交时由服务端/mock 包装多语言）。bpName 仅用于上传区展示。 */
const form = reactive({
  title: '',
  startClock: '',
  endClock: '',
  categoryId: '',
  desc: '',
  bpUrl: '',
  bpName: '',
})
const speakerIds = ref<string[]>([])

// 字段内联错误（必填 + 防御性）。
const errors = reactive({ title: '', start: '', end: '', category: '' })

const navTitle = computed(() =>
  mode.value === 'edit' ? t('agendaEdit.navTitleEdit') : t('agendaEdit.navTitleNew'),
)
const descCount = computed(() => form.desc.length)

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

/** BP 文件名（编辑回填时从 URL 推断）。 */
function basename(url: string): string {
  const parts = url.split('/')
  return parts[parts.length - 1] || url
}

/** 加载：议程分类库 + 当前活动嘉宾（一次 Promise.all）；编辑模式再回填议程。 */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    const [cats, spks] = await Promise.all([
      getAgendaCategories(),
      getMyActivitySpeakers(activityId.value || undefined),
    ])
    categories.value = cats
    speakers.value = spks
    if (mode.value === 'edit') {
      const a = await getEditableAgenda(editId.value)
      form.title = a.title.zh || ''
      form.startClock = a.startTime || ''
      form.endClock = a.endTime || ''
      form.categoryId = a.categoryId
      form.desc = a.description?.zh || ''
      form.bpUrl = a.bpUrl || ''
      form.bpName = a.bpUrl ? basename(a.bpUrl) : ''
      speakerIds.value = [...a.speakerIds]
    } else if (cats.length) {
      // 新增：默认选库首项（1:1 原型首 chip 预选）。
      form.categoryId = cats[0].id
    }
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

// ── 议程类型单选（chips，集合来自分类库）──
function selectCategory(id: string): void {
  form.categoryId = id
  errors.category = ''
}

// ── 关联嘉宾多选（Modal + 复选列表，同 US-077 负责人）──
const speakerPickerVisible = ref(false)
const draftSpeakerIds = ref<string[]>([])
const selectedSpeakerNames = computed(() =>
  speakers.value
    .filter((s) => speakerIds.value.includes(s.id))
    .map((s) => pickText(s.name, lang.value))
    .join('、'),
)
function speakerSub(s: ManagedSpeaker): string {
  return [pickText(s.company, lang.value), pickText(s.title, lang.value)].filter(Boolean).join(' · ')
}
function openSpeakerPicker(): void {
  draftSpeakerIds.value = [...speakerIds.value]
  speakerPickerVisible.value = true
}
function toggleDraftSpeaker(id: string): void {
  draftSpeakerIds.value = draftSpeakerIds.value.includes(id)
    ? draftSpeakerIds.value.filter((x) => x !== id)
    : [...draftSpeakerIds.value, id]
}
function confirmSpeakers(): void {
  speakerIds.value = [...draftSpeakerIds.value]
  speakerPickerVisible.value = false // Modal confirm 不自动关，手动关闭
}

// ── 起止时间 picker（time，存 'HH:mm'）──
function onStartClock(e: { detail: { value: string } }): void {
  form.startClock = e.detail.value
  if (form.startClock) errors.start = ''
}
function onEndClock(e: { detail: { value: string } }): void {
  form.endClock = e.detail.value
  errors.end = ''
}
function onTitleInput(): void {
  if (form.title.trim()) errors.title = ''
}

// ── 上传 BP（H5 原生 file 选择；其余端降级提示，真实上传走 US-100）──
function onUploadBp(): void {
  // #ifdef H5
  chooseBpFileH5()
  // #endif
  // #ifndef H5
  showToast(t('agendaEdit.uploadComingSoon'))
  // #endif
}
function removeBp(): void {
  form.bpUrl = ''
  form.bpName = ''
}

// #ifdef H5
function chooseBpFileH5(): void {
  const input = document.createElement('input')
  input.type = 'file'
  input.accept = '.pdf,.ppt,.pptx'
  input.onchange = () => {
    const file = input.files && input.files[0]
    if (file) {
      form.bpName = file.name
      form.bpUrl = URL.createObjectURL(file)
    }
  }
  input.click()
}
// #endif

/** 校验：标题/开始时间必填（1:1 原型）+ 防御性 类型必选 / 结束晚于开始。 */
function validate(): boolean {
  errors.title = form.title.trim() ? '' : t('agendaEdit.titleRequired')
  errors.start = form.startClock ? '' : t('agendaEdit.startRequired')
  errors.category = form.categoryId ? '' : t('agendaEdit.categoryRequired')
  errors.end = ''
  if (form.startClock && form.endClock && form.endClock < form.startClock) {
    errors.end = t('agendaEdit.endBeforeStart')
  }
  return !errors.title && !errors.start && !errors.category && !errors.end
}

/** 提交：校验 → 新增/编辑 → 成功提示后返回列表。 */
async function onSubmit(): Promise<void> {
  if (submitting.value || loading.value) return
  if (!validate()) return
  submitting.value = true
  try {
    const input: AgendaEditInput = {
      categoryId: form.categoryId,
      title: form.title.trim(),
      startTime: form.startClock,
      endTime: form.endClock || undefined,
      speakerIds: [...speakerIds.value],
      description: form.desc.trim() || undefined,
      bpUrl: form.bpUrl || undefined,
    }
    if (mode.value === 'edit') {
      await updateAgenda(editId.value, input)
    } else {
      await createAgenda(activityId.value, input)
    }
    showToast(t('agendaEdit.saved'))
    setTimeout(goBack, 800)
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

/** 返回议程列表（navigateBack 兜底 redirectTo）。 */
function goBack(): void {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/activity/agenda-list' }),
  })
}

onLoad((query) => {
  if (query?.activityId) activityId.value = query.activityId
  if (query?.id) {
    mode.value = 'edit'
    editId.value = query.id
  }
  load()
})
</script>

<template>
  <view class="age">
    <AppNavBar :title="navTitle" />

    <!-- 编辑回填加载骨架 -->
    <view v-if="loading" class="age__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="4" />
    </view>

    <!-- 编辑回填失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('agendaEdit.loadError')"
      :retry-text="t('common.retry')"
      @retry="load()"
    />

    <template v-else>
      <!-- 基本信息卡 -->
      <view class="form-card">
        <view class="form-row" :class="{ 'is-error': errors.title }">
          <text class="form-label">{{ t('agendaEdit.title') }}<text class="form-label__req">*</text></text>
          <view class="form-row__main">
            <input
              v-model="form.title"
              class="form-input"
              type="text"
              :maxlength="60"
              :placeholder="t('agendaEdit.titlePlaceholder')"
              placeholder-class="form-input__ph"
              @input="onTitleInput"
            />
            <InlineError :message="errors.title" />
          </view>
        </view>

        <view class="form-row" :class="{ 'is-error': errors.start }">
          <text class="form-label">{{ t('agendaEdit.startTime') }}<text class="form-label__req">*</text></text>
          <view class="form-row__main">
            <picker mode="time" :value="form.startClock" @change="onStartClock">
              <view class="time-picker">
                <text :class="form.startClock ? 'time-picker__value' : 'time-picker__ph'">{{
                  form.startClock || t('agendaEdit.timePlaceholder')
                }}</text>
                <Icon name="clock" :size="14" color="#9ca3af" />
              </view>
            </picker>
            <InlineError :message="errors.start" />
          </view>
        </view>

        <view class="form-row" :class="{ 'is-error': errors.end }">
          <text class="form-label">{{ t('agendaEdit.endTime') }}</text>
          <view class="form-row__main">
            <picker mode="time" :value="form.endClock" @change="onEndClock">
              <view class="time-picker">
                <text :class="form.endClock ? 'time-picker__value' : 'time-picker__ph'">{{
                  form.endClock || t('agendaEdit.timePlaceholder')
                }}</text>
                <Icon name="clock" :size="14" color="#9ca3af" />
              </view>
            </picker>
            <InlineError :message="errors.end" />
          </view>
        </view>
      </view>

      <!-- 议程类型卡（chips 单选，集合来自分类库） -->
      <view class="form-card">
        <view class="form-row form-row--top" :class="{ 'is-error': errors.category }">
          <text class="form-label">{{ t('agendaEdit.category') }}<text class="form-label__req">*</text></text>
          <view class="form-row__main">
            <view class="type-chips">
              <view
                v-for="c in categories"
                :key="c.id"
                class="type-chip"
                :class="{ 'type-chip--selected': form.categoryId === c.id }"
                hover-class="type-chip--press"
                :hover-stay-time="80"
                @tap="selectCategory(c.id)"
              >
                {{ pickText(c.name, lang) }}
              </view>
            </view>
            <InlineError :message="errors.category" />
          </view>
        </view>
      </view>

      <!-- 关联嘉宾 + 描述卡 -->
      <view class="form-card">
        <view class="form-row form-row--top">
          <text class="form-label">{{ t('agendaEdit.speakers') }}</text>
          <view
            class="spk-select"
            hover-class="spk-select--press"
            :hover-stay-time="80"
            @tap="openSpeakerPicker"
          >
            <text :class="speakerIds.length ? 'spk-select__value' : 'spk-select__ph'">{{
              selectedSpeakerNames || t('agendaEdit.speakersPlaceholder')
            }}</text>
            <Icon name="arrowDown" :size="14" color="#6b7280" />
          </view>
        </view>

        <view class="form-row form-row--top">
          <text class="form-label">{{ t('agendaEdit.desc') }}</text>
          <textarea
            v-model="form.desc"
            class="form-textarea"
            :maxlength="DESC_MAX"
            :placeholder="t('agendaEdit.descPlaceholder')"
            placeholder-class="form-input__ph"
          />
          <text class="char-count">{{ descCount }}/{{ DESC_MAX }}</text>
        </view>
      </view>

      <!-- 上传 BP（原型 .upload-area 虚线框） -->
      <view
        class="upload-area"
        hover-class="upload-area--press"
        :hover-stay-time="80"
        @tap="onUploadBp"
      >
        <template v-if="form.bpName">
          <view class="upload-icon"><Icon name="fileText" :size="20" color="#6b7280" /></view>
          <text class="upload-title">{{ form.bpName }}</text>
          <view class="upload-actions">
            <text class="upload-replace">{{ t('agendaEdit.uploadReplace') }}</text>
            <text
              class="upload-remove"
              hover-class="upload-remove--press"
              :hover-stay-time="80"
              @tap.stop="removeBp"
            >
              <Icon name="close" :size="14" color="#9ca3af" />
            </text>
          </view>
        </template>
        <template v-else>
          <view class="upload-icon"><Icon name="upload" :size="20" color="#6b7280" /></view>
          <text class="upload-title">{{ t('agendaEdit.uploadTitle') }}</text>
          <text class="upload-hint">{{ t('agendaEdit.uploadHint') }}</text>
        </template>
      </view>
    </template>

    <!-- 底部固定操作栏：仅「保存」（原型 body 仅渲染 btn-save） -->
    <view class="age-bar">
      <AppButton
        type="primary"
        size="lg"
        block
        gradient
        :loading="submitting"
        :disabled="loading || loadError"
        @click="onSubmit"
      >
        {{ t('agendaEdit.save') }}
      </AppButton>
    </view>

    <!-- 关联嘉宾多选（Modal + 复选列表） -->
    <Modal
      v-model:visible="speakerPickerVisible"
      :title="t('agendaEdit.speakersPickTitle')"
      :confirm-text="t('agendaEdit.speakersConfirm')"
      :cancel-text="t('agendaEdit.speakersCancel')"
      show-cancel
      @confirm="confirmSpeakers"
    >
      <view v-if="!speakers.length" class="spk-empty">{{ t('agendaEdit.speakersEmpty') }}</view>
      <scroll-view v-else class="spk-list" scroll-y>
        <view
          v-for="s in speakers"
          :key="s.id"
          class="spk-item"
          hover-class="spk-item--press"
          :hover-stay-time="80"
          @tap="toggleDraftSpeaker(s.id)"
        >
          <view class="spk-item__info">
            <text class="spk-item__name">{{ pickText(s.name, lang) }}</text>
            <text v-if="speakerSub(s)" class="spk-item__sub">{{ speakerSub(s) }}</text>
          </view>
          <view class="spk-item__check" :class="{ 'is-on': draftSpeakerIds.includes(s.id) }">
            <Icon v-if="draftSpeakerIds.includes(s.id)" name="check" :size="8" color="#ffffff" />
          </view>
        </view>
      </scroll-view>
    </Modal>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.age {
  min-height: 100vh;
  background: $color-bg-page;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-4 $space-4 0;
  }
}

/* ───────── 表单卡片（原型 .form-card / .form-row：label 左 + 内联无边框输入 + 逐行发丝线） ───────── */
.form-card {
  margin: $space-3 $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  overflow: hidden;
}

.form-row {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-4;
  border-bottom: $hairline;
  transition: border-color $motion-fast $ease-standard;

  &:last-child {
    border-bottom: none;
  }

  /* 多行/chips/textarea 行：label 与内容顶对齐 */
  &--top {
    align-items: flex-start;
  }

  /* 错误：行底发丝线转红（borderless 内联输入的「红边」表达，同 InlineError 双指示） */
  &.is-error {
    border-bottom-color: $color-error;
  }

  /* 含错误信息/多行内容的字段：内容与 InlineError 竖排 */
  &__main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: rpx(4);
  }
}

.form-label {
  flex-shrink: 0;
  min-width: rpx(68);
  padding-top: rpx(2);
  @include text($fs-body, 1.5, $fw-medium, $color-text-title);

  &__req {
    margin-left: rpx(2);
    color: $color-error;
  }
}

.form-input {
  flex: 1;
  width: 100%;
  border: none;
  background: none;
  padding: 0;
  @include text($fs-body, 1.5, $fw-regular, $color-text-title);

  &__ph {
    color: $color-text-tertiary;
  }
}

.form-textarea {
  flex: 1;
  width: 100%;
  min-height: rpx(80);
  border: none;
  background: none;
  padding: 0;
  @include text($fs-body, 1.6, $fw-regular, $color-text-title);
}

.char-count {
  align-self: flex-end;
  flex-shrink: 0;
  @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
}

/* 时间 picker 值（内联无边框，1:1 原型 input[type=time]） */
.time-picker {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-2;

  &__value {
    @include text($fs-body, 1.5, $fw-regular, $color-text-title);
  }

  &__ph {
    @include text($fs-body, 1.5, $fw-regular, $color-text-tertiary);
  }
}

/* ───────── 议程类型 chips（原型 .type-chips / .type-chip） ───────── */
.type-chips {
  display: flex;
  flex-wrap: wrap;
  gap: $space-2;
}

.type-chip {
  display: flex;
  align-items: center;
  height: rpx(30);
  padding: 0 rpx(14);
  border-radius: $radius-pill;
  border: $border-width solid $color-divider;
  background: $color-bg-page;
  @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
  transition: background $motion-fast $ease-standard, color $motion-fast $ease-standard,
    border-color $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &--selected {
    background: $color-brand-primary;
    border-color: $color-brand-primary;
    color: $color-text-inverse;
    font-weight: $fw-semibold;
  }
}

/* ───────── 关联嘉宾选择框（原型 .form-select + .select-arrow） ───────── */
.spk-select {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-2;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &__value {
    flex: 1;
    @include text($fs-body, 1.5, $fw-regular, $color-text-title);
  }

  &__ph {
    flex: 1;
    @include text($fs-body, 1.5, $fw-regular, $color-text-tertiary);
  }
}

/* ───────── 上传 BP（原型 .upload-area 虚线框） ───────── */
.upload-area {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: $space-2;
  margin: 0 $space-4;
  padding: $space-6 $space-4;
  border: rpx(2) dashed $color-divider;
  border-radius: $radius-md;
  background: $color-surface;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.8;
  }
}

.upload-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: rpx(40);
  height: rpx(40);
  border-radius: 50%;
  background: $color-bg-page;
}

.upload-title {
  @include text($fs-body, 1.4, $fw-medium, $color-text-title);
  text-align: center;
}

.upload-hint {
  @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
}

.upload-actions {
  display: flex;
  align-items: center;
  gap: $space-3;
}

.upload-replace {
  @include text($fs-caption, 1.4, $fw-regular, $color-brand-primary);
}

.upload-remove {
  display: flex;
  align-items: center;
  justify-content: center;
  width: rpx(24);
  height: rpx(24);
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.6;
  }
}

/* ───────── 关联嘉宾多选列表（Modal 内，同 US-077 owner-list） ───────── */
.spk-empty {
  padding: $space-5 0;
  text-align: center;
  @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
}

.spk-list {
  max-height: rpx(420);
}

.spk-item {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 0;
  transition: opacity $motion-fast $ease-standard;

  & + & {
    border-top: $hairline;
  }

  &--press {
    opacity: 0.7;
  }

  &__info {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: rpx(2);
  }

  &__name {
    @include text($fs-body, 1.3, $fw-medium, $color-text-title);
  }

  &__sub {
    @include text($fs-caption, 1.3, $fw-regular, $color-text-secondary);
  }

  &__check {
    flex-shrink: 0;
    width: rpx(36);
    height: rpx(36);
    border-radius: 50%;
    border: $border-width solid $color-divider;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background $motion-fast $ease-standard, border-color $motion-fast $ease-standard;

    &.is-on {
      background: $color-brand-primary;
      border-color: $color-brand-primary;
    }
  }
}

/* ───────── 底部固定操作栏（原型 .bottom-bar：仅保存） ───────── */
.age-bar {
  position: fixed;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: $z-sticky;
  width: 100%;
  max-width: $page-max-width;
  padding: $space-3 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-3});
  background: $color-surface;
  border-top: $hairline;
  box-sizing: border-box;
}
</style>
