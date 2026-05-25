<script setup lang="ts">
/**
 * 必须渲染在 NConfigProvider + 各 Provider 内部：把 useMessage/useDialog/useNotification/useLoadingBar
 * 注入到 @/utils/naive 注册表，供请求层/路由守卫等组件外上下文使用（单实例，与组件内一致）。
 */
import { useMessage, useDialog, useNotification, useLoadingBar } from 'naive-ui'
import { registerNaiveApis } from '@/utils/naive'

registerNaiveApis({
  message: useMessage(),
  dialog: useDialog(),
  notification: useNotification(),
  loadingBar: useLoadingBar(),
})
</script>

<template>
  <slot />
</template>
