<!--
  HICOOL 2026 · 编辑活动页（移动，US-077）

  原型基线：E:\AI\summit_html_codex\activity-edit.html（逐区块/控件/状态/文案 1:1 还原视觉骨架）。
  - 顶部品牌渐变标题栏（原型 .top-nav 返回「活动管理」）：自 活动管理首页（US-076）navigateTo 进入
    → AppNavBar 默认 showBack，内置 navigateBack 兜底；原型右侧无功能的 更多·信息装饰图标【不渲染】。
  - 表单（原型 .form-body）：活动头图（渐变预览 + 更换头图 + 尺寸提示）/ 分舞台 / 活动名称 / 活动日期
    / 开始时间·结束时间（两列）/ 活动地点 / 报名人数上限 / 活动介绍（字数统计）。
  - 底部固定操作栏（原型 .form-actions）：仅一枚「保存」按钮（原型 body 实际仅渲染 btn-save，
    btn-cancel 仅有样式未渲染、handleCancel 未接线 → 不渲染取消，返回由顶栏 showBack 承担）。

  业务行为（以 PRD/AC 为准）：
  - 字段集（AC#1）：头图、分舞台(库中单选)、名称、负责人(用户列表多选≥1)、日期、起止时间、地点、报名上限、
    前台人数基数、介绍(字数统计)、直播开关、保利威房间号、回放开关、回放链接 —— 全量落地。
  - 编辑回填：getEditableActivity(?id) 拉可编辑模型 + getStages（分舞台库）+ getActivityOwnerOptions（负责人候选）；
    保存走 updateActivity(id, input)，成功提示后返回。

  【有意取舍·已决策】
  ① 分舞台：原型为纯文本输入框（静态 demo 值「主论坛」），AC#1 明确「库中单选」→ 渲染为「带下拉箭头 bordered 框
     + ActionSheet（数据来自 getStages 分舞台库）」（业务规则看 PRD、布局沿用原型输入框观感；同 US-036 字典选择不裸用 select）。
  ② 负责人 / 前台人数基数 / 直播开关 / 保利威房间号 / 回放开关 / 回放链接：原型 activity-edit.html【无】这些控件，
     但 AC#1 明列为字段、且 US-076 已记载「直播配置是编辑活动页(US-077)的字段域」→ 按 AC 业务字段在原型表单骨架内补齐
     （同 form-group 视觉），不臆造原型外的视觉花样（同 US-076 按 AC 补「浏览量」、US-041 按 AC 补 保存/分享 口径）。
  ③ 负责人多选用 Modal + 复选列表（≥1 校验）；分舞台/负责人选择均为「带 chevron 的 bordered 选择框」
     （uni 原生 select 跨端差，沿用 US-036/046 选择器范式）。
  ④ 直播/回放四字段（开关 + 房间号 + 回放开关 + 回放链接）常驻渲染、不随开关条件隐藏 —— 确保 AC 字段可见可填；
     真实提交按开关语义落库（liveEnabled/replayEnabled 为真才生效）。
  ⑤ 表单校验一律【页面内 InlineError + 输入框红边 + @input 清错】，禁用原生弹窗（原型 showToast 校验改内联，
     与 US-018/036/063 一致）；提交结果（成功/网络错误）才走轻量 Toast。必填（原型 * + AC）：分舞台/名称/负责人/日期/
     起止时间/地点；报名上限、前台人数基数、介绍、直播配置为选填。另补防御性「结束须晚于开始」（同日 HH:mm 比较）。
  ⑥ 单语输入 → 落库 LangText：名称/地点/介绍仅单输入框（原型如此），入参用 string，服务端/mock 包装 {zh,en}（同 US-063）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import {
  getActivityOwnerOptions,
  getEditableActivity,
  getStages,
  updateActivity,
} from '@/services/activity'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { ActivityEditInput, ActivityOwnerOption, Lang, Stage } from '@/types'

