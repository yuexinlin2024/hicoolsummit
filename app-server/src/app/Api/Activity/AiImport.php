<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\ImportService;

use function PhalApi\DI;

/**
 * AI 智能导入接口（活动域 · US-075 / AI 智能导入页 US-080）
 *
 * service=App.Activity_AiImport.analyze → \App\Api\Activity\AiImport::analyze（前端 service：POST /activity/ai-import/analyze）
 * service=App.Activity_AiImport.confirm → \App\Api\Activity\AiImport::confirm（前端 service：POST /activity/ai-import/confirm）
 *
 * 受限接口（loginRequired()=true）：导入为活动负责人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 归属校验、文档解析适配层调用、按联系方式建账号等业务规则下沉纯类 {@see ImportService}，本接口仅负责传输层。
 *
 * analyze 返回 ImportAnalyzeResult（{speakers, agendas} 草稿，人工校对态，不写库）；
 * confirm 返回 ImportConfirmResult（{success, speakerCount, agendaCount, accountCreatedCount}）。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class AiImport extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'analyze' => array(
                'activityId' => array('name' => 'activityId', 'type' => 'string', 'default' => ''),
                'fileName'   => array('name' => 'fileName', 'type' => 'string', 'default' => ''),
            ),
            'confirm' => array(
                'activityId' => array('name' => 'activityId', 'type' => 'string', 'default' => ''),
                'speakers'   => array('name' => 'speakers', 'type' => 'array', 'default' => array()),
                'agendas'    => array('name' => 'agendas', 'type' => 'array', 'default' => array()),
            ),
        );
    }

    /**
     * 文档分析（识别 嘉宾 / 议程初稿，进人工校对态，不写库）。
     *
     * @return array{speakers: array<int, array<string, string>>, agendas: array<int, array<string, string>>}
     */
    public function analyze(): array
    {
        return $this->service()->analyze(
            trim((string) $this->activityId),
            (string) $this->fileName,
            $this->currentUserId(),
        );
    }

    /**
     * 确认导入（校对后的草稿落库）。
     *
     * @return array{success: bool, speakerCount: int, agendaCount: int, accountCreatedCount: int}
     */
    public function confirm(): array
    {
        $speakers = is_array($this->speakers) ? $this->speakers : array();
        $agendas  = is_array($this->agendas) ? $this->agendas : array();

        return $this->service()->confirm(
            trim((string) $this->activityId),
            $speakers,
            $agendas,
            $this->currentUserId(),
        );
    }

    private function service(): ImportService
    {
        return new ImportService(
            DI()->activityRepository,
            DI()->userRepository,
            DI()->thirdParty->docParse(),
        );
    }
}
