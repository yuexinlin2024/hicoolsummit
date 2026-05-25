<?php

declare(strict_types=1);

namespace App\Api\Activity;

use App\Common\BaseApi;
use App\Domain\Activity\SignupService;

use function PhalApi\DI;

/**
 * 活动报名提交接口（写入 · 活动域 · US-032）
 *
 * service=App.Activity_Signup.index → \App\Api\Activity\Signup::index（前端 service：POST /activity/signup）
 *
 * 受限接口（loginRequired()=true）：报名为本人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 业务规则下沉纯类 {@see SignupService}（购票校验 + 幂等报名），本接口仅负责传输层（鉴权 / 取参）。
 * 返回前端 `SignupResult` 契约：{success, needPurchase, message:{zh,en}}——未购票时 needPurchase=true（前端跳购票页）。
 *
 * ⚠️ REST 路径（/activity/signup）→ service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Signup extends BaseApi
{
    /** 报名表单可选字段（前端 SignupParams 键；日程/详情页「立即报名」可仅传 activityId，后端缺省回退账号资料）。 */
    private const FORM_KEYS = array('name', 'phone', 'identity', 'company', 'title', 'email');

    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'index' => array(
                'activityId' => array('name' => 'activityId', 'type' => 'string', 'default' => ''),
                'name'       => array('name' => 'name', 'type' => 'string', 'default' => ''),
                'phone'      => array('name' => 'phone', 'type' => 'string', 'default' => ''),
                'identity'   => array('name' => 'identity', 'type' => 'string', 'default' => ''),
                'company'    => array('name' => 'company', 'type' => 'string', 'default' => ''),
                'title'      => array('name' => 'title', 'type' => 'string', 'default' => ''),
                'email'      => array('name' => 'email', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 报名提交（前端 SignupResult）。
     *
     * @return array{success: bool, needPurchase: bool, message: array{zh: string, en: string}}
     */
    public function index(): array
    {
        return $this->service()->submit(
            trim((string) $this->activityId),
            $this->currentUserId(),
            $this->buildForm(),
        );
    }

    private function service(): SignupService
    {
        return new SignupService(DI()->activityRepository, DI()->ticketRepository);
    }

    /**
     * 从请求构建报名表单：仅纳入实际提供（非空）的字段，缺省项不传（由服务端缺省回退账号资料）。
     *
     * @return array<string, string>
     */
    private function buildForm(): array
    {
        $form = array();
        foreach (self::FORM_KEYS as $key) {
            $value = trim((string) ($this->$key ?? ''));
            if ($value !== '') {
                $form[$key] = $value;
            }
        }

        return $form;
    }
}
