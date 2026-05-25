/**
 * CSV 生成 + 浏览器文件下载工具（后台导出复用 · US-096 邀请记录导出起）。
 * 后端导出接口保持【格式无关】（返回 columns + rows），由前端按需生成 CSV 文件，故此工具与具体业务域解耦。
 */

/** CSV 字段转义：含逗号 / 引号 / 换行时用双引号包裹并将内部引号翻倍。 */
function escapeCsvField(value: string): string {
  return /[",\n\r]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value
}

/**
 * 生成 CSV 文本（首行为表头）。前置 UTF-8 BOM（﻿）以便 Excel 正确识别中文，避免乱码。
 *
 * @param headers 表头单元格
 * @param rows    数据行（每行单元格数组，列序与 headers 对齐）
 */
export function toCsv(headers: readonly string[], rows: readonly (readonly string[])[]): string {
  const lines = [headers, ...rows].map((cells) => cells.map(escapeCsvField).join(','))
  return `﻿${lines.join('\r\n')}`
}

/** 触发浏览器下载文本文件（Blob + 临时 <a>，用后即释放 ObjectURL）。 */
export function downloadTextFile(
  filename: string,
  content: string,
  mime = 'text/csv;charset=utf-8',
): void {
  const blob = new Blob([content], { type: mime })
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = filename
  document.body.appendChild(anchor)
  anchor.click()
  document.body.removeChild(anchor)
  URL.revokeObjectURL(url)
}
