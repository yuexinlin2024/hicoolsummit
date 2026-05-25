<!--
  HICOOL 2026 · InlineError —— 字段内联错误（草案 v0.1）
  实现 docs/design-system-spec.md §3：错误在字段下方页面内提示，禁用浏览器原生弹窗。
  通常由 FormField 内置，也可单独使用。
-->
<template>
  <view v-if="message" class="inline-error">
    <text class="inline-error__text">{{ message }}</text>
  </view>
</template>

<script setup lang="ts">
interface Props {
  message?: string
}

withDefaults(defineProps<Props>(), {
  message: '',
})
</script>

<style lang="scss" scoped>
.inline-error {
  margin-top: $space-1;

  &__text {
    @include text($fs-caption, $lh-caption, $fw-regular, $color-error);
  }
}
</style>
