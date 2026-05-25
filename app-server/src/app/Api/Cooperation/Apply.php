<?php

declare(strict_types=1);

namespace App\Api\Cooperation;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Cooperation\CooperationService;

use function PhalApi\DI;

/**
 * 合作申请统一提交接口（写入 · 合作域 · US-064 AC#1~3）
 *
 * service=App.Cooperation_Apply.submit → \App\Api\Cooperation\Apply::submit（前端 service：POST /cooperation/apply）
 *
 * 公开接口（loginRequired 默认 false）：schema submitter_user_id 可空，游客以提交联系方式兜底识别
 * （同交流意向 US-049 口径）；登录态提交者写入 submitter_user_id。合作页四类申请（成为展商/项目路演/
 * 新产品/赞助商）共用本接口，差异化字段整体挂 content_payload（AC#1）；同一用户可多次提交（AC#3）。
 * 业务规则（类型校验 / payload 归一 / 联系字段提取 / 初始状态 pending）下沉纯类 {@see CooperationService}。
 * 返回前端 `CooperationSubmitResult`（{success, message}），并附提交记录摘要（AC#2 超集）。
 *
 * 复杂入参 contentPayload 为嵌套对象：经系统边界读取后归一为数组（数组原样 / JSON 字符串解码 /
 * 非法→空，交由 service 校验非空），沿用 {@see \App\Api\Cms\HomeConfig} 「复杂 POST 体边界解码」口径。
 *
 * ⚠️ REST 路径（/cooperation/apply）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Apply extends BaseApi
{
    public function getRules(): array
    {
        return array(
            'submit' => array(
                'applicationType' => array('name' => 'applicationType', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 提交合作申请（进后台处理池）。
     *
     * @return array<string, mixed> 前端 CooperationSubmitResult（{success, message[, application]}）
     * @throws BizException 申请类型非法 / 申请内容为空（400）
     */
    public function submit(): array
    {
        return $this->service()->submit(
            $this->currentUserId(),
            (string) $this->applicationType,
            $this->readPayload(),
        );
    }

    /**
     * 读取 contentPayload 并归一为关联数组：数组原样 / JSON 字符串解码 / 其它（缺失/非法）→ 空数组。
     * 非空校验交由 {@see CooperationService::submit}（空 → 400）。
     *
     * @return array<string, mixed>
     */
    private function readPayload(): array
    {
        $raw = DI()->request->get('contentPayload', null);

        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        return is_array($raw) ? $raw : array();
    }

    private function service(): CooperationService
    {
        return new CooperationService(DI()->cooperationRepository);
    }
}
