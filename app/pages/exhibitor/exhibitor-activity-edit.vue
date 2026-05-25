<!--
  HICOOL 2026 · 展商活动编辑页（移动，US-063）

  原型基线：E:\AI\summit_html_codex\exhibitor-activity-edit.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏：新增「添加现场活动」/ 编辑（?id=）「编辑现场活动」（AppNavBar 默认 showBack，
    内置 navigateBack 兜底；原型右侧 nav-placeholder 无功能，不渲染装饰图标）；
  - 说明文案（page-copy）：展商可发布本展位相关现场活动，提交后需主办方审核，通过后按开启/关闭控制前台展示；
  - 表单卡片（form-card，逐项 16px 间距）：
    · 活动头图（选填）：点击上传头图（uni.chooseImage 端适配，选后本地预览）；
    · 活动名称*：单行输入，maxlength 30；
    · 活动介绍（选填）：多行输入，maxlength 200；
    · 现场图片（选填）：3 格九宫格——首格上传触发，后两格预览槽（现场图 1 / 现场图 2，最多 2 张）；
    · 开始时间*、结束时间*：date + time 双 picker（uni 跨端，存 'YYYY-MM-DD HH:mm'）；
    · 立即开启活动：自定义开关（默认开启，1:1 原型 .switch.on）；
  - 提示条（audit-tip，橙色）：提交后需主办方审核，通过后前台展示仅由开启/关闭状态控制，不涉及报名；
  - 底部固定操作栏：取消（navigateBack）+ 提交审核（新增）/保存修改（编辑）。

  业务行为（以 PRD/AC 为准）：
  - AC#1：独立新增/编辑页（非浮层）；编辑模式经 ?id= 加载活动回填（getMyExhibitorActivity）。
  - AC#2：可填标题/简介/起止时间/头图 + 上传现场图片；提交进主办方审核（create/update 后 status=pending）。
  - AC#3：提交后归属当前展商主体不可转移——入参不含 exhibitorId，归属由服务端按登录态绑定（mock 落 ex_self）。

  【有意取舍·已决策】
  ① 表单校验一律【页面内 InlineError 提示】，禁用原生弹窗（原型 submitActivity 用 showToast 校验改为内联，
     与 US-018/036 表单页一致）；提交结果（成功/网络错误）才走轻量 Toast（瞬时反馈，非表单错误）。
     原型仅校验「名称 + 起止时间存在」，本页另补防御性「结束须晚于开始」（业务规则看 PRD/规范，二者都填时才校验）。
  ② 地点（location）非表单字段——原型编辑页无 location 输入，归属展位派生（mock 按 ex_self 展位回填）。
  ③ 单语输入 → 落库 LangText：表单仅单个名称/介绍输入框（原型如此），入参用 string，服务端/ mock 包装 {zh,en} 同值，
     后续多语言由 admin 翻译（同既有「业务集合看 PRD、布局交互看原型」取舍）。
  ④ 编辑页不重复门控：入口（展商频道→展商管理）已按「绑定即权限」门控（US-060/062），且真后端按归属校验；
     本页 1:1 沿用原型（原型编辑页无门控），仅做加载错误态兜底。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import {
  createMyExhibitorActivity,
  getMyExhibitorActivity,
  updateMyExhibitorActivity,
} from '@/services/exhibitor'
import { ApiError } from '@/utils/request'
import type { ExhibitorActivityInput } from '@/types'

const { t } = useI18n()

/** 模式：new（新增）/ edit（编辑，带 id）。 */
const mode = ref<'new' | 'edit'>('new')
const editId = ref('')

const loading = ref(false) // 仅编辑模式拉取回填时为 true
const loadError = ref(false)
const submitting = ref(false)

/** 表单字段（datetime 拆 date + clock 两 picker，便于跨端）。 */
const form = reactive({
  name: '',
  desc: '',
  cover: '',
  startDate: '',
  startClock: '',
  endDate: '',
  endClock: '',
  enabled: true, // 立即开启活动（原型默认开启）
})
const galleryImages = ref<string[]>([]) // 最多 2 张现场图片