/** ActionSheet 选项（本地声明，与组件 props 结构对齐；不从 .vue 导入 export interface）。 */
interface PickerOption {
  label: string
  value: string | number
}

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const editId = ref('')
const loading = ref(true)
const loadError = ref(false)
const submitting = ref(false)

// 分舞台库 + 负责人候选（与活动一并加载）。
const stages = ref<Stage[]>([])
const owners = ref<ActivityOwnerOption[]>([])

/** 表单字段：数值型先以字符串承载（uni input 回传字符串），提交时解析。日期单值 + 起止 HH:mm。 */
const form = reactive({
  cover: '',
  stageId: '',
  name: '',
  date: '',
  startClock: '',
  endClock: '',
  location: '',
  capacity: '',
  frontBaseCount: '',
  intro: '',
  liveEnabled: false,
  liveRoomId: '',
  replayEnabled: false,
  replayUrl: '',
})
const ownerIds = ref<string[]>([])

// 字段内联错误（仅必填项）。
const errors = reactive({ name: '', stage: '', owners: '', date: '', start: '', end: '', location: '' })

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

// ── 分舞台选择（ActionSheet，数据来自分舞台库）──
const stagePickerVisible = ref(false)
const stageOptions = computed<PickerOption[]>(() =>
  stages.value.map((s) => ({ label: pickText(s.name, lang.value), value: s.id })),
)
const selectedStageName = computed(() => {
  const s = stages.value.find((it) => it.id === form.stageId)
  return s ? pickText(s.name, lang.value) : ''
})
function onSelectStage(opt: PickerOption): void {
  form.stageId = String(opt.value)
  errors.stage = ''
}

// ── 负责人多选（Modal + 复选列表，≥1）──
const ownerPickerVisible = ref(false)
const draftOwnerIds = ref<string[]>([])
const selectedOwnerNames = computed(() =>
  owners.value
    .filter((o) => ownerIds.value.includes(o.id))
    .map((o) => pickText(o.name, lang.value))
    .join('、'),
)
function openOwnerPicker(): void {
  draftOwnerIds.value = [...ownerIds.value]
  ownerPickerVisible.value = true
}
function toggleDraftOwner(id: string): void {
  draftOwnerIds.value = draftOwnerIds.value.includes(id)
    ? draftOwnerIds.value.filter((x) => x !== id)
    : [...draftOwnerIds.value, id]
}
function confirmOwners(): void {
  ownerIds.value = [...draftOwnerIds.value]
  if (ownerIds.value.length) errors.owners = ''
  ownerPickerVisible.value = false // Modal confirm 不自动关，手动关闭
}

const introCount = computed(() => form.intro.length)

/** 加载：活动回填 + 分舞台库 + 负责人候选（一次 Promise.all）。 */
async function load(id?: string): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    const [activity, stageList, ownerList] = await Promise.all([
      getEditableActivity(id),
      getStages(),
      getActivityOwnerOptions(),
    ])
    stages.value = stageList
    owners.value = ownerList
    form.cover = activity.cover || ''
    form.stageId = activity.stageId
    form.name = activity.name.zh || ''
    ownerIds.value = [...activity.ownerIds]
    form.date = activity.date
    form.startClock = activity.startTime
    form.endClock = activity.endTime
    form.location = activity.location.zh || ''
    form.capacity = activity.capacity ? String(activity.capacity) : ''
    form.frontBaseCount = activity.frontBaseCount ? String(activity.frontBaseCount) : ''
    form.intro = activity.intro.zh || ''
    form.liveEnabled = activity.liveEnabled
    form.liveRoomId = activity.liveRoomId || ''
    form.replayEnabled = activity.replayEnabled
    form.replayUrl = activity.replayUrl || ''
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

// ── 活动头图上传（uni.chooseImage 端适配；真实上传走 US-100，此处先回填临时路径）──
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

