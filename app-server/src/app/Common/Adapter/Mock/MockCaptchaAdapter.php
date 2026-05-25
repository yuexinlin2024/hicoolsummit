<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\CaptchaAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 滑动验证 Mock：开发期默认放行（passed=true），不阻塞需人机校验的主链路。
 */
final class MockCaptchaAdapter extends AbstractMockAdapter implements CaptchaAdapter
{
    protected function key(): string
    {
        return FeatureFlags::CAPTCHA;
    }

    public function verify(string $token): AdapterResult
    {
        return $this->run('verify', static fn (): AdapterResult => AdapterResult::degraded(
            '滑动验证未接入，开发期默认放行',
            array('passed' => true)
        ));
    }
}
