<?php

declare(strict_types=1);

namespace App\Api\Cooperation;

use App\Common\BaseApi;
use App\Domain\Cooperation\CooperationService;

use function PhalApi\DI;

/**
 * 合作入口页配置读取接口（只读 · 合作域 · US-064 AC#4）
 *
 * service=App.Cooperation_Entries.index → \App\Api\Cooperation\Entries::index（前端 service：GET /cooperation/entries）
 *
 * 公开接口（loginRequired 默认 false，游客可浏览合作入口页 cooperation.html US-065）：
 * 返回各入口 显隐/排序/跳转/图标 + {zh,en} 标题/副标题/帮助文案，供 US-065 前台渲染。
 * 业务规则（可见过滤 / 排序 / 序列化）下沉纯类 {@see CooperationService}，本接口仅负责传输层。
 * 返回前端 `CooperationEntry[]` 契约（见 app/services/cooperation.ts getCooperationEntries）。
 *
 * ⚠️ REST 路径（/cooperation/entries）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Entries extends BaseApi
{
    /**
     * 读取合作入口页可见配置（已按 sort_order 升序）。
     *
     * @return array<int, array<string, mixed>> 前端 CooperationEntry[]
     */
    public function index(): array
    {
        return $this->service()->entries();
    }

    private function service(): CooperationService
    {
        return new CooperationService(DI()->cooperationRepository);
    }
}
