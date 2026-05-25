<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * AI 文档解析适配器契约（US-075 · AI 智能导入 ai-import.html）
 *
 * 上传文档（Word 等）经第三方 AI 服务解析为 议程 / 嘉宾初稿（人工校对态），供活动负责人校对后确认导入。
 *
 * 兜底规则（未启用 / 未配置 / 真实实现未就绪）：返回 degraded 结果，data 携带【示例初稿】（人工校对态），
 * 不阻塞导入主链路；调用方据 data 渲染校对态，由人工逐项编辑 / 删除 / 重新识别后再确认落库。
 */
interface DocParseAdapter
{
    /**
     * 解析上传文档为 嘉宾 / 议程初稿（人工校对态，不直接落库）。
     *
     * @param string $fileName 上传文档名（或可访问 URL，真实实现据此拉取并解析）
     * @return AdapterResult data: {
     *     speakers: array<int, array{key:string,name:string,org:string,phone:string,email:string,bio:string}>,
     *     agendas:  array<int, array{key:string,time:string,categoryId:string,title:string,speakerText:string}>
     * }
     */
    public function parse(string $fileName): AdapterResult;
}
