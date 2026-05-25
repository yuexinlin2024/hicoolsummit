/**
 * 页面跳转工具（首页模块 / 快捷入口共用，US-025 起）。
 *
 * CMS 配置的 link 既可能是普通页（navigateTo），也可能是 tabBar 页（必须 switchTab），
 * 且部分目标页属后续 story 尚未实现 —— 统一走优雅降级链：
 *   navigateTo → 失败回退 switchTab → 再失败（页面未注册/未实现）Toast 提示「敬请期待」。
 * 见 Codebase Patterns「未就绪的跳转目标 fail 兜底」。
 *
 * 注：comingSoon 用 uni.showToast(轻量瞬时反馈，非表单错误)；表单校验仍走页面内 InlineError。
 */
export function navigateToLink(link: string | undefined, comingSoonText: string): void {
  if (!link) return
  uni.navigateTo({
    url: link,
    fail: () => {
      uni.switchTab({
        url: link,
        fail: () => {
          uni.showToast({ title: comingSoonText, icon: 'none' })
        },
      })
    },
  })
}
