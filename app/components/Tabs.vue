<!--
  HICOOL 2026 · Tabs —— 文字选项卡（草案 v0.1）
  实现 docs/design-system-spec.md §3：选中态用品牌色 + 下划线；切换有过渡。
  受控：v-model 绑定当前 key。
  用法：
    <Tabs v-model="tab" :tabs="[{ key:'info', label:'展商信息' }, { key:'act', label:'现场活动' }]" />
-->
<template>
  <view class="tabs">
    <view
      v-for="item in tabs"
      :key="item.key"
      class="tabs__item"
      :class="{ 'is-active': item.key === modelValue }"
      hover-class="tabs__item--press"
      :hover-stay-time="80"
      @tap="select(item.key)"
    >
      <text class="tabs__label">{{ item.label }}</text>
      <view class="tabs__underline" />
    </view>
  </view>
</template>

<script setup lang="ts">
export interface TabItem {
  key: string
  label: string
}

interface Props {
  modelValue: string
  tabs: TabItem[]
}

defineProps<Props>()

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
.tabs {
  display: flex;
  align-items: stretch;
  border-bottom: $hairline;

  &__item {
    position: relative;
    flex: 1;
    height: rpx(44);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: transform $motion-fast $ease-standard;

    &--press {
      transform: scale(0.98);
    }

    &.is-active {
      .tabs__label {
        color: $color-brand-primary;
        font-weight: $fw-semibold;
      }
      .tabs__underline {
        opacity: 1;
        transform: scaleX(1);
      }
    }
  }

  &__label {
    @include text($fs-body, 1, $fw-regular, $color-text-secondary);
    transition: color $motion-fast $ease-standard;
  }

  &__underline {
    position: absolute;
    left: 50%;
    bottom: 0;
    width: rpx(40);
    height: rpx(3);
    margin-left: rpx(-20);
    border-radius: $radius-pill;
    background: $color-brand-primary;
    opacity: 0;
    transform: scaleX(0.4);
    transition: opacity $motion-fast $ease-standard, transform $motion-base $ease-standard;
  }
}
</style>
