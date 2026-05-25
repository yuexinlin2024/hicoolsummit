<?php

declare(strict_types=1);

namespace App\Common\Util;

/**
 * 敏感信息脱敏工具
 *
 * 用于接口出参中需要展示但应隐藏的个人信息（手机号、邮箱）。
 * 纯静态、无副作用；对空值/异常输入返回安全降级结果。
 */
final class Mask
{
    /**
     * 手机号脱敏：保留前 3 位 + 后 4 位，中间以 * 掩盖；保留可选的 "+" 国际前缀
     *
     * 例：13800138000 -> 138****8000；+8613800138000 -> +861******8000
     * 过短号码做保守降级，避免泄露过多明文。
     */
    public static function mobile(?string $mobile): string
    {
        $mobile = trim((string) $mobile);
        if ($mobile === '') {
            return '';
        }

        $plus = '';
        if ($mobile[0] === '+') {
            $plus = '+';
            $mobile = substr($mobile, 1);
        }

        $digits = (string) preg_replace('/\D/', '', $mobile);
        $len = strlen($digits);

        if ($len === 0) {
            return $plus;
        }

        if ($len <= 4) {
            // 过短：仅保留末位，其余掩盖
            return $plus . str_repeat('*', $len - 1) . substr($digits, -1);
        }

        if ($len <= 7) {
            // 较短：保留首 1 位 + 末 2 位
            return $plus . substr($digits, 0, 1) . str_repeat('*', $len - 3) . substr($digits, -2);
        }

        // 常规：保留前 3 位 + 后 4 位
        return $plus . substr($digits, 0, 3) . str_repeat('*', $len - 7) . substr($digits, -4);
    }

    /**
     * 邮箱脱敏：保留本地名首字符 + 完整域名，本地名其余掩盖
     *
     * 例：zhang.san@hc-cup.com -> z********@hc-cup.com
     */
    public static function email(?string $email): string
    {
        $email = trim((string) $email);
        if ($email === '') {
            return '';
        }

        $at = strpos($email, '@');
        if ($at === false || $at === 0) {
            // 非法邮箱：整体掩盖，不回显原文
            return '***';
        }

        $local = substr($email, 0, $at);
        $domain = substr($email, $at);

        if (strlen($local) <= 1) {
            return $local . '***' . $domain;
        }

        return substr($local, 0, 1) . str_repeat('*', strlen($local) - 1) . $domain;
    }
}
