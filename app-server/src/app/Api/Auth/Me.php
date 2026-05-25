<?php

declare(strict_types=1);

namespace App\Api\Auth;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\User\AccountService;
use App\Domain\User\UserPresenter;

use function PhalApi\DI;

/**
 * 当前用户信息接口
 *
 * service=App.Auth_Me.index → \App\Api\Auth\Me::index（前端 service：GET /auth/me）
 *
 * 主链路（AC#1）：返回 user_id、mobile(脱敏)、email、role_codes、effective_role_code、
 * role_source、identity_tags、lang（统一经 {@see UserPresenter} 序列化为前端 User 契约：
 * camelCase + 手机/邮箱脱敏）。
 *
 * 受限接口（loginRequired()=true）：未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 */
class Me extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 当前登录用户信息。
     *
     * @return array<string, mixed> 前端 User 契约（camelCase，手机/邮箱脱敏）
     * @throws BizException 未登录 / 账号不存在（401）
     */
    public function index(): array
    {
        $service = new AccountService(DI()->userRepository);
        $row = $service->current($this->currentUserId());

        return UserPresenter::toApi($row);
    }
}
