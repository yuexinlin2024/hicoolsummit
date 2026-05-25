<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 对象存储 / CDN 适配器契约（US-100 · 统一文件 / 图片上传 FR-9）
 *
 * 把校验通过的文件落到对象存储 / CDN 并返回【可访问 URL】，供头像、CMS 图片、
 * 展商 / 活动图片、嘉宾头像、活动头图等上传场景统一复用。
 *
 * 兜底规则（未启用 / 未配置 / 真实实现未就绪）：返回 degraded 结果，data 携带
 * 开发期占位 URL（本地或 Mock 域名），凭证缺失【不阻塞】上传主链路；调用方据
 * data.url 回填即可。真实实现接入后改为把文件流式上传到对象存储并返回真实 URL。
 */
interface StorageAdapter
{
    /**
     * 上传单个文件，返回可访问 URL。
     *
     * @param string $fileName   原始文件名（含扩展名，用于推断对象 key / 扩展名）
     * @param string $mimeType   客户端声明的 MIME（可空，真实实现可据此设置 Content-Type）
     * @param string $sourcePath 本地临时文件路径（$_FILES tmp_name；Mock 不读取内容）
     * @return AdapterResult data: {url:string, path:string, name:string, mime:string}
     */
    public function upload(string $fileName, string $mimeType, string $sourcePath = ''): AdapterResult;
}
