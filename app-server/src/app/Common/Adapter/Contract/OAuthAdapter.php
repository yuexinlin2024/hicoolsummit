<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 第三方登录适配器契约（Google / 微信）
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果，前台第三方登录入口走 comingSoon 降级
 * （对齐 app/ 端 Google/微信登录降级），手机号 + 验证码登录主链路不受影响。
 */
interface OAuthAdapter
{
    /** 支持的第三方登录提供方。 */
    public const PROVIDER_GOOGLE = 'google';
    public const PROVIDER_WECHAT = 'wechat';

    /**
     * 用授权码换取第三方用户信息。
     *
     * @param string $provider self::PROVIDER_GOOGLE | self::PROVIDER_WECHAT
     * @return AdapterResult data: {provider, open_id, union_id?, profile?, ...}
     */
    public function authorize(string $provider, string $code): AdapterResult;
}
