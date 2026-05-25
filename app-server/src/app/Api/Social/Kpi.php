<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\Auth\Role;
use App\Common\BaseApi;
use App\Domain\Social\BusinessConnectionKpiService;

use function PhalApi\DI;

/**
 * 商务连接 KPI 聚合查询接口（只读 · 商务连接域 · US-102 AC#3）
 *
 * service=App.Social_Kpi.summary → \App\Api\Social\Kpi::summary（前端 service：GET /social/kpi）
 *
 * 受限接口（后台运营）：登录 + 工作人员角色（Role::STAFF）方可读取，未登录由 BaseApi::userCheck()
 * 抛 401、角色不足由 PermissionGuard 抛 403。返回商务连接核心指标（名片曝光/收藏/发邮件点击/
 * 交流意向提交/被转达/有效对接），供 admin 数据看板（US-099）读取（对应 §十 M5）。
 * 聚合规则下沉纯类 {@see BusinessConnectionKpiService} + 仓储 SQL，本接口仅负责传输层（鉴权 / 组装）。
 *
 * ⚠️ REST 路径（/social/kpi）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Kpi extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 商务连接 KPI 汇总（仅工作人员/后台运营）。
     *
     * @return array{
     *     cardExposure: int,
     *     favorite: int,
     *     emailClick: int,
     *     intentionSubmitted: int,
     *     delivered: int,
     *     effectiveConnection: int
     * }
     */
    public function summary(): array
    {
        $this->access()->requireRole(Role::STAFF);

        return $this->service()->summary();
    }

    private function service(): BusinessConnectionKpiService
    {
        return new BusinessConnectionKpiService(DI()->businessConnectionStatsRepository);
    }
}
