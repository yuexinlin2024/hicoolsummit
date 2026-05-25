<!--
  HICOOL 2026 · AI 智能导入页（移动，US-080）

  原型基线：E:\AI\summit_html_codex\ai-import.html（逐区块/控件/状态/文案 1:1 还原）。
  三步向导（步骤指示器 + 面板切换）：
    步骤1 上传文件：虚线上传区（点击上传）+ 格式标签(.docx/.doc/.pdf/.txt) + 已选文件态（文件名/大小/移除）
                   + 「文档格式建议」示例卡 + 「开始 AI 分析」按钮（未选文件禁用）。
    步骤2 AI 分析：旋转环 + 标题/说明 + 进度条(%) + 4 步分析指示（读取/识别嘉宾/提取议程/生成结构化数据）。
    步骤3 确认导入：成功摘要(识别 N 位嘉宾/M 条议程) + 嘉宾列表(逐字段可编辑 + 联系方式建账号提示)
                   + 议程列表(时间/类型/标题/嘉宾，逐字段可编辑) + 编辑提示 + 底部 取消 / 确认导入。

  门控（同 US-076/078/079「绑定即权限」口径）：见 useAiImport。
    非负责人 → 渲染「仅活动负责人可访问」态。dev 预览 ?preview=1 强制显示管理分支（放 HASH 段）。

  三态：加载骨架（门控视图 + 分类库）/ 接口失败可重试 / 门控态（非负责人）。
    步骤2 分析失败 → 面板内错误态可重试（重新分析）。

  【AC vs 原型·有意取舍·已决策】
  ① 「重新识别 / 逐项删除」(AC#3) 原型 demo【无】对应控件 → 按「AC 是业务硬要求、原型简化 demo 不能替代」补：
     结果摘要补「重新识别」(重跑分析)；每条嘉宾/议程补一枚轻量删除按钮（删的是【未落库草稿行】，
     非破坏性持久数据，重新识别可恢复 → 即时移除不二次确认，区别 US-078 删持久嘉宾）。
  ② 议程「类型」原型用裸 <select>(致辞/演讲/圆桌/其他) → 按本工程「不裸用 select」改为
     【带下拉箭头框 + 共用 ActionSheet】，选项取【议程分类库】getAgendaCategories（业务集合看 PRD「库中单选」、
     布局交互看原型，同 US-036/079）；导入后议程仍需在「议程管理」补 分类/关联嘉宾/排序（AC#4）。
  ③ 上传仅实现【点击上传】(H5 原生 file 选择，accept .doc/.docx/.pdf/.txt；其余端降级提示，真实上传走 US-100)；
     原型「拖拽」是桌面浏览器交互、非移动手势 → 文案 1:1 保留「点击上传或拖拽文件」，交互取移动适配子集（点击）。
  ④ 原型底部 4 项假底栏【不渲染】(非 tab 页，同登录/详情口径)；顶栏右侧占位无功能 → AppNavBar 默认。
  ⑤ 分析进度/旋转环为视觉演示（真实分析耗时由后端决定）：进度动画跑满【且】识别完成才进结果，识别失败转错误态。
-->
<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useAiImport } from '@/composables/useAiImport'
import { pickText } from '@/utils/lang'
import type { ImportAgendaDraft, ImportSpeakerDraft, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const {
  loading,
  loadError,
  isManager,
  categories,
  speakers,
  agendas,
  load,
  analyze,
  removeSpeaker,
  removeAgenda,
  confirm,
  setPreviewManager,
} = useAiImport()

/** 步骤：1 上传 / 2 分析中 / 3 结果确认。 */
const step = ref<1 | 2 | 3>(1)

// ── 轻提示（瞬时反馈，非表单错误）──
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = false
  nextTick(() => {
    toast.show = true
  })
}

// ── 步骤指示器 ──
function dotStatus(n: number): 'done' | 'active' | 'pending' {
  if (n < step.value) return 'done'
  if (n === step.value) return 'active'
  return 'pending'
}

// ── 文件选择（H5 原生 file 选择；其余端降级，真实上传走 US-100）──
const selectedFile = ref<{ name: string; size: number } | null>(null)