// ── 起止时间 picker（time，存 'HH:mm'）──
function onStartClock(e: { detail: { value: string } }): void {
  form.startClock = e.detail.value
  if (form.startClock) errors.start = ''
}
function onEndClock(e: { detail: { value: string } }): void {
  form.endClock = e.detail.value
  if (form.endClock) errors.end = ''
}
function onDate(e: { detail: { value: string } }): void {
  form.date = e.detail.value
  if (form.date) errors.date = ''
}
function onNameInput(): void {
  if (form.name.trim()) errors.name = ''
}
function onLocationInput(): void {
  if (form.location.trim()) errors.location = ''
}

/** 数值输入仅留数字（报名上限/前台基数）。 */
function onCapacityInput(): void {
  form.capacity = form.capacity.replace(/\D/g, '').slice(0, 6)
}
function onFrontBaseInput(): void {
  form.frontBaseCount = form.frontBaseCount.replace(/\D/g, '').slice(0, 7)
}

/** 校验必填（分舞台/名称/负责人/日期/起止时间/地点）+ 防御性「结束晚于开始」。 */
function validate(): boolean {
  errors.stage = form.stageId ? '' : t('activityEdit.stageRequired')
  errors.name = form.name.trim() ? '' : t('activityEdit.nameRequired')
  errors.owners = ownerIds.value.length ? '' : t('activityEdit.ownersRequired')
  errors.date = form.date ? '' : t('activityEdit.dateRequired')
  errors.start = form.startClock ? '' : t('activityEdit.startRequired')
  errors.end = form.endClock ? '' : t('activityEdit.endRequired')
  errors.location = form.location.trim() ? '' : t('activityEdit.locationRequired')
  if (!errors.start && !errors.end && form.endClock < form.startClock) {
    errors.end = t('activityEdit.endBeforeStart')
  }
  return (
    !errors.stage &&
    !errors.name &&
    !errors.owners &&
    !errors.date &&
    !errors.start &&
    !errors.end &&
    !errors.location
  )
}

/** 提交：校验 → updateActivity → 成功提示后返回活动管理页。 */
async function onSubmit(): Promise<void> {
  if (submitting.value || loading.value) return
  if (!validate()) return
  submitting.value = true
  try {
    const input: ActivityEditInput = {
      cover: form.cover || undefined,
      stageId: form.stageId,
      name: form.name.trim(),
      ownerIds: [...ownerIds.value],
      date: form.date,
      startTime: form.startClock,
      endTime: form.endClock,
      location: form.location.trim(),
      capacity: form.capacity ? Number(form.capacity) : 0,
      frontBaseCount: form.frontBaseCount ? Number(form.frontBaseCount) : 0,
      intro: form.intro.trim() || undefined,
      liveEnabled: form.liveEnabled,
      liveRoomId: form.liveRoomId.trim() || undefined,
      replayEnabled: form.replayEnabled,
      replayUrl: form.replayUrl.trim() || undefined,
    }
    await updateActivity(editId.value || 'act_1', input)
    showToast(t('activityEdit.saved'))
    setTimeout(goBack, 900)
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    submitting.value = false
  }
}

/** 返回活动管理页（navigateBack 兜底 redirectTo）。 */
function goBack(): void {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/activity/activity-manage' }),
  })
}

onLoad((query) => {
  if (query?.id) editId.value = query.id
  load(query?.id)
})
</script>

