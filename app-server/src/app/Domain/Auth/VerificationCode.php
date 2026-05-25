<?php

declare(strict_types=1);

namespace App\Domain\Auth;

/**
 * 验证码记录（不可变值对象）
 *
 * 由 {@see VerificationCodeService} 生成并交由 {@see VerificationCodeStore} 存储，
 * 供注册（US-015）/ 短信登录（US-016）校验消费。每条记录绑定 渠道 + 账号 + 场景。
 */
final class VerificationCode
{
    public function __construct(
        public readonly string $channel,
        public readonly string $account,
        public readonly string $scene,
        public readonly string $code,
        public readonly int $issuedAt,
        public readonly int $expiresAt
    ) {
    }

    /** 在给定时间是否已过期。 */
    public function isExpired(int $now): bool
    {
        return $now > $this->expiresAt;
    }
}
