<?php

declare(strict_types=1);

namespace App\Common\Util;

/**
 * 账号格式校验（手机号 / 邮箱）
 *
 * 纯静态工具，供发码（US-014）、注册（US-015）、登录（US-016）等 auth 接口在系统边界
 * 统一校验账号格式。手机号采用国际宽松规则（可选 + 前缀 + 6~15 位数字，适配国家区号选择），
 * 邮箱走 filter_var(FILTER_VALIDATE_EMAIL)。
 */
final class AccountFormat
{
    /** 手机号：可选 + 前缀，6~15 位数字（国际宽松，配合前端区号选择）。 */
    public static function isMobile(string $value): bool
    {
        return (bool) preg_match('/^\+?[0-9]{6,15}$/', trim($value));
    }

    /** 邮箱：标准邮箱格式。 */
    public static function isEmail(string $value): bool
    {
        return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
    }

    /** 按渠道校验账号格式：mobile -> isMobile，email -> isEmail，其余渠道一律 false。 */
    public static function matches(string $channel, string $account): bool
    {
        return match (strtolower(trim($channel))) {
            'mobile' => self::isMobile($account),
            'email'  => self::isEmail($account),
            default  => false,
        };
    }

    private function __construct()
    {
        // 纯静态工具类，禁止实例化
    }
}