const fileSizeText = computed(() => {
  const f = selectedFile.value
  if (!f) return ''
  const kb = f.size / 1024
  return kb > 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb.toFixed(1)} KB`
})

function onUpload(): void {
  // #ifdef H5
  chooseFileH5()
  // #endif
  // #ifndef H5
  showToast(t('aiImport.uploadComingSoon'))
  // #endif
}
function removeFile(): void {
  selectedFile.value = null
}

// #ifdef H5
function chooseFileH5(): void {
  const input = document.createElement('input')
  input.type = 'file'
  input.accept = '.doc,.docx,.pdf,.txt'
  input.onchange = () => {
    const file = input.files && input.files[0]
    if (file) selectedFile.value = { name: file.name, size: file.size }
  }
  input.click()
}
// #endif

// ── 步骤2：AI 分析（进度动画 + 4 步指示 + 异步识别）──
const progress = ref(0)
const aiStepIndex = ref(0)
const analyzing = ref(false)
const analyzeFailed = ref(false)
let progressTimer: ReturnType<typeof setInterval> | null = null

const aiSteps = computed(() => [
  t('aiImport.aiStep1'),
  t('aiImport.aiStep2'),
  t('aiImport.aiStep3'),
  t('aiImport.aiStep4'),
])

function aiStepStatus(i: number): 'done' | 'active' | 'pending' {
  if (progress.value >= 100) return 'done'
  if (i < aiStepIndex.value) return 'done'
  if (i === aiStepIndex.value) return 'active'
  return 'pending'
}

/** 进度动画（视觉，~4s 跑满）；返回跑满 Promise。 */
function runProgress(): Promise<void> {
  return new Promise((resolve) => {
    progress.value = 0
    aiStepIndex.value = 0
    if (progressTimer) clearInterval(progressTimer)
    progressTimer = setInterval(() => {
      progress.value = Math.min(progress.value + 2, 100)
      aiStepIndex.value = Math.min(Math.floor(progress.value / 25), 3)
      if (progress.value >= 100) {
        clearProgressTimer()
        resolve()
      }
    }, 80)
  })
}
function clearProgressTimer(): void {
  if (progressTimer) {
    clearInterval(progressTimer)
    progressTimer = null
  }
}

/** 开始分析：进度动画与识别并发，跑满且识别成功才进结果，失败转错误态。 */
async function startAnalysis(): Promise<void> {
  if (!selectedFile.value || analyzing.value) return
  step.value = 2
  analyzeFailed.value = false
  analyzing.value = true
  const [ok] = await Promise.all([analyze(selectedFile.value.name), runProgress()])
  analyzing.value = false
  if (ok) step.value = 3
  else analyzeFailed.value = true
}

/** 重新识别（步骤3 → 重跑分析，复用已选文件）。 */
function reAnalyze(): void {
  if (!selectedFile.value) return
  startAnalysis()
}

// ── 嘉宾草稿：首字母多彩头像 + 联系方式建账号提示 ──
function avatarChar(name: string): string {
  return name.trim() ? name.trim().charAt(0) : '?'
}
function hasContact(s: ImportSpeakerDraft): boolean {
  return s.phone.trim() !== '' || s.email.trim() !== ''
}

// ── 议程类型下拉（共用 ActionSheet 跑多行；选项取分类库，库中单选）──
const typePickerKey = ref<string | null>(null)
const typeOptions = computed(() =>
  categories.value.map((c) => ({ label: pickText(c.name, lang.value), value: c.id })),
)
function categoryLabel(draft: ImportAgendaDraft): string {
  const c = categories.value.find((x) => x.id === draft.categoryId)
  return c ? pickText(c.name, lang.value) : ''
}
function openTypePicker(key: string): void {
  typePickerKey.value = key
}
function onTypeSelect(opt: { label: string; value: string | number }): void {
  const draft = agendas.value.find((a) => a.key === typePickerKey.value)
  if (draft) draft.categoryId = String(opt.value)
  typePickerKey.value = null
}

// ── 确认导入 ──
const confirming = ref(false)
async function onConfirm(): Promise<void> {
  if (confirming.value) return
  if (!speakers.value.length && !agendas.value.length) {
    showToast(t('aiImport.importEmpty'))
    return
  }
  confirming.value = true
  try {
    const res = await confirm()
    if (res) {
      showToast(t('aiImport.importSuccess', { s: res.speakerCount, a: res.agendaCount }))
      setTimeout(goBack, 1500)
    } else {
      showToast(t('common.networkError'))
    }
  } finally {
    confirming.value = false
  }
}

/** 返回活动管理（navigateBack 兜底 redirectTo）。 */
function goBack(): void {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/activity/activity-manage' }),
  })
}

onLoad((query) => {
  // dev 预览：?preview=1 强制显示管理分支（同 US-076/079 口径，放 HASH 段）。
  if (query?.preview === '1') setPreviewManager(true)
  // dev 预览：?demo=1 预置示例文件，便于在无 OS 文件对话框的环境（agent-browser）验证步骤2/3 全流程。
  // 真实场景文件经 onUpload 选择（H5 原生 file 选择器）。
  if (query?.demo === '1') selectedFile.value = { name: '示例活动议程.docx', size: 348160 }
  load(query?.id)
})
onUnload(() => {
  clearProgressTimer()
})
</script>

<template>
  <view class="aii">
    <AppNavBar :title="t('aiImport.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="aii__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 接口失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('aiImport.loadError')"
      :retry-text="t('common.retry')"
      @retry="load()"
    />

    <!-- 非活动负责人：门控态（不展示导入内容） -->
    <EmptyState
      v-else-if="!isManager"
      :text="t('aiImport.gated')"
      :desc="t('aiImport.gatedDesc')"
    />

    <template v-else>
      <!-- 步骤指示器 -->
      <view class="steps">
        <view class="step-dot" :class="`step-dot--${dotStatus(1)}`">
          <Icon v-if="dotStatus(1) === 'done'" name="check" :size="7" color="#ffffff" />
          <text v-else>1</text>
        </view>
        <view class="step-line" :class="{ 'is-done': step >= 2 }" />
        <view class="step-dot" :class="`step-dot--${dotStatus(2)}`">
          <Icon v-if="dotStatus(2) === 'done'" name="check" :size="7" color="#ffffff" />
          <text v-else>2</text>
        </view>
        <view class="step-line" :class="{ 'is-done': step >= 3 }" />
        <view class="step-dot" :class="`step-dot--${dotStatus(3)}`">
          <Icon v-if="dotStatus(3) === 'done'" name="check" :size="7" color="#ffffff" />
          <text v-else>3</text>
        </view>
      </view>
      <view class="step-labels">
        <text class="step-label" :class="{ 'is-active': step === 1 }">{{ t('aiImport.step1') }}</text>
        <text class="step-label" :class="{ 'is-active': step === 2 }">{{ t('aiImport.step2') }}</text>
        <text class="step-label" :class="{ 'is-active': step === 3 }">{{ t('aiImport.step3') }}</text>
      </view>

      <!-- ===== 步骤1：上传文件 ===== -->
      <view v-show="step === 1" class="panel">
        <view class="upload-card">
          <view
            v-if="!selectedFile"
            class="upload-zone"
            hover-class="upload-zone--press"
            :hover-stay-time="80"
            @tap="onUpload"
          >
            <view class="upload-zone__icon"><Icon name="upload" :size="24" color="#4f46e5" /></view>
            <text class="upload-zone__title">{{ t('aiImport.uploadTitle') }}</text>
            <text class="upload-zone__hint">{{ t('aiImport.uploadHint') }}</text>
          </view>

          <view class="upload-formats">
            <text class="format-tag">.docx</text>
            <text class="format-tag">.doc</text>
            <text class="format-tag">.pdf</text>
            <text class="format-tag">.txt</text>
          </view>

          <!-- 已选文件态 -->
          <view v-if="selectedFile" class="file-selected">
            <view class="file-selected__icon"><Icon name="fileText" :size="20" color="#ffffff" /></view>
            <view class="file-selected__info">
              <text class="file-selected__name">{{ selectedFile.name }}</text>
              <text class="file-selected__size">{{ fileSizeText }}</text>
            </view>
            <view
              class="file-selected__remove"
              hover-class="file-selected__remove--press"
              :hover-stay-time="80"
              @tap="removeFile"
            >
              <Icon name="close" :size="16" color="#9ca3af" />
            </view>
          </view>
        </view>

        <!-- 文档格式建议 -->
        <view class="example-card">
          <view class="example-card__title">
            <Icon name="info" :size="16" color="#f59e0b" />
            <text>{{ t('aiImport.formatHint') }}</text>
          </view>
          <text class="example-card__text">{{ t('aiImport.formatText') }}</text>
          <view class="example-card__example">
            <text class="example-card__example-label">{{ t('aiImport.formatExampleLabel') }}</text>
            <text class="example-card__example-code">{{ t('aiImport.formatExample') }}</text>
          </view>
        </view>

        <view class="btn-bar">
          <AppButton
            type="primary"
            size="lg"
            block
            gradient
            :disabled="!selectedFile"
            @click="startAnalysis"
          >
            {{ t('aiImport.startAnalyze') }}
          </AppButton>
        </view>
      </view>

      <!-- ===== 步骤2：AI 分析中 ===== -->
      <view v-show="step === 2" class="panel">
        <!-- 分析失败：可重试 -->
        <view v-if="analyzeFailed" class="analyzing-card analyzing-card--error">
          <ErrorState
            :text="t('aiImport.analyzeFailed')"
            :retry-text="t('aiImport.retry')"
            @retry="startAnalysis"
          />
        </view>

        <template v-else>
          <view class="analyzing-card">
            <view class="ai-spinner" />
            <text class="analyzing-card__title">{{ t('aiImport.analyzingTitle') }}</text>
            <text class="analyzing-card__desc">{{ t('aiImport.analyzingDesc') }}</text>
            <view class="ai-progress">
              <view class="ai-progress__bar">
                <view class="ai-progress__fill" :style="{ width: progress + '%' }" />
              </view>
              <text class="ai-progress__text">{{ progress }}%</text>
            </view>
          </view>

          <view class="ai-steps">
            <view
              v-for="(label, i) in aiSteps"
              :key="i"
              class="ai-step"
              :class="`ai-step--${aiStepStatus(i)}`"
            >
              <view class="ai-step__icon">
                <Icon
                  v-if="aiStepStatus(i) === 'done'"
                  name="check"
                  :size="7"
                  color="#10b981"
                />
                <view v-else class="ai-step__dot" />
              </view>
              <text class="ai-step__label">{{ label }}</text>
            </view>
          </view>
        </template>
      </view>

      <!-- ===== 步骤3：结果确认 ===== -->
      <view v-show="step === 3" class="panel">
        <!-- 成功摘要 + 重新识别 -->
        <view class="result-summary">
          <view class="result-summary__icon"><Icon name="check" :size="22" color="#ffffff" /></view>
          <view class="result-summary__text">
            <text class="result-summary__title">{{ t('aiImport.resultTitle') }}</text>
            <text class="result-summary__desc">
              {{ t('aiImport.resultDesc', { s: speakers.length, a: agendas.length }) }}
            </text>
          </view>
          <view
            class="result-summary__re"
            hover-class="result-summary__re--press"
            :hover-stay-time="80"
            @tap="reAnalyze"
          >
            <Icon name="exchange" :size="13" color="#065f46" />
            <text>{{ t('aiImport.reAnalyze') }}</text>
          </view>
        </view>

        <!-- 嘉宾列表（逐字段可编辑 + 逐项删除） -->
        <view class="result-section">
          <view class="result-section__title">
            <Icon name="users" :size="16" color="#10b981" />
            <text>{{ t('aiImport.sectionSpeakers', { n: speakers.length }) }}</text>
          </view>
          <view class="result-card">
            <view v-if="!speakers.length" class="result-empty">{{ t('aiImport.speakersEmpty') }}</view>
            <view
              v-for="(s, i) in speakers"
              :key="s.key"
              class="result-item"
            >
              <view class="result-avatar" :class="`result-avatar--${i % 4}`">{{ avatarChar(s.name) }}</view>
              <view class="result-item__info">
                <view class="result-field">
                  <text class="result-field__label">{{ t('aiImport.fieldName') }}</text>
                  <input v-model="s.name" class="edit-input edit-input--title" type="text" :maxlength="40" />
                </view>
                <view class="result-field">
                  <text class="result-field__label">{{ t('aiImport.fieldOrg') }}</text>
                  <input v-model="s.org" class="edit-input" type="text" :maxlength="60" />
                </view>
                <view class="result-field">
                  <text class="result-field__label">{{ t('aiImport.fieldPhone') }}</text>
                  <input
                    v-model="s.phone"
                    class="edit-input"
                    type="number"
                    :maxlength="11"
                    :placeholder="t('aiImport.contactPlaceholder')"
                    placeholder-class="edit-input__ph"
                  />
                </view>
                <view class="result-field">
                  <text class="result-field__label">{{ t('aiImport.fieldEmail') }}</text>
                  <input
                    v-model="s.email"
                    class="edit-input"
                    type="text"
                    :maxlength="60"
                    :placeholder="t('aiImport.contactPlaceholder')"
                    placeholder-class="edit-input__ph"
                  />
                </view>
                <view class="result-field">
                  <text class="result-field__label">{{ t('aiImport.fieldBio') }}</text>
                  <textarea v-model="s.bio" class="edit-textarea" :maxlength="300" auto-height />
                </view>
                <view v-if="hasContact(s)" class="account-hint">{{ t('aiImport.accountHint') }}</view>
              </view>
              <view
                class="result-item__remove"
                hover-class="result-item__remove--press"
                :hover-stay-time="80"
                @tap="removeSpeaker(s.key)"
              >
                <Icon name="close" :size="14" color="#9ca3af" />
              </view>
            </view>
          </view>
        </view>

        <!-- 议程列表（逐字段可编辑 + 逐项删除） -->
        <view class="result-section">
          <view class="result-section__title">
            <Icon name="calendar" :size="16" color="#2563eb" />
            <text>{{ t('aiImport.sectionAgendas', { n: agendas.length }) }}</text>
          </view>
          <view class="result-card">
            <view v-if="!agendas.length" class="result-empty">{{ t('aiImport.agendasEmpty') }}</view>
            <view
              v-for="a in agendas"
              :key="a.key"
              class="agenda-item"
            >
              <view class="agenda-item__grid">
                <view class="result-field">
                  <text class="result-field__label">{{ t('aiImport.fieldTime') }}</text>
                  <input v-model="a.time" class="edit-input" type="text" :maxlength="40" />
                </view>
                <view class="result-field result-field--type">
                  <text class="result-field__label">{{ t('aiImport.fieldType') }}</text>
                  <view
                    class="edit-select"
                    hover-class="edit-select--press"
                    :hover-stay-time="80"
                    @tap="openTypePicker(a.key)"
                  >
                    <text class="edit-select__value">{{ categoryLabel(a) }}</text>
                    <Icon name="arrowDown" :size="14" color="#9ca3af" />
                  </view>
                </view>
              </view>
              <view class="result-field">
                <text class="result-field__label">{{ t('aiImport.fieldAgendaTitle') }}</text>
                <input v-model="a.title" class="edit-input edit-input--title" type="text" :maxlength="60" />
              </view>
              <view class="result-field">
                <text class="result-field__label">{{ t('aiImport.fieldAgendaSpeaker') }}</text>
                <input v-model="a.speakerText" class="edit-input" type="text" :maxlength="80" />
              </view>
              <view
                class="agenda-item__remove"
                hover-class="result-item__remove--press"
                :hover-stay-time="80"
                @tap="removeAgenda(a.key)"
              >
                <Icon name="close" :size="14" color="#9ca3af" />
              </view>
            </view>
          </view>
        </view>

        <!-- 编辑提示 -->
        <view class="edit-hint">
          <Icon name="info" :size="16" color="#f59e0b" />
          <text class="edit-hint__text">{{ t('aiImport.editHint') }}</text>
        </view>

        <!-- 底部双按钮：取消 / 确认导入 -->
        <view class="btn-row">
          <view class="btn-row__cancel">
            <AppButton type="ghost" size="lg" block @click="goBack">{{ t('aiImport.cancel') }}</AppButton>
          </view>
          <view class="btn-row__confirm">
            <AppButton type="primary" size="lg" block gradient :loading="confirming" @click="onConfirm">
              {{ t('aiImport.confirmImport') }}
            </AppButton>
          </view>
        </view>
      </view>
    </template>

    <!-- 议程类型选择（共用 ActionSheet，多行驱动） -->
    <ActionSheet
      :visible="typePickerKey !== null"
      :options="typeOptions"
      :title="t('aiImport.fieldType')"
      :cancel-text="t('aiImport.cancel')"
      @update:visible="(v: boolean) => { if (!v) typePickerKey = null }"
      @select="onTypeSelect"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
/* 嘉宾首字母头像渐变（原型逐项装饰色，无全局 token → 组件内具名常量循环，沿用 quickNav 取舍） */
$av-0: linear-gradient(135deg, #4f46e5, #7c3aed);
$av-1: linear-gradient(135deg, #2563eb, #3b82f6);
$av-2: linear-gradient(135deg, #10b981, #059669);
$av-3: linear-gradient(135deg, #f59e0b, #ef4444);
/* 结果成功摘要 浅绿渐变 / 深绿文字（原型 result-summary，无对应 token → 组件内具名常量） */
$summary-bg: linear-gradient(135deg, #ecfdf5, #d1fae5);
$summary-text: #065f46;

.aii {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-6});

  &__loading {
    padding: $space-5 $page-padding 0;
  }
}

/* ───────── 步骤指示器（原型 .steps / .step-dot / .step-line / .step-labels） ───────── */
.steps {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: $space-4 $space-4 $space-2;
}

.step-dot {
  flex-shrink: 0;
  width: rpx(28);
  height: rpx(28);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  @include text($fs-caption, 1, $fw-bold, $color-text-tertiary);
  transition: background $motion-base $ease-standard, color $motion-base $ease-standard;

  &--active {
    background: $gradient-brand;
    color: $color-text-inverse;
  }

  &--done {
    background: $color-success;
    color: $color-text-inverse;
  }

  &--pending {
    background: $color-divider;
    color: $color-text-tertiary;
  }
}

.step-line {
  width: rpx(40);
  height: rpx(2);
  background: $color-divider;
  transition: background $motion-base $ease-standard;

  &.is-done {
    background: $color-success;
  }
}

.step-labels {
  display: flex;
  justify-content: space-between;
  padding: 0 rpx(30) $space-3;
}

.step-label {
  width: rpx(60);
  text-align: center;
  @include text($fs-caption, 1.2, $fw-regular, $color-text-tertiary);

  &.is-active {
    color: $color-brand-primary;
    font-weight: $fw-semibold;
  }
}

.panel {
  /* 面板容器：v-show 切换（保留各自状态） */
}

/* ───────── 步骤1：上传 ───────── */
.upload-card {
  @include card;
  margin: 0 $space-4;
  overflow: hidden;
}

.upload-zone {
  margin: $space-4;
  padding: $space-10 $space-5;
  border: rpx(2) dashed $color-divider;
  border-radius: $radius-md;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  transition: border-color $motion-base $ease-standard, background $motion-base $ease-standard;

  &--press {
    border-color: $color-brand-primary;
    background: rgba($color-brand-primary, 0.04);
  }

  &__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(48);
    height: rpx(48);
    margin-bottom: $space-3;
    border-radius: $radius-md;
    background: rgba($color-brand-primary, 0.1);
  }

  &__title {
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
    margin-bottom: $space-2;
  }

  &__hint {
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
  }
}

.upload-formats {
  display: flex;
  gap: $space-2;
  margin: 0 $space-4 $space-4;
}

.format-tag {
  padding: rpx(4) $space-3;
  border-radius: $radius-sm;
  background: $color-bg-page;
  @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
}

/* 已选文件（原型 .file-selected：浅绿底 + 绿描边） */
.file-selected {
  display: flex;
  align-items: center;
  gap: $space-3;
  margin: $space-4;
  padding: $space-3 $space-4;
  border-radius: $radius-md;
  border: $border-width solid rgba($color-success, 0.35);
  background: rgba($color-success, 0.06);

  &__icon {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(40);
    height: rpx(40);
    border-radius: $radius-sm;
    background: #2563eb;
  }

  &__info {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: rpx(2);
  }

  &__name {
    @include text($fs-body, 1.3, $fw-semibold, $color-text-title);
    @include ellipsis;
  }

  &__size {
    @include text($fs-caption, 1.2, $fw-regular, $color-text-secondary);
  }

  &__remove {
    flex-shrink: 0;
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
}

/* 文档格式建议卡 */
.example-card {
  @include card;
  margin: $space-3 $space-4 0;
  padding: $space-4;

  &__title {
    display: flex;
    align-items: center;
    gap: $space-2;
    margin-bottom: $space-2;
    @include text($fs-body, 1.4, $fw-semibold, $color-text-title);
  }

  &__text {
    display: block;
    white-space: pre-line;
    @include text($fs-caption, 1.7, $fw-regular, $color-text-secondary);
  }

  &__example {
    margin-top: $space-2;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
  }

  &__example-code {
    padding: rpx(2) $space-2;
    border-radius: rpx(6);
    background: $color-bg-page;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-secondary);
  }
}

.btn-bar {
  margin: $space-4 $space-4 0;
}

/* ───────── 步骤2：分析中 ───────── */
.analyzing-card {
  @include card;
  margin: 0 $space-4;
  padding: $space-10 $space-5;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;

  &--error {
    padding: $space-6 $space-4;
  }

  &__title {
    @include text($fs-h3, 1.4, $fw-bold, $color-text-title);
    margin-bottom: $space-2;
  }

  &__desc {
    @include text($fs-body, 1.6, $fw-regular, $color-text-tertiary);
  }
}

.ai-spinner {
  width: rpx(64);
  height: rpx(64);
  margin-bottom: $space-5;
  border-radius: 50%;
  border: rpx(6) solid rgba($color-brand-primary, 0.15);
  border-top-color: $color-brand-primary;
  animation: ai-spin 1s linear infinite;
}
@keyframes ai-spin {
  to {
    transform: rotate(360deg);
  }
}

.ai-progress {
  width: rpx(200);
  margin-top: $space-5;

  &__bar {
    height: rpx(4);
    border-radius: rpx(2);
    background: $color-divider;
    overflow: hidden;
  }

  &__fill {
    height: 100%;
    border-radius: rpx(2);
    background: $gradient-brand;
    transition: width $motion-base $ease-standard;
  }

  &__text {
    display: block;
    margin-top: $space-2;
    @include text($fs-caption, 1.2, $fw-regular, $color-text-tertiary);
  }
}

.ai-steps {
  margin: $space-6 $space-4 0;
}

.ai-step {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 0;

  &__icon {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(20);
    height: rpx(20);
    border-radius: 50%;
    background: $color-bg-page;
  }

  &__dot {
    width: rpx(6);
    height: rpx(6);
    border-radius: 50%;
    background: $color-text-tertiary;
  }

  &__label {
    @include text($fs-body, 1.4, $fw-regular, $color-text-tertiary);
  }

  &--active {
    .ai-step__icon {
      background: rgba($color-brand-primary, 0.1);
    }
    .ai-step__dot {
      background: $color-brand-primary;
    }
    .ai-step__label {
      color: $color-text-title;
      font-weight: $fw-medium;
    }
  }

  &--done {
    .ai-step__icon {
      background: rgba($color-success, 0.1);
    }
    .ai-step__label {
      color: $color-success;
    }
  }
}

/* ───────── 步骤3：结果确认 ───────── */
.result-summary {
  display: flex;
  align-items: center;
  gap: $space-3;
  margin: 0 $space-4;
  padding: $space-4;
  border-radius: $radius-md;
  background: $summary-bg;

  &__icon {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(44);
    height: rpx(44);
    border-radius: 50%;
    background: $color-success;
  }

  &__text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: rpx(3);
  }

  &__title {
    @include text($fs-h3, 1.3, $fw-bold, $summary-text);
  }

  &__desc {
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  &__re {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    gap: rpx(4);
    padding: rpx(6) $space-3;
    border-radius: $radius-pill;
    background: rgba(255, 255, 255, 0.7);
    @include text($fs-caption, 1, $fw-medium, $summary-text);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.6;
    }
  }
}

.result-section {
  margin: $space-3 $space-4 0;

  &__title {
    display: flex;
    align-items: center;
    gap: $space-2;
    padding: $space-2 0;
    @include text($fs-body, 1.4, $fw-semibold, $color-text-title);
  }
}

.result-card {
  @include card;
  overflow: hidden;
}

.result-empty {
  padding: $space-5 $space-4;
  text-align: center;
  @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
}

.result-item {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: $space-3;
  padding: $space-3 $space-4;
  border-bottom: $hairline;

  &:last-child {
    border-bottom: none;
  }

  &__info {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: $space-2;
  }

  &__remove {
    position: absolute;
    top: $space-2;
    right: $space-2;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(28);
    height: rpx(28);
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.5;
    }
  }
}

.result-avatar {
  flex-shrink: 0;
  width: rpx(36);
  height: rpx(36);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  @include text($fs-body, 1, $fw-bold, $color-text-inverse);

  &--0 {
    background: $av-0;
  }
  &--1 {
    background: $av-1;
  }
  &--2 {
    background: $av-2;
  }
  &--3 {
    background: $av-3;
  }
}

.result-field {
  display: flex;
  flex-direction: column;
  gap: rpx(4);

  &--type {
    width: rpx(110);
    flex-shrink: 0;
  }

  &__label {
    @include text($fs-caption, 1.2, $fw-semibold, $color-text-tertiary);
  }
}

.edit-input {
  width: 100%;
  height: rpx(38);
  padding: 0 $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  @include text($fs-body, 1.4, $fw-regular, $color-text-title);

  &--title {
    font-weight: $fw-bold;
  }

  &__ph {
    color: $color-text-tertiary;
  }
}

.edit-textarea {
  width: 100%;
  min-height: rpx(72);
  padding: $space-2 $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  box-sizing: border-box;
  @include text($fs-body, 1.5, $fw-regular, $color-text-title);
}

.edit-select {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-1;
  height: rpx(38);
  padding: 0 $space-2 0 $space-3;
  border: $border-width solid $color-divider;
  border-radius: $radius-sm;
  background: $color-surface;
  transition: opacity $motion-fast $ease-standard;

  &--press {
    opacity: 0.7;
  }

  &__value {
    flex: 1;
    min-width: 0;
    @include text($fs-body, 1.4, $fw-regular, $color-text-title);
    @include ellipsis;
  }
}

.account-hint {
  padding: $space-2 $space-3;
  border-radius: $radius-sm;
  background: rgba($color-brand-primary, 0.06);
  @include text($fs-caption, 1.5, $fw-regular, $color-brand-primary);
}

.agenda-item {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: $space-2;
  padding: $space-3 $space-4;
  border-bottom: $hairline;

  &:last-child {
    border-bottom: none;
  }

  &__grid {
    display: flex;
    gap: $space-3;
  }

  &__grid .result-field:first-child {
    flex: 1;
    min-width: 0;
  }

  &__remove {
    position: absolute;
    top: $space-2;
    right: $space-2;
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(28);
    height: rpx(28);
    z-index: $z-base;
  }
}

/* 编辑提示（原型 .edit-hint：暖色提示条） */
.edit-hint {
  display: flex;
  align-items: flex-start;
  gap: $space-2;
  margin: $space-3 $space-4 0;
  padding: $space-3;
  border-radius: $radius-sm;
  border: $border-width solid rgba($color-warning, 0.35);
  background: rgba($color-warning, 0.08);

  &__text {
    flex: 1;
    @include text($fs-caption, 1.6, $fw-regular, darken($color-warning, 18%));
  }
}

/* 底部双按钮（原型 .btn-row：取消 flex 1 + 确认导入 flex 1.5；in-flow 非固定） */
.btn-row {
  display: flex;
  gap: $space-3;
  margin: $space-4;

  &__cancel {
    flex: 1;
  }

  &__confirm {
    flex: 1.5;
  }
}
</style>
