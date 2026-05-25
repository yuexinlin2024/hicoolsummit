import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import Icons from 'unplugin-icons/vite'
import path from 'node:path'

// app-admin/ 桌面后台工程。
// - @ 别名指向 src/，与 docs 约定的 @/components、@/stores 一致。
// - base 面向 admin-summit.hc-cup.com 根路径部署，可经 VITE_BASE 覆盖（子路径/CDN）。
// - 图标走 unplugin-icons + @iconify-json/ri（决策见 docs/icon-system.md：app-admin/ 用 unplugin-icons）。
export default defineConfig(({ mode }) => ({
  base: process.env.VITE_BASE || '/',
  plugins: [
    vue(),
    Icons({ compiler: 'vue3', autoInstall: false }),
  ],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'src'),
    },
  },
  server: {
    port: 5174,
    host: true,
  },
  define: {
    __APP_MODE__: JSON.stringify(mode),
  },
}))