<template>
  <view class="aae">
    <AppNavBar :title="t('activityEdit.navTitle')" />

    <!-- 加载骨架 -->
    <view v-if="loading" class="aae__loading">
      <Skeleton variant="card" :count="1" />
      <Skeleton variant="list" :count="5" />
    </view>

    <!-- 加载失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('activityEdit.loadError')"
      :retry-text="t('common.retry')"
      @retry="load(editId || undefined)"
    />

    <template v-else>
      <view class="form-card">
        <!-- 活动头图（原型 .cover-preview 渐变 + 更换头图 + 尺寸提示） -->
        <view class="form-group">
          <text class="form-label">{{ t('activityEdit.cover') }}</text>
          <view class="cover">
            <AppImage
              v-if="form.cover"
              class="cover__img"
              :src="form.cover"
              ratio=""
              mode="aspectFill"
            />
            <text v-else class="cover__title">{{ form.name }}</text>
            <view
              class="cover__change"
              hover-class="cover__change--press"
              :hover-stay-time="80"
              @tap="onChooseCover"
            >
              <Icon name="image" :size="13" color="#ffffff" />
              <text class="cover__change-text">{{ t('activityEdit.coverChange') }}</text>
            </view>
          </view>
          <text class="form-hint">{{ t('activityEdit.coverHint') }}</text>
        </view>

        <!-- 分舞台*（库中单选 → ActionSheet） -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('activityEdit.stage') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <view
            class="form-select"
            :class="{ 'is-error': errors.stage }"
            hover-class="form-select--press"
            :hover-stay-time="80"
            @tap="stagePickerVisible = true"
          >
            <text :class="form.stageId ? 'form-select__value' : 'form-select__ph'">{{
              selectedStageName || t('activityEdit.stagePlaceholder')
            }}</text>
            <Icon name="arrowDown" :size="9" color="#9ca3af" />
          </view>
          <InlineError :message="errors.stage" />
        </view>

        <!-- 活动名称* -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('activityEdit.name') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.name"
            class="form-input"
            :class="{ 'is-error': errors.name }"
            type="text"
            :maxlength="60"
            :placeholder="t('activityEdit.namePlaceholder')"
            @input="onNameInput"
          />
          <InlineError :message="errors.name" />
        </view>

        <!-- 负责人*（多选 → Modal） -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('activityEdit.owners') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <view
            class="form-select"
            :class="{ 'is-error': errors.owners }"
            hover-class="form-select--press"
            :hover-stay-time="80"
            @tap="openOwnerPicker"
          >
            <text :class="ownerIds.length ? 'form-select__value' : 'form-select__ph'">{{
              selectedOwnerNames || t('activityEdit.ownersPlaceholder')
            }}</text>
            <Icon name="arrowDown" :size="9" color="#9ca3af" />
          </view>
          <InlineError :message="errors.owners" />
        </view>

        <!-- 活动日期* -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('activityEdit.date') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <picker
            class="form-select"
            :class="{ 'is-error': errors.date }"
            mode="date"
            :value="form.date"
            @change="onDate"
          >
            <text :class="form.date ? 'form-select__value' : 'form-select__ph'">{{
              form.date || t('activityEdit.datePlaceholder')
            }}</text>
            <Icon name="calendar" :size="9" color="#9ca3af" />
          </picker>
          <InlineError :message="errors.date" />
        </view>

        <!-- 开始 / 结束时间（两列） -->
        <view class="time-row">
          <view class="form-group time-row__col">
            <view class="form-label">
              <text>{{ t('activityEdit.startTime') }}</text>
              <text class="form-label__req">*</text>
            </view>
            <picker
              class="form-select"
              :class="{ 'is-error': errors.start }"
              mode="time"
              :value="form.startClock"
              @change="onStartClock"
            >
              <text :class="form.startClock ? 'form-select__value' : 'form-select__ph'">{{
                form.startClock || t('activityEdit.timePlaceholder')
              }}</text>
              <Icon name="clock" :size="9" color="#9ca3af" />
            </picker>
            <InlineError :message="errors.start" />
          </view>
          <view class="form-group time-row__col">
            <view class="form-label">
              <text>{{ t('activityEdit.endTime') }}</text>
              <text class="form-label__req">*</text>
            </view>
            <picker
              class="form-select"
              :class="{ 'is-error': errors.end }"
              mode="time"
              :value="form.endClock"
              @change="onEndClock"
            >
              <text :class="form.endClock ? 'form-select__value' : 'form-select__ph'">{{
                form.endClock || t('activityEdit.timePlaceholder')
              }}</text>
              <Icon name="clock" :size="9" color="#9ca3af" />
            </picker>
            <InlineError :message="errors.end" />
          </view>
        </view>

        <!-- 活动地点* -->
        <view class="form-group">
          <view class="form-label">
            <text>{{ t('activityEdit.location') }}</text>
            <text class="form-label__req">*</text>
          </view>
          <input
            v-model="form.location"
            class="form-input"
            :class="{ 'is-error': errors.location }"
            type="text"
            :maxlength="50"
            :placeholder="t('activityEdit.locationPlaceholder')"
            @input="onLocationInput"
          />
          <InlineError :message="errors.location" />
        </view>

        <!-- 报名人数上限（选填） -->
        <view class="form-group">
          <text class="form-label">{{ t('activityEdit.capacity') }}</text>
          <input
            v-model="form.capacity"
            class="form-input"
            type="number"
            :placeholder="t('activityEdit.capacityPlaceholder')"
            @input="onCapacityInput"
          />
        </view>

        <!-- 前台人数基数（选填） -->
        <view class="form-group">
          <text class="form-label">{{ t('activityEdit.frontBaseCount') }}</text>
          <input
            v-model="form.frontBaseCount"
            class="form-input"
            type="number"
            :placeholder="t('activityEdit.frontBaseCountPlaceholder')"
            @input="onFrontBaseInput"
          />
        </view>

        <!-- 活动介绍（字数统计） -->
        <view class="form-group">
          <text class="form-label">{{ t('activityEdit.intro') }}</text>
          <textarea
            v-model="form.intro"
            class="form-input form-input--textarea"
            :maxlength="500"
            :placeholder="t('activityEdit.introPlaceholder')"
          />
          <text class="form-counter">{{ introCount }} / 500</text>
        </view>

        <!-- 直播开关 -->
        <view class="form-group">
          <view class="switch-row">
            <text class="form-label">{{ t('activityEdit.liveEnable') }}</text>
            <view
              class="ae-switch"
              :class="{ 'ae-switch--on': form.liveEnabled }"
              hover-class="ae-switch--press"
              :hover-stay-time="80"
              @tap="form.liveEnabled = !form.liveEnabled"
            >
              <view class="ae-switch__knob" />
            </view>
          </view>
        </view>

        <!-- 保利威房间号 -->
        <view class="form-group">
          <text class="form-label">{{ t('activityEdit.liveRoomId') }}</text>
          <input
            v-model="form.liveRoomId"
            class="form-input"
            type="text"
            :maxlength="40"
            :placeholder="t('activityEdit.liveRoomIdPlaceholder')"
          />
        </view>

        <!-- 回放开关 -->
        <view class="form-group">
          <view class="switch-row">
            <text class="form-label">{{ t('activityEdit.replayEnable') }}</text>
            <view
              class="ae-switch"
              :class="{ 'ae-switch--on': form.replayEnabled }"
              hover-class="ae-switch--press"
              :hover-stay-time="80"
              @tap="form.replayEnabled = !form.replayEnabled"
            >
              <view class="ae-switch__knob" />
            </view>
          </view>
        </view>

        <!-- 回放链接 -->
        <view class="form-group">
          <text class="form-label">{{ t('activityEdit.replayUrl') }}</text>
          <input
            v-model="form.replayUrl"
            class="form-input"
            type="text"
            :maxlength="200"
            :placeholder="t('activityEdit.replayUrlPlaceholder')"
          />
        </view>
      </view>
    </template>

    <!-- 底部固定操作栏：仅「保存」（原型 body 实际仅渲染 btn-save） -->
    <view class="aae-bar">
      <AppButton
        type="primary"
        size="lg"
        block
        gradient
        :loading="submitting"
        :disabled="loading || loadError"
        @click="onSubmit"
      >
        {{ t('activityEdit.save') }}
      </AppButton>
    </view>

    <!-- 分舞台选择（库中单选） -->
    <ActionSheet
      v-model:visible="stagePickerVisible"
      :options="stageOptions"
      :title="t('activityEdit.stageSheetTitle')"
      :cancel-text="t('activityEdit.ownersCancel')"
      @select="onSelectStage"
    />

    <!-- 负责人多选（Modal + 复选列表） -->
    <Modal
      v-model:visible="ownerPickerVisible"
      :title="t('activityEdit.ownersPickTitle')"
      :confirm-text="t('activityEdit.ownersConfirm')"
      :cancel-text="t('activityEdit.ownersCancel')"
      show-cancel
      @confirm="confirmOwners"
    >
      <scroll-view class="owner-list" scroll-y>
        <view
          v-for="o in owners"
          :key="o.id"
          class="owner-item"
          hover-class="owner-item--press"
          :hover-stay-time="80"
          @tap="toggleDraftOwner(o.id)"
        >
          <view class="owner-item__info">
            <text class="owner-item__name">{{ pickText(o.name, lang) }}</text>
            <text v-if="o.title || o.company" class="owner-item__sub">
              {{ [pickText(o.title, lang), pickText(o.company, lang)].filter(Boolean).join(' · ') }}
            </text>
          </view>
          <view class="owner-item__check" :class="{ 'is-on': draftOwnerIds.includes(o.id) }">
            <Icon v-if="draftOwnerIds.includes(o.id)" name="check" :size="8" color="#ffffff" />
          </view>
        </view>
      </scroll-view>
    </Modal>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.aae {
  min-height: 100vh;
  background: $color-bg-page;
  // 为固定底栏留出空间（按钮 + 内边距 + 安全区）。
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-4 $space-4 0;
  }
}

