<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 滑动验证码适配器契约
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 且 data.passed=true（开发期默认放行），
 * 不阻塞需要人机校验的发码 / 登录主链路；生产启用真实适配器后按第三方结果判定。
 */
interface CaptchaAdapter
{
    /**
     * 校验滑动验证票据。
     *
     * @return AdapterResult data: {passed: bool}
     */
    public function verify(string $token): AdapterResult;
}
