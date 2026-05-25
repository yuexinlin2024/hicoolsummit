/**
 * 图片上传校验（系统边界输入校验）：限制类型与大小，失败 fail-fast 返回 i18n 文案键。
 * 真实上传由 api/cms.ts uploadImage 负责（mock 生成 CDN URL；翻 VITE_USE_MOCK=false 接真后端 multipart）。
 */

/** 允许的图片 MIME（PNG/JPG/SVG/WEBP，对齐 US-084 验收）。 */
export const ALLOWED_IMAGE_TYPES = [
  'image/png',
  'image/jpeg',
  'image/svg+xml',
  'image/webp',
] as const

/** 大小上限 5MB。 */
export const MAX_IMAGE_SIZE = 5 * 1024 * 1024

export interface ImageValidationResult {
  ok: boolean
  /** 失败原因 i18n 键（调用方经 t() 提示） */
  errorKey?: string
}

/** 校验上传文件类型与大小。 */
export function validateImageFile(file: File): ImageValidationResult {
  if (!(ALLOWED_IMAGE_TYPES as readonly string[]).includes(file.type)) {
    return { ok: false, errorKey: 'cms.upload.typeError' }
  }
  if (file.size > MAX_IMAGE_SIZE) {
    return { ok: false, errorKey: 'cms.upload.sizeError' }
  }
  return { ok: true }
}
