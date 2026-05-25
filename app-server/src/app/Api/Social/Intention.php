<?php

declare(strict_types=1);

namespace App\Api\Social;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Social\IntentionService;

use function PhalApi\DI;

/**
 * 交流意向提交接口（写入 · 商务连接域 · US-049）
 *
 * service=App.Social_Intention.submit → \App\Api\Social\Intention::submit（前端 service：POST /social/intention）
 *
 * 公开接口（loginRequired 默认 false）：schema hc_intention.submitter_user_id 可空，游客以提交联系方式
 * 兜底识别（前端在 contact-card/audience-card 留言入口按需引导登录）；登录态提交者写入 submitter_user_id。
 * 业务规则（目标 / 必填 / 邮箱格式 / 限长 / 进处理池）下沉纯类 {@see IntentionService}，本接口仅负责传输层。
 * 返回前端契约 `{success: true}`。
 *
 * ⚠️ REST 路径（/social/intention）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Intention extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'submit' => array(
                'targetUserId' => array('name' => 'targetUserId', 'type' => 'string', 'default' => ''),
                'type'         => array('name' => 'type', 'type' => 'string', 'default' => ''),
                'name'         => array('name' => 'name', 'type' => 'string', 'default' => ''),
                'company'      => array('name' => 'company', 'type' => 'string', 'default' => ''),
                'title'        => array('name' => 'title', 'type' => 'string', 'default' => ''),
                'email'        => array('name' => 'email', 'type' => 'string', 'default' => ''),
                'mobile'       => array('name' => 'mobile', 'type' => 'string', 'default' => ''),
                'message'      => array('name' => 'message', 'type' => 'string', 'default' => ''),
                'purpose'      => array('name' => 'purpose', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 提交交流意向（进后台处理池）。
     *
     * @return array{success: bool} 前端契约
     * @throws BizException 目标缺失 / 不存在、必填缺失、邮箱格式非法、字段超长（400 / 404）
     */
    public function submit(): array
    {
        return $this->service()->submit($this->currentUserId(), array(
            'targetUserId' => (string) $this->targetUserId,
            'type'         => (string) $this->type,
            'name'         => (string) $this->name,
            'company'      => (string) $this->company,
            'title'        => (string) $this->title,
            'email'        => (string) $this->email,
            'mobile'       => (string) $this->mobile,
            'message'      => (string) $this->message,
            'purpose'      => (string) $this->purpose,
        ));
    }

    private function service(): IntentionService
    {
        return new IntentionService(DI()->intentionRepository, DI()->userRepository);
    }
}
