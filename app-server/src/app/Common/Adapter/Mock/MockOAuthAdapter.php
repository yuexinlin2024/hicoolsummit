<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\OAuthAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 第三方登录 Mock：返回降级结果，前台第三方登录入口走 comingSoon，
 * 手机号 + 验证码登录主链路不受影响。
 */
final class MockOAuthAdapter extends AbstractMockAdapter implements OAuthAdapter
{
    protected function key(): string
    {
        return FeatureFlags::OAUTH;
    }

    public function authorize(string $provider, string $code): AdapterResult
    {
        return $this->run('authorize', static fn (): AdapterResult => AdapterResult::degraded(
            '第三方登录未接入，请使用手机号登录',
            array(
                'provider' => $provider,
                'open_id'  => '',
            )
        ));
    }
}