// 字段内联错误（仅必填项：名称 / 开始 / 结束）。
const errors = reactive({ name: '', start: '', end: '' })

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

const navTitle = computed(() =>
  mode.value === 'edit'
    ? t('exhibitorActivityEdit.navTitleEdit')
    : t('exhibitorActivityEdit.navTitleNew'),
)
const submitText = computed(() =>
  mode.value === 'edit'
    ? t('exhibitorActivityEdit.submitEdit')
    : t('exhibitorActivityEdit.submitNew'),
)

/** 起止时间合成 'YYYY-MM-DD HH:mm'（date 与 clock 均有值才成立）。 */
const startDateTime = computed(() =>
  form.startDate && form.startClock ? `${form.startDate} ${form.startClock}` : '',
)
const endDateTime = computed(() =>
  form.endDate && form.endClock ? `${form.endDate} ${form.endClock}` : '',
)

/** 编辑回填：按 id 加载活动，拆解起止时间，回填表单。 */
async function load(id: string): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    const a = await getMyExhibitorActivity(id)
    form.name = a.title.zh || ''
    form.desc = a.summary?.zh || ''
    form.cover = a.cover || ''
    galleryImages.value = (a.images ?? []).slice(0, 2)
    const [sd, sc] = a.startTime.split(' ')
    const [ed, ec] = a.endTime.split(' ')
    form.startDate = sd || ''
    form.startClock = sc || ''
    form.endDate = ed || ''
    form.endClock = ec || ''
    // 「立即开启活动」回填：当前已在前台展示（open）→ 开；其余（待审核/已关闭/驳回）→ 关。
    form.enabled = a.status === 'open'
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

// ── 图片上传（uni.chooseImage 端适配；真实上传走 US-100，此处先回填临时路径）──
function onChooseCover(): void {
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: (res) => {
      const paths = (res.tempFilePaths as string[]) || []
      if (paths.length) form.cover = paths[0]
    },
    fail: () => {
      /* 用户取消不提示 */
    },
  })
}
function onChooseGallery(): void {
  const remaining = Math.max(1, 2 - galleryImages.value.length)
  uni.chooseImage({
    count: remaining,
    sizeType: ['compressed'],
    success: (res) => {
      const paths = (res.tempFilePaths as string[]) || []
      // 新选的置前（1:1 原型 unshift），最多保留 2 张。
      galleryImages.value = [...paths, ...galleryImages.value].slice(0, 2)
    },
    fail: () => {
      /* 用户取消不提示 */
    },
  })
}

// ── 起止时间 picker（uni date / time，存 'YYYY-MM-DD' 与 'HH:mm'）──
function onStartDate(e: { detail: { value: string } }): void {
  form.startDate = e.detail.value
  if (startDateTime.value) errors.start = ''
}
function onStartClock(e: { detail: { value: string } }): void {
  form.startClock = e.detail.value
  if (startDateTime.value) errors.start = ''
}
function onEndDate(e: { detail: { value: string } }): void {
  form.endDate = e.detail.value
  if (endDateTime.value) errors.end = ''
}
function onEndClock(e: { detail: { value: string } }): void {
  form.endClock = e.detail.value
  if (endDateTime.value) errors.end = ''
}

function onNameInput(): void {
  if (form.name.trim()) errors.name = ''
}

/** 校验必填（名称 / 开始 / 结束）+ 防御性「结束晚于开始」。 */
function validate(): boolean {
  errors.name = form.name.trim() ? '' : t('exhibitorActivityEdit.nameRequired')
  errors.start = startDateTime.value ? '' : t('exhibitorActivityEdit.startRequired')
  errors.end = endDateTime.value ? '' : t('exhibitorActivityEdit.endRequired')
  if (!errors.start && !errors.end && endDateTime.value < startDateTime.value) {
    errors.end = t('exhibitorActivityEdit.endBeforeStart')
  }
  return !errors.name && !errors.start && !errors.end
}

