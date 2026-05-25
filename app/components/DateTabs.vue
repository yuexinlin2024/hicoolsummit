<!--
  HICOOL 2026 · DateTabs —— 横向日期选项卡（草案 v0.1）
  实现 docs/design-system-spec.md §3：日程/我的日程按日期切换；选中态品牌色。
  受控：v-model 绑定当前日期 key。
  变体（variant）：
   - "pill"（默认）：横向可滚动 + 选中填充胶囊（多日期场景）。
   - "underline"：满宽等分 + 底部指示条（日程/我的日程 1-3 天，1:1 还原 schedule.html .date-tabs）。
  用法：
    <DateTabs v-model="day" :days="[{ key:'2026-09-20', label:'9月20日', sub:'周日' }]" />
    <DateTabs v-model="day" variant="underline" :days="days" />
-->
<template>
  <!-- underline：满宽等分 + 底部指示条（1-3 天日程） -->
  <view v-if="variant === 'underline'" class="date-tabs date-tabs--underline">
    <view
      v-for="d in days"
      :key="d.key"
      class="date-tabs__cell"
      :class="{ 'is-active': d.key === modelValue }"
      hover-class="date-tabs__cell--press"
      :hover-stay-time="80"
      @tap="select(d.key)"
    >
      <text class="date-tabs__cell-label">{{ d.label }}</text>
      <text v-if="d.sub" class="date-tabs__cell-sub">{{ d.sub }}</text>
    </view>
  </view>

  <!-- pill（默认）：横向滚动 + 填充胶囊 -->
  <scroll-view v-else class="date-tabs" scroll-x :show-scrollbar="false" enable-flex>
    <view class="date-tabs__track">
      <view
        v-for="d in days"
        :key="d.key"
        class="date-tabs__item"
        :class="{ 'is-active': d.key === modelValue }"
        hover-class="date-tabs__item--press"
        :hover-stay-time="80"
        @tap="select(d.key)"
      >
        <text class="date-tabs__label">{{ d.label }}</text>
        <text v-if="d.sub" class="date-tabs__sub">{{ d.sub }}</text>
      </view>
    </view>
  </scroll-view>
</template>

<script setup lang="ts">
export interface DateTabItem {
  key: string
  label: string
  sub?: string
}

interface Props {
  modelValue: string
  days: DateTabItem[]
  /** pill=滚动填充胶囊（默认）；underline=满宽等分 + 底部指示条 */
  variant?: 'pill' | 'underline'
}

withDefaults(defineProps<Props>(), {
  variant: 'pill',
})

const emit = defineEmits<{
  (e: 'update:modelValue', key: string): void
  (e: 'change', key: string): void
}>()

function select(key: string) {
  emit('update:modelValue', key)
  emit('change', key)
}
</script>

<style lang="scss" scoped>
.date-tabs {
  width: 100%;
  white-space: nowrap;

  &__track {
    display: flex;
    gap: $space-2;
    padding: $space-2 0;
  }

  &__item {
    flex-shrink: 0;
    min-width: rpx(64);
    padding: $space-2 $space-3;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: rpx(2);
    border-radius: $radius-md;
    background: $color-surface;
    transition: transform $motion-fast $ease-standard, background-color $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }

    &.is-active {
      background: $color-brand-primary;

      .date-tabs__label,
      .date-tabs__sub {
        color: $color-text-inverse;
      }
    }
  }

  &__label {
    @include text($fs-body, 1.2, $fw-semibold, $color-text-title);
  }

  &__sub {
    @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
  }

  /* ── underline 变体（schedule.html .date-tabs / .date-tab） ── */
  &--underline {
    display: flex;
    padding: 0 $space-1;
  }

  &__cell {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: rpx(3);
    padding: $space-2 0;
    border-bottom: rpx(3) solid transparent;
    transition: border-color $motion-fast $ease-standard, opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.7;
    }

    &.is-active {
      border-bottom-color: $color-brand-primary;

      .date-tabs__cell-label {
        color: $color-brand-primary;
        font-weight: $fw-bold;
      }

      .date-tabs__cell-sub {
        color: $color-brand-primary;
      }
    }
  }

  &__cell-label {
    @include text($fs-h3, 1, $fw-medium, $color-text-title);
  }

  &__cell-sub {
    @include text($fs-caption, 1, $fw-regular, $color-text-tertiary);
  }
}
</style>
