import { createPinia } from 'pinia'

// 全局 Pinia 实例，在 main.ts 注入。各域 store 见 stores/*.ts。
export const pinia = createPinia()

export * from './user'