/** 提交：校验 → create/update → 成功提示后返回展商管理页（提交后进入待审核）。 */
async function onSubmit(): Promise<void> {
  if (submitting.value || loading.value) return
  if (!validate()) return
  submitting.value = true
  try {
    const input: ExhibitorActivityInput = {
      title: form.name.trim(),
      summary: form.desc.trim() || undefined,
      cover: form.cover || undefined,
      images: galleryImages.value.length ? galleryImages.value.slice() : undefined,
      startTime: startDateTime.value,
      endTime: endDateTime.value,
      enabled: form.enabled,
    }
    if (mode.value === 'edit' && editId.value) {
      await updateMyExhibitorActivity(editId.value, input)
      showToast(t('exhibitorActivityEdit.updated'))
    } else {
      await createMyExhibitorActivity(input)
      showToast(t('exhibitorActivityEdit.submitted'))
    }
    setTimeout(goBack, 900)
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

/** 返回展商管理页（navigateBack 兜底 redirectTo）。 */
function goBack(): void {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/exhibitor/exhibitor-manage' }),
  })
}

onLoad((query) => {
  if (query && query.id) {
    mode.value = 'edit'
    editId.value = query.id
    load(query.id)
  }
})
</script>

<template>
  <view class="eae">
    <AppNavBar :title="navTitle" />

    <!-- 编辑回填：加载骨架 -->
    <view v-if="loading" class="eae__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="4" />
    </view>

    <!-- 编辑回填失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('exhibitorActivityEdit.loadError')"
      :retry-text="t('common.retry')"
      @retry="editId && load(editId)"
    />

    <template v-else>
      <!-- 说明文案 -->
      <text class="eae__copy">{{ t('exhibitorActivityEdit.copy') }}</text>

      <!-- 表单卡片 -->
      <view class="form-card">
        <!-- 活动头图（选填） -->
        <view class="form-group">
          <text class="form-label">{{ t('exhibitorActivityEdit.cover') }}</text>
          <view
            class="upload-area"
            :class="{ 'upload-area--filled': form.cover }"
            hover-class="upload-area--press"
            :hover-stay-time="80"
            @tap="onChooseCover"
          >
            <AppImage
              v-if="form.cover"
              class="upload-area__img"
              :src="form.cover"
              ratio=""
              mode="aspectFill"
            />
            <template v-else>
              <Icon name="image" :size="28" color="#9ca3af" />
              <text class="upload-area__hint">{{ t('exhibitorActivityEdit.coverUpload') }}</text>
            </template>
          </view>
        </view>

        <!-- 活动名称* -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('exhibitorActivityEdit.name') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.name"
            class="form-input"
            :class="{ 'is-error': errors.name }"
            type="text"
            :maxlength="30"
            :placeholder="t('exhibitorActivityEdit.namePlaceholder')"
            @input="onNameInput"
          />
          <InlineError :message="errors.name" />
        </view>

        <!-- 活动介绍（选填） -->
        <view class="form-group">
          <text class="form-label">{{ t('exhibitorActivityEdit.desc') }}</text>
          <textarea
            v-model="form.desc"
            class="form-input form-input--textarea"
            :maxlength="200"
            :placeholder="t('exhibitorActivityEdit.descPlaceholder')"
          />
        </view>

        <!-- 现场图片（选填，3 格：上传 + 2 预览槽） -->
        <view class="form-group">
          <text class="form-label">{{ t('exhibitorActivityEdit.gallery') }}</text>
          <view class="gallery">
            <view
              class="gallery__item gallery__item--add"
              hover-class="gallery__item--press"
              :hover-stay-time="80"
              @tap="onChooseGallery"
            >
              <Icon name="add" :size="18" color="#9ca3af" />
              <text class="gallery__hint">{{ t('exhibitorActivityEdit.galleryUpload') }}</text>
            </view>
            <view v-for="i in 2" :key="i" class="gallery__item">
              <AppImage
                v-if="galleryImages[i - 1]"
                class="gallery__img"
                :src="galleryImages[i - 1]"
                ratio=""
                mode="aspectFill"
              />
              <text v-else class="gallery__placeholder">{{
                t('exhibitorActivityEdit.galleryItem', { n: i })
              }}</text>
            </view>
          </view>
        </view>

        <!-- 开始时间* -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('exhibitorActivityEdit.startTime') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <view class="datetime" :class="{ 'is-error': errors.start }">
            <picker
              class="datetime__cell"
              mode="date"
              :value="form.startDate"
              @change="onStartDate"
            >
              <text :class="form.startDate ? 'datetime__value' : 'datetime__ph'">{{
                form.startDate || t('exhibitorActivityEdit.datePlaceholder')
              }}</text>
            </picker>
            <picker
              class="datetime__cell"
              mode="time"
              :value="form.startClock"
              @change="onStartClock"
            >
              <text :class="form.startClock ? 'datetime__value' : 'datetime__ph'">{{
                form.startClock || t('exhibitorActivityEdit.timePlaceholder')
              }}</text>
            </picker>
          </view>
          <InlineError :message="errors.start" />
        </view>

        <!-- 结束时间* -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('exhibitorActivityEdit.endTime') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <view class="datetime" :class="{ 'is-error': errors.end }">
            <picker class="datetime__cell" mode="date" :value="form.endDate" @change="onEndDate">
              <text :class="form.endDate ? 'datetime__value' : 'datetime__ph'">{{
                form.endDate || t('exhibitorActivityEdit.datePlaceholder')
              }}</text>
            </picker>
            <picker class="datetime__cell" mode="time" :value="form.endClock" @change="onEndClock">
              <text :class="form.endClock ? 'datetime__value' : 'datetime__ph'">{{
                form.endClock || t('exhibitorActivityEdit.timePlaceholder')
              }}</text>
            </picker>
          </view>
          <InlineError :message="errors.end" />
        </view>

        <!-- 立即开启活动开关 -->
        <view class="form-group">
          <view class="switch-row">
            <text class="form-label">{{ t('exhibitorActivityEdit.enable') }}</text>
            <view
              class="ee-switch"
              :class="{ 'ee-switch--on': form.enabled }"
              hover-class="ee-switch--press"
              :hover-stay-time="80"
              @tap="form.enabled = !form.enabled"
            >
              <view class="ee-switch__knob" />
            </view>
          </view>
        </view>
      </view>

      <!-- 审核提示条 -->
      <view class="audit-tip">
        <view class="audit-tip__icon"><Icon name="info" :size="16" color="#f59e0b" /></view>
        <text class="audit-tip__text">{{ t('exhibitorActivityEdit.auditTip') }}</text>
      </view>
    </template>

    <!-- 底部固定操作栏 -->
    <view class="eae-bar">
      <view class="eae-bar__cancel">
        <AppButton type="ghost" size="lg" block @click="goBack">
          {{ t('exhibitorActivityEdit.cancel') }}
        </AppButton>
      </view>
      <view class="eae-bar__submit">
        <AppButton
          type="primary"
          size="lg"
          block
          gradient
          :loading="submitting"
          :disabled="loading || loadError"
          @click="onSubmit"
        >
          {{ submitText }}
        </AppButton>
      </view>
    </view>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.eae {
  min-height: 100vh;
  background: $color-bg-page;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-4 $space-4 0;
  }

  /* 说明文案（原型 .page-copy） */
  &__copy {
    display: block;
    padding: $space-4 $space-4 $space-2;
    @include text($fs-caption, 1.65, $fw-regular, $color-text-secondary);
  }
}

