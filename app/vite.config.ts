import { defineConfig } from 'vite'
import uni from '@dcloudio/vite-plugin-uni'
import path from 'node:path'

// 输入目录为 app/ 工程根（见 package.json 脚本 UNI_INPUT_DIR=.）；
// @ 别名指向 app/ 根，与 docs 约定的 @/components、@/styles 一致。
export default defineConfig({
  plugins: [uni()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, '.'),
      // easycom 自定义规则注入的组件 import 在本工程会落成裸路径 `components/Xxx.vue`
      // （UNI_INPUT_DIR=. + 自定义 @ 别名下 `@/` 被剥离），补此别名让其可被 Rollup 解析，
      // 从而保留「页面直接用 <AppButton> 等无需 import」的 easycom DX。
      components: path.resolve(__dirname, 'components'),
    },
  },
})
