<!--
  HICOOL 2026 · AI 峰会助手会话页（US-029）

  原型基线：E:\AI\summit_html_codex\ai-assistant.html —— 逐区块 1:1 还原：
   - 顶栏：品牌渐变 AppNavBar + 标题「AI 峰会助手」（原型右侧三点为装饰无功能 → 按既有约定不渲染）。
   - 聊天区：AI 欢迎卡片（机器人头像 + 标题 + 说明）+ 4 个快捷问题按钮（图标 + 文案）。
   - 消息：用户/AI 气泡（头像 + 气泡）；AI 回复前显「打字中」三点跳动；自动滚到底部。
   - 底部输入栏：圆角输入框 + 渐变圆形发送按钮；回车 / 点发送均可发送。

  AI 助手后端为 PRD Open Question（本期不臆造后端 story）→ 会话为前端纯演示：
  快捷问题点击发送并返回预设答案，自由输入返回默认回复（数据见 @/data/assistant）。
  纯静态 + 交互内容，无异步列表加载 → 无骨架/空/错三态（同 US-021 法律页口径，
  欢迎卡片 + 快捷问题即「空会话」初始态）。

  custom 导航（pages.json navigationStyle:custom），AppNavBar 自绘顶栏。
-->
<template>
  <view class="assistant">
    <AppNavBar :title="t('assistant.navTitle')" />

    <scroll-view
      class="assistant__chat"
      scroll-y
      :scroll-into-view="scrollIntoId"
      :scroll-with-animation="true"
    >
      <!-- AI 欢迎卡片 -->
      <view class="welcome">
        <view class="welcome__avatar">
          <Icon name="robot" :size="30" color="#ffffff" />
        </view>
        <text class="welcome__title">{{ t('assistant.welcomeTitle') }}</text>
        <text class="welcome__desc">{{ t('assistant.welcomeDesc') }}</text>
      </view>

      <!-- 快捷问题（发送首条消息后隐藏） -->
      <view v-if="showQuick" class="quick">
        <view
          v-for="q in quickQuestions"
          :key="q.id"
          class="quick__btn"
          hover-class="quick__btn--active"
          :hover-stay-time="60"
          @tap="onQuick(q)"
        >
          <Icon :name="q.icon" :size="16" :color="BRAND_COLOR" />
          <text class="quick__text">{{ pickText(q.question, lang) }}</text>
        </view>
      </view>

      <!-- 消息气泡 -->
      <view
        v-for="m in messages"
        :key="m.id"
        class="msg"
        :class="{ 'msg--user': m.role === 'user' }"
      >
        <view
          class="msg__avatar"
          :class="m.role === 'user' ? 'msg__avatar--me' : 'msg__avatar--ai'"
        >
          <Icon v-if="m.role === 'ai'" name="robot" :size="18" color="#ffffff" />
          <Icon v-else name="mine" :size="16" :color="BRAND_COLOR" />
        </view>
        <view class="msg__bubble" :class="`msg__bubble--${m.role}`">
          <!-- 打字中：三点跳动 -->
          <view v-if="m.typing" class="typing">
            <view class="typing__dot" />
            <view class="typing__dot" />
            <view class="typing__dot" />
          </view>
          <text v-else class="msg__text">{{ m.text }}</text>
        </view>
      </view>

      <!-- 底部锚点：自动滚动到底（scroll-into-view 目标） -->
      <view id="assistant-bottom" class="assistant__anchor" />
    </scroll-view>

    <!-- 底部输入栏 -->
    <view class="input-bar">
      <view class="input-bar__wrap">
        <input
          v-model="inputText"
          class="input-bar__input"
          type="text"
          :placeholder="t('assistant.inputPlaceholder')"
          confirm-type="send"
          :adjust-position="true"
          @confirm="onSend"
        />
      </view>
      <view
        class="input-bar__send"
        hover-class="input-bar__send--active"
        :hover-stay-time="60"
        @tap="onSend"
      >
        <Icon name="send" :size="18" color="#ffffff" />
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppNavBar from '@/components/AppNavBar.vue'
import Icon from '@/components/Icon.vue'
import { pickText } from '@/utils/lang'
import {
  ASSISTANT_DEFAULT_REPLY,
  ASSISTANT_QUICK_QUESTIONS,
  type AssistantQuickQuestion,
} from '@/data/assistant'
import type { Lang } from '@/types'

/** 品牌主色（用于图标着色，等价 token $color-brand-primary；Icon 的 color prop 走运行时值）。 */
const BRAND_COLOR = '#4f46e5'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const quickQuestions = ASSISTANT_QUICK_QUESTIONS

interface ChatMsg {
  id: number
  role: 'user' | 'ai'
  text: string
  /** AI「打字中」占位（渲染三点跳动而非文本）。 */
  typing?: boolean
}

const messages = ref<ChatMsg[]>([])
const showQuick = ref(true)
const inputText = ref('')
const scrollIntoId = ref('')

let seq = 0
let replyTimer: ReturnType<typeof setTimeout> | null = null

/** 滚动到底部：先清空再设目标 id，强制 scroll-into-view 重新触发。 */
function scrollToBottom(): void {
  scrollIntoId.value = ''
  nextTick(() => {
    scrollIntoId.value = 'assistant-bottom'
  })
}

/** 追加一条消息（不可变更新），返回其 id。 */
function pushMsg(role: ChatMsg['role'], text: string, typing = false): number {
  const id = (seq += 1)
  messages.value = [...messages.value, { id, role, text, typing }]
  scrollToBottom()
  return id
}