/* ───────────── 表单卡片（原型 .form-card） ───────────── */
.form-card {
  margin: 0 $space-4 $space-3;
  padding: $space-4;
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;
  display: flex;
  flex-direction: column;
  gap: $space-4;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: $space-2;
}

.form-label {
  display: flex;
  align-items: center;
  gap: rpx(3);
  @include text($fs-caption, 1.4, $fw-semibold, $color-text-title);

  &__req {
    @include text($fs-caption, 1, $fw-regular, $color-error);
  }
}

.form-input {
  width: 100%;
  box-sizing: border-box;
  min-height: rpx(44);
  padding: rpx(10) $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  transition: border-color $motion-fast $ease-standard;

  &:focus {
    border-color: $color-brand-primary;
  }

  &.is-error {
    border-color: $color-error;
  }

  &--textarea {
    min-height: rpx(84);
    line-height: 1.6;
  }
}

/* ───────────── 头图上传（原型 .upload-area，120px 虚线框） ───────────── */
.upload-area {
  width: 100%;
  height: rpx(120);
  border: rpx(2) dashed $color-divider;
  border-radius: $radius-sm;
  background: $color-bg-subtle;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: $space-1;
  overflow: hidden;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &--filled {
    border-style: solid;
    border-color: $color-divider;
  }

  &__hint {
    @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
  }

  &__img {
    width: 100%;
    height: 100%;
  }
}

