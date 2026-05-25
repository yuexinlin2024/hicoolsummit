<?php

declare(strict_types=1);

namespace App\Api\Stats;

use App\Common\Auth\Role;
use App\Common\BaseApi;
use App\Domain\Stats\ActivityStatsQuery;
use App\Domain\Stats\OperationStatsService;

use function PhalApi\DI;

/**
 * 运营数据统计聚合接口（只读 · 统计域 · US-113 · 供 US-099 数据看板读取）
 *
 * service=App.Stats_Dashboard.activity → \App\Api\Stats\Dashboard::activity（前端 service：GET /stats/activity）
 * service=App.Stats_Dashboard.invite   → \App\Api\Stats\Dashboard::invite  （前端 service：GET /stats/invite）
 *
 * 受限接口（后台运营）：登录 + 工作人员角色（Role::STAFF）方可读取，未登录由 BaseApi::userCheck() 抛 401、
 * 角色不足由 PermissionGuard 抛 403。聚合规则下沉纯类 {@see OperationStatsService} + 仓储 SQL，本接口仅负责
 * 传输层（鉴权 / 入参归一 / 异常降级）。
 *
 * 数据看板整合口径（AC#3 / §十 M2·M5）：商务连接 KPI 走 App.Social_Kpi.summary（US-102），活动统计 + 邀请
 * 转化走本接口，US-099 据此渲染三块。
 *
 * AC#4「异常仅记日志不阻塞主链路」：鉴权在 try 之外（401/403 正常抛出），聚合查询失败仅记日志并返回安全空值，
 * 使看板某块统计异常时整体仍可渲染、不级联失败。
 *
 * ⚠️ REST 路径（/stats/activity、/stats/invite）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Dashboard extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'activity' => array(
                'activityId' => array('name' => 'activityId', 'type' => 'int', 'default' => 0),
                'stageId'    => array('name' => 'stageId', 'type' => 'int', 'default' => 0),
                'dateFrom'   => array('name' => 'dateFrom', 'type' => 'string', 'default' => ''),
                'dateTo'     => array('name' => 'dateTo', 'type' => 'string', 'default' => ''),
                'page'       => array('name' => 'page', 'type' => 'int', 'default' => 1),
                'pageSize'   => array('name' => 'pageSize', 'type' => 'int', 'default' => ActivityStatsQuery::DEFAULT_PAGE_SIZE),
            ),
            'invite' => array(),
        );
    }

    /**
     * 活动统计（跨全部活动汇总 + 逐活动分页明细，支持活动 / 分舞台 / 时间筛选）。
     *
     * @return array{
     *     summary: array{activityCount:int, viewCount:int, signupCount:int, speakerCount:int, agendaCount:int},
     *     items: array<int, array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     pageSize: int
     * }
     */
    public function activity(): array
    {
        $this->access()->requireRole(Role::STAFF);

        $query = ActivityStatsQuery::fromInputs(
            (int) $this->activityId,
            (int) $this->stageId,
            (string) $this->dateFrom,
            (string) $this->dateTo,
            (int) $this->page,
            (int) $this->pageSize,
        );

        try {
            return $this->service()->activityStats($query);
        } catch (\Throwable $ex) {
            DI()->logger->error('stats.activity_failed', strval($ex));

            return array(
                'summary' => array(
                    'activityCount' => 0,
                    'viewCount'     => 0,
                    'signupCount'   => 0,
                    'speakerCount'  => 0,
                    'agendaCount'   => 0,
                ),
                'items'    => array(),
                'total'    => 0,
                'page'     => $query->page,
                'pageSize' => $query->pageSize,
            );
        }
    }

    /**
     * 邀请转化（全量记录各状态计数 + 转化率）。
     *
     * @return array{total:int, notVisited:int, visited:int, registered:int, conversionRate:float}
     */
    public function invite(): array
    {
        $this->access()->requireRole(Role::STAFF);

        try {
            return $this->service()->inviteConversion();
        } catch (\Throwable $ex) {
            DI()->logger->error('stats.invite_failed', strval($ex));

            return array(
                'total'          => 0,
                'notVisited'     => 0,
                'visited'        => 0,
                'registered'     => 0,
                'conversionRate' => 0.0,
            );
        }
    }

    private function service(): OperationStatsService
    {
        return new OperationStatsService(DI()->operationStatsRepository);
    }
}
