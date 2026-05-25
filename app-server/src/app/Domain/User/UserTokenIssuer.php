<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Common\Auth\AuthToken;

/**
 * 用户登录令牌签发器（注册即登录 / 登录共用，纯静态）
 *
 * 把一行用户记录（snake_case 列名）签发为自包含令牌（{@see AuthToken}，claims 同 {@see \App\Common\Auth\Identity::toClaims}）：
 *  - uid = user_id、erc = effective_role_code、rcs = role_codes（去重前的角色列表，由签发处保证）；
 *  - 令牌密钥（app.auth.token_secret）为空时返回空串——与鉴权中间件「无密钥视作无登录态」口径一致，
 *    开发期不阻塞登录主链路、绝不硬编码密钥。
 *
 * 注册（US-015）与登录（US-016）统一经此签发，避免重复签发逻辑。
 */
final class UserTokenIssuer
{
    /**
     * 为用户行签发令牌。
     *
     * @param string               $secret 令牌密钥（来自 app.auth.token_secret；空串表示开发期未配置）
     * @param int                  $ttl    有效期秒数（<=0 回退 {@see AuthToken::DEFAULT_TTL}）
     * @param array<string, mixed> $row    用户行（含 user_id / effective_role_code / role_codes）
     */
    public static function issue(string $secret, int $ttl, array $row): string
    {
        if ($secret === '') {
            return '';
        }

        $roleCodes = is_array($row['role_codes'] ?? null) ? array_values($row['role_codes']) : array();

        return (new AuthToken($secret, $ttl > 0 ? $ttl : AuthToken::DEFAULT_TTL))->issue(array(
            'uid' => (int) ($row['user_id'] ?? 0),
            'erc' => (string) ($row['effective_role_code'] ?? ''),
            'rcs' => $roleCodes,
        ));
    }

    private function __construct()
    {
        // 纯静态签发器，禁止实例化
    }
}