/**
 * 发送一条用户消息并模拟 AI 回复。
 * presetAnswer 存在（快捷问题）则用之，否则用默认回复。
 */
function send(text: string, presetAnswer?: string): void {
  const value = text.trim()
  if (!value) return

  showQuick.value = false
  pushMsg('user', value)
  inputText.value = ''

  // 打字中占位
  const typingId = pushMsg('ai', '', true)

  if (replyTimer) clearTimeout(replyTimer)
  replyTimer = setTimeout(
    () => {
      const reply = presetAnswer ?? pickText(ASSISTANT_DEFAULT_REPLY, lang.value)
      // 移除打字中占位 + 追加真实回复（不可变更新）
      messages.value = messages.value
        .filter((m) => m.id !== typingId)
        .concat({ id: (seq += 1), role: 'ai', text: reply })
      scrollToBottom()
    },
    1200 + Math.random() * 800,
  )
}

function onQuick(q: AssistantQuickQuestion): void {
  send(pickText(q.question, lang.value), pickText(q.answer, lang.value))
}

function onSend(): void {
  send(inputText.value)
}

onUnmounted(() => {
  if (replyTimer) clearTimeout(replyTimer)
})
</script>

<style lang="scss" scoped>
.assistant {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: $color-bg-page;

  /* 聊天区：占满中部、可滚动 */
  &__chat {
    flex: 1;
    min-height: 0;
    box-sizing: border-box;
    padding: $space-4 $page-padding $space-3;
  }

  &__anchor {
    width: 100%;
    height: 1px;
  }
}

/* AI 欢迎卡片 */
.welcome {
  @include card;
  border-radius: $radius-lg;
  padding: $space-5 $space-4;
  text-align: center;
  margin-bottom: $space-4;

  &__avatar {
    width: rpx(60);
    height: rpx(60);
    border-radius: $radius-pill;
    background: $gradient-brand;
    margin: 0 auto $space-3;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__title {
    display: block;
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
    margin-bottom: $space-1;
  }

  &__desc {
    display: block;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);
  }
}

/* 快捷问题 */
.quick {
  display: flex;
  flex-direction: column;
  gap: $space-2;
  margin-bottom: $space-4;

  &__btn {
    @include pressable;
    display: flex;
    align-items: center;
    gap: $space-2;
    background: $color-surface;
    border: $border-width solid $color-divider;
    border-radius: $radius-md;
    padding: $space-3 $space-4;

    &--active {
      background: $color-bg-subtle;
      border-color: $color-brand-primary;
    }
  }

  &__text {
    flex: 1;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  }
}

/* 消息气泡 */
.msg {
  display: flex;
  align-items: flex-start;
  gap: $space-2;
  margin-bottom: $space-3;

  &--user {
    flex-direction: row-reverse;
  }

  &__avatar {
    flex-shrink: 0;
    width: rpx(32);
    height: rpx(32);
    border-radius: $radius-pill;
    display: flex;
    align-items: center;
    justify-content: center;

    &--ai {
      background: $gradient-brand;
    }

    &--me {
      /* 浅品牌色底（原型 rgba(79,70,229,0.12)） */
      background: rgba($color-brand-primary, 0.12);
    }
  }

  &__bubble {
    max-width: 75%;
    padding: $space-3 $space-4;
    border-radius: $radius-lg;

    /* AI：白底左下角收口 */
    &--ai {
      background: $color-surface;
      border-bottom-left-radius: $radius-sm;
      box-shadow: $elev-1;
    }

    /* 用户：品牌渐变右下角收口 */
    &--user {
      background: $gradient-brand;
      border-bottom-right-radius: $radius-sm;
    }
  }

  &__text {
    @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
    /* 保留预设回复里的换行 \n */
    white-space: pre-wrap;
    word-break: break-word;
  }

  &--user &__bubble &__text {
    color: $color-text-inverse;
  }
}

/* 打字中：三点跳动（仅 transform，四端一致） */
.typing {
  display: flex;
  align-items: center;
  gap: rpx(4);
  padding: rpx(4) 0;

  &__dot {
    width: rpx(6);
    height: rpx(6);
    border-radius: $radius-pill;
    background: $color-text-tertiary;
    animation: typingBounce 1.2s $ease-standard infinite;

    &:nth-child(2) {
      animation-delay: 0.2s;
    }

    &:nth-child(3) {
      animation-delay: 0.4s;
    }
  }
}

@keyframes typingBounce {
  0%,
  60%,
  100% {
    transform: translateY(0);
  }
  30% {
    transform: translateY(rpx(-6));
  }
}

/* 底部输入栏 */
.input-bar {
  flex-shrink: 0;
  display: flex;
  align-items: center;
  gap: $space-3;
  background: $color-surface;
  border-top: $hairline;
  padding: $space-3 $page-padding;
  padding-bottom: calc(#{$space-3} + env(safe-area-inset-bottom));

  &__wrap {
    flex: 1;
    display: flex;
    align-items: center;
    background: $color-bg-page;
    border-radius: $radius-pill;
    padding: 0 $space-4;
    height: rpx(40);
  }

  &__input {
    flex: 1;
    height: rpx(40);
    background: transparent;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-title);
  }

  &__send {
    @include pressable;
    flex-shrink: 0;
    width: rpx(40);
    height: rpx(40);
    border-radius: $radius-pill;
    background: $gradient-brand;
    display: flex;
    align-items: center;
    justify-content: center;

    &--active {
      opacity: 0.85;
    }
  }
}
</style>