/* ───────────── 表单卡片 ───────────── */
.form-card {
  margin: $space-4 $space-4 $space-3;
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

.form-hint {
  @include text($fs-caption, 1.4, $fw-regular, $color-text-tertiary);
}

.form-counter {
  align-self: flex-end;
  @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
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
    min-height: rpx(100);
    line-height: 1.6;
  }
}

/* ───────────── 选择框（分舞台 / 负责人 / 日期 / 时间，带 chevron） ───────────── */
.form-select {
  width: 100%;
  box-sizing: border-box;
  min-height: rpx(44);
  padding: rpx(10) $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-2;
  transition: border-color $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &.is-error {
    border-color: $color-error;
  }

  &__value {
    flex: 1;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  }

  &__ph {
    flex: 1;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-tertiary);
  }
}

/* ───────────── 活动头图预览（原型 .cover-preview） ───────────── */
.cover {
  position: relative;
  width: 100%;
  height: rpx(120);
  border-radius: $radius-sm;
  // 原型渐变（无对应全局 token → 组件内具名渐变常量，沿用 quickNav 取舍）。
  background: linear-gradient(135deg, #818cf8, #6366f1, #8b5cf6);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;

  &__img {
    width: 100%;
    height: 100%;
  }

  &__title {
    padding: 0 $space-4;
    text-align: center;
    @include text($fs-h3, 1.3, $fw-bold, $color-text-inverse);
  }

  &__change {
    position: absolute;
    right: $space-2;
    bottom: $space-2;
    display: flex;
    align-items: center;
    gap: rpx(4);
    padding: rpx(5) $space-2;
    border-radius: $radius-pill;
    background: rgba(0, 0, 0, 0.45);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.8;
    }

    &-text {
      @include text($fs-caption, 1, $fw-medium, $color-text-inverse);
    }
  }
}

/* ───────────── 起止时间两列（原型 .time-row） ───────────── */
.time-row {
  display: flex;
  gap: $space-3;

  &__col {
    flex: 1;
    min-width: 0;
  }
}

/* ───────────── 直播 / 回放开关（同 US-063 .ee-switch，44x24，开→success 绿） ───────────── */
.switch-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.ae-switch {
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

/* ───────────── 负责人多选列表（Modal 内） ───────────── */
.owner-list {
  max-height: rpx(420);
}

.owner-item {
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

/* ───────────── 底部固定操作栏（原型 .form-actions：仅保存） ───────────── */
.aae-bar {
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
