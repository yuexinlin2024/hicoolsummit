/**
 * 命令式确认（基于全局 naive dialog）。适合"点删除→弹确认→执行"的轻量场景；
 * 复杂表单确认用受控组件 ConfirmDialog.vue。
 */
import { naive } from '@/utils/naive'

export interface ConfirmOptions {
  title?: string
  content?: string
  positiveText?: string
  negativeText?: string
}

/** 返回 Promise<boolean>：确定 → true，取消/关闭 → false。dialog 未就绪时降级为 true（不阻塞）。 */
export function useConfirm() {
  return function confirm(options: ConfirmOptions = {}): Promise<boolean> {
    return new Promise((resolve) => {
      const dialog = naive.dialog
      if (!dialog) {
        resolve(true)
        return
      }
      dialog.warning({
        title: options.title ?? '确认操作',
        content: options.content ?? '确定执行该操作吗？',
        positiveText: options.positiveText ?? '确定',
        negativeText: options.negativeText ?? '取消',
        onPositiveClick: () => resolve(true),
        onNegativeClick: () => resolve(false),
        onClose: () => resolve(false),
        onMaskClick: () => resolve(false),
      })
    })
  }
}
