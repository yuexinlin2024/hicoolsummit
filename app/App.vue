<script setup lang="ts">
import { onLaunch, onShow, onError } from '@dcloudio/uni-app'

// 应用级生命周期（uni-app）。App.vue 不渲染模板，仅承载全局逻辑与全局样式。
onLaunch(() => {
  // 预留：读取本地登录态、初始化埋点等
})

onShow(() => {})

onError((err) => {
  // 预留：全局错误上报
  console.error('[App onError]', err)
})
</script>

<style>
/* 图标字体（本地 @font-face，Remix Icon 语言）——全局只引一次。详见 docs/icon-system.md */
@import './static/iconfont/iconfont.css';
</style>

<style lang="scss">
/* 全局重置、页面底色、运行时 CSS 变量（票种主题）。uni.scss 已被自动注入，可直接用 $token。 */
@import './styles/global.scss';
</style>
