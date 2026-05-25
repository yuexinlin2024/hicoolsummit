<!--
  HICOOL 2026 · FilterChips —— 筛选标签组（草案 v0.1）
  实现 docs/design-system-spec.md §3：选中态品牌色；支持单选/多选；切换有过渡。
  受控：单选 v-model 为 string；多选为 string[]（传 :multiple）。
  扩展（US-033 日程分舞台筛选）：
   - allowDeselect：单选模式下再次点击已选项可取消（emit ''），实现「全部」回退。
   - collapsible：超出 2 行折叠 + 「展开全部 / 收起」切换（1:1 还原 schedule.html .filter-chips/.filter-expand）。
  用法：
    <FilterChips v-model="cat" :options="cats" />                              单选
    <FilterChips v-model="ids" multiple :options="cats" />                     多选
    <FilterChips v-model="stage" :options="stages" allow-deselect collapsible
      :expand-label="..." :collapse-label="..." />                            单选 + 取消 + 折叠
-->
<template>
  <view class="filter-chips">
    <view class="filter-chips__list" :class="{ 'is-collapsed': collapsible && !expanded }">
      <view
        v-for="opt in options"
        :key="opt.value"
        class="filter-chips__chip"
        :class="{ 'is-active': isActive(opt.value) }"
        hover-class="filter-chips__chip--press"
        :hover-stay-time="80"
        @tap="toggle(opt.value)"
      >
        <text class="filter-chips__label">{{ opt.label }}</text>
      </view>
    </view>

    <view
      v-if="collapsible"
      class="filter-chips__toggle"
      hover-class="filter-chips__toggle--press"
      :hover-stay-time="80"
      @tap="expanded = !expanded"
    >
      <text class="filter-chips__toggle-text">{{ expanded ? collapseLabel : expandLabel }}</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'

export interface ChipOption {
  label: string
  value: string
}

interface Props {
  modelValue: string | string[]
  options: ChipOption[]
  multiple?: boolean
  /** 单选模式下再次点击已选项时取消选择（emit ''） */
  allowDeselect?: boolean
  /** 是否可展开收起（折叠到 ~2 行 + 切换按钮） */
  collapsible?: boolean
  /** 折叠时的展开文案（页面传本地化文案，含数量） */
  expandLabel?: string
  /** 展开时的收起文案 */
  collapseLabel?: string
}

const props = withDefaults(defineProps<Props>(), {
  multiple: false,
  allowDeselect: false,
  collapsible: false,
  expandLabel: '',
  collapseLabel: '',
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: string | string[]): void
  (e: 'change', value: string | string[]): void
}>()

const expanded = ref(false)

function isActive(value: string): boolean {
  return Array.isArray(props.modelValue)
    ? props.modelValue.includes(value)
    : props.modelValue === value
}

function toggle(value: string) {
  if (props.multiple && Array.isArray(props.modelValue)) {
    const next = props.modelValue.includes(value)
      ? props.modelValue.filter((v) => v !== value)
      : [...props.modelValue, value]
    emit('update:modelValue', next)
    emit('change', next)
  } else {
    const next = props.allowDeselect && props.modelValue === value ? '' : value
    emit('update:modelValue', next)
    emit('change', next)
  }
}
</script>

<style lang="scss" scoped>
.filter-chips {
  display: flex;
  flex-direction: column;

  &__list {
    display: flex;
    flex-wrap: wrap;
    gap: $space-2;
    max-height: rpx(900);
    overflow: hidden;
    transition: max-height $motion-slow $ease-standard;

    /* 折叠态：约 2 行（1:1 还原原型 .filter-chips max-height:72px） */
    &.is-collapsed {
      max-height: rpx(72);
    }
  }

  &__chip {
    padding: $space-1 $space-3;
    border-radius: $radius-pill;
    background: $color-surface;
    border: $border-width solid $color-divider;
    transition: transform $motion-fast $ease-standard, background-color $motion-fast $ease-standard,
      border-color $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }

    &.is-active {
      background: $color-brand-primary;
      border-color: $color-brand-primary;

      .filter-chips__label {
        color: $color-text-inverse;
        font-weight: $fw-medium;
      }
    }
  }

  &__label {
    @include text($fs-caption, 1.5, $fw-regular, $color-text-secondary);
  }

  &__toggle {
    margin-top: $space-2;
    align-self: center;
    padding: $space-1 $space-3;

    &--press {
      opacity: 0.7;
    }
  }

  &__toggle-text {
    @include text($fs-caption, 1.5, $fw-medium, $color-brand-primary);
  }
}
</style>
