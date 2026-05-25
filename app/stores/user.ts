import { defineStore } from 'pinia'
import { ref, computed } from 'vue'

const TOKEN_KEY = 'token'

/**
 * 登录态与当前用户基础信息（骨架）。
 * 业务字段（姓名/头像/角色等）随 US-104/US-072 等域 story 补全，此处仅承载 token 与登录态。
 */
export const useUserStore = defineStore('user', () => {
  const token = ref<string>(readToken())
  const isLoggedIn = computed(() => !!token.value)

  function readToken(): string {
    try {
      return (uni.getStorageSync(TOKEN_KEY) as string) || ''
    } catch {
      return ''
    }
  }

  function setToken(value: string): void {
    token.value = value
    try {
      uni.setStorageSync(TOKEN_KEY, value)
    } catch {
      /* ignore */
    }
  }

  function logout(): void {
    token.value = ''
    try {
      uni.removeStorageSync(TOKEN_KEY)
    } catch {
      /* ignore */
    }
  }

  return { token, isLoggedIn, setToken, logout }
})
