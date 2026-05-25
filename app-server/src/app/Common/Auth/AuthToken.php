<?php

declare(strict_types=1);

namespace App\Common\Auth;

/**
 * 自包含签名令牌编解码器（HMAC-SHA256 + base64url）
 *
 * 令牌格式：base64url(json(payload)) + "." + base64url(hmac_sha256(body, secret))
 * payload 内含业务声明（uid/erc/...）及 iat（签发时间）/exp（过期时间）。
 *
 * 设计要点：
 *  - 自包含、可离线校验，不依赖数据库/缓存（登录态注入中间件在无 user 表阶段即可工作）；
 *  - parse() 用 hash_equals 做恒定时比较防时序攻击，并校验过期；
 *  - 任何被篡改/格式非法/过期的令牌一律返回 null（由调用方决定是否拒绝）。
 *
 * 签发由后续登录相关 US 调用 issue()；本 US 提供编解码与中间件接入能力。
 */
final class AuthToken
{
    /** 默认有效期：7 天（秒） */
    public const DEFAULT_TTL = 604800;

    private string $secret;

    private int $ttl;

    public function __construct(string $secret, int $ttl = self::DEFAULT_TTL)
    {
        if ($secret === '') {
            throw new \InvalidArgumentException('AuthToken secret must not be empty');
        }
        $this->secret = $secret;
        $this->ttl = $ttl > 0 ? $ttl : self::DEFAULT_TTL;
    }

    /**
     * 签发令牌
     *
     * @param array<string, mixed> $claims 业务声明（如 ['uid' => 1, 'erc' => 'audience']）
     * @param int|null             $issuedAt 签发时间戳（默认 now，便于测试注入）
     */
    public function issue(array $claims, ?int $issuedAt = null): string
    {
        $now = $issuedAt ?? time();
        $claims['iat'] = $now;
        $claims['exp'] = $now + $this->ttl;

        $body = self::base64UrlEncode((string) json_encode($claims, JSON_UNESCAPED_UNICODE));

        return $body . '.' . $this->sign($body);
    }

    /**
     * 解析并校验令牌，返回声明数组；非法/篡改/过期返回 null
     *
     * @param int|null $now 当前时间戳（默认 now，便于测试过期场景）
     * @return array<string, mixed>|null
     */
    public function parse(string $token, ?int $now = null): ?array
    {
        $token = trim($token);
        if ($token === '' || substr_count($token, '.') !== 1) {
            return null;
        }

        [$body, $signature] = explode('.', $token, 2);
        if ($body === '' || $signature === '') {
            return null;
        }

        if (!hash_equals($this->sign($body), $signature)) {
            return null;
        }

        $json = self::base64UrlDecode($body);
        if ($json === false) {
            return null;
        }

        $claims = json_decode($json, true);
        if (!is_array($claims)) {
            return null;
        }

        $now = $now ?? time();
        if (isset($claims['exp']) && is_numeric($claims['exp']) && $now > (int) $claims['exp']) {
            return null;
        }

        return $claims;
    }

    private function sign(string $body): string
    {
        return self::base64UrlEncode(hash_hmac('sha256', $body, $this->secret, true));
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * @return string|false 解码失败返回 false
     */
    private static function base64UrlDecode(string $data)
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