/* ───────────── 现场图片九宫格（原型 .gallery-grid，3 列） ───────────── */
.gallery {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: $space-2;
}

.gallery__item {
  aspect-ratio: 1 / 1;
  border: $border-width dashed $color-divider;
  border-radius: $radius-sm;
  background: $color-bg-subtle;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: rpx(4);
  overflow: hidden;
  padding: $space-2;

  &--add {
    transition: opacity $motion-fast $ease-standard;
  }

  &--press {
    opacity: 0.7;
  }
}

.gallery__hint,
.gallery__placeholder {
  @include text($fs-caption, 1.3, $fw-regular, $color-text-tertiary);
  text-align: center;
}

.gallery__img {
  width: 100%;
  height: 100%;
}

/* ───────────── 起止时间（date + time 双 picker） ───────────── */
.datetime {
  display: flex;
  gap: $space-2;

  &.is-error .datetime__cell {
    border-color: $color-error;
  }
}

.datetime__cell {
  flex: 1;
  min-width: 0;
  box-sizing: border-box;
  height: rpx(44);
  padding: 0 $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  display: flex;
  align-items: center;
}

.datetime__value {
  @include text($fs-body, 1, $fw-regular, $color-text-title);
}

.datetime__ph {
  @include text($fs-body, 1, $fw-regular, $color-text-tertiary);
}

/* ───────────── 立即开启活动开关（原型 .switch，44x24，开→success 绿） ───────────── */
.switch-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.ee-switch {
  position: relative;
  width: rpx(44);
  height: rpx(24);
  border-radius: $radius-pill;
  background: $color-divider;
  transition: background $motion-base $ease-standard, opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.85;
  }

  &--on {
    background: $color-success;
  }

  &__knob {
    position: absolute;
    top: rpx(3);
    left: rpx(3);
    width: rpx(18);
    height: rpx(18);
    border-radius: 50%;
    background: $color-surface;
    box-shadow: $elev-1;
    transition: transform $motion-base $ease-standard;
  }

  &--on &__knob {
    transform: translateX(#{rpx(20)});
  }
}

/* ───────────── 审核提示条（原型 .audit-tip，橙色） ───────────── */
.audit-tip {
  display: flex;
  align-items: flex-start;
  gap: $space-2;
  margin: 0 $space-4;
  padding: rpx(10) $space-3;
  border-radius: $radius-sm;
  background: rgba($color-warning, 0.1);
  border: $border-width solid rgba($color-warning, 0.35);

  &__icon {
    flex-shrink: 0;
    display: flex;
    margin-top: rpx(1);
  }

  &__text {
    flex: 1;
    // 深琥珀文本（由 warning token 派生，非裸值；对应原型 #92400e 暖色提示文案）。
    @include text($fs-caption, 1.5, $fw-regular, darken($color-warning, 18%));
  }
}

/* ───────────── 底部固定操作栏（原型 .bottom-bar：取消 + 提交） ───────────── */
.eae-bar {
  position: fixed;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: $z-sticky;
  display: flex;
  gap: $space-3;
  width: 100%;
  max-width: $page-max-width;
  padding: $space-3 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-3});
  background: $color-surface;
  border-top: $hairline;
  box-sizing: border-box;

  &__cancel {
    flex: 1;
  }

  &__submit {
    flex: 2;
  }
}
</style>
