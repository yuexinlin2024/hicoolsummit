/**
 * 通用表单字段校验工具（US-067）。
 *
 * 把散落在各表单页内联的手机号 / 邮箱正则收口为可复用纯函数，
 * 规则 1:1 对齐原型（roadshow.html / product.html / sponsor.html 的 validate()）：
 * - 手机号：中国大陆 11 位（/^1\d{10}$/）。
 * - 邮箱：宽松格式（含 @ 与点号，与原型 isValidEmail 一致）。
 */

/** 中国大陆手机号：1 开头共 11 位数字。 */
export function isValidPhone(value: string): boolean {
  return /^1\d{10}$/.test(value.trim())
}

/** 宽松邮箱格式校验（1:1 原型 isValidEmail：本地段 @ 域名 . 后缀，无空白）。 */
export function isValidEmail(value: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim())
}
