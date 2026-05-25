import { createApp } from 'vue'
import App from './App.vue'
import { pinia } from './stores'
import { useAuthStore } from './stores/auth'
import router from './router'
import { i18n } from './i18n'
import './theme/tokens.css'

const app = createApp(App)
app.use(pinia)
app.use(router)
app.use(i18n)

/**
 * 启动引导：若本地存有 token，挂载前先向 /admin/session 拉取最新会话（账号 + 权限范围），
 * 据此重建菜单 / 按钮 / 路由守卫——刷新页面后权限范围以服务端为准，不停留在过期的本地快照。
 * 会话刷新失败时容忍降级：token 真失效（401）由请求层 handle401 清态并跳登录，其余瞬时错误
 * 保留本地缓存继续渲染，绝不因一次网络抖动把用户登出。
 */
async function bootstrap(): Promise<void> {
  const auth = useAuthStore(pinia)
  if (auth.isLoggedIn) {
    try {
      await auth.fetchSession()
    } catch {
      // 401 已由请求层清态并跳登录；其余错误保留本地会话快照继续。
    }
  }
  app.mount('#app')
}

void bootstrap()
