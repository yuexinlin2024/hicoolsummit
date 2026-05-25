<?php

declare(strict_types=1);

namespace App\Common\Auth;

/**
 * 鉴权中间件核心：把原始凭证解析为 {@see Identity}
 *
 * 解析通道（按优先级，由调用方依次尝试）：
 *  - fromToken()  ：Authorization: Bearer <token> 头或 ?token= 参数承载的签名令牌；
 *  - fromSession()：服务端会话数组（PHP $_SESSION）兜底通道。
 *
 * 本类不直接读取超全局/框架单例，全部凭证由调用方传入，便于单元测试。
 * 任何缺失/非法凭证一律返回 null（受限接口由 BaseApi 决定返回 401）。
 */
final class Authenticator
{
    private AuthToken $token;

    public function __construct(AuthToken $token)
    {
        $this->token = $token;
    }

    /**
     * 从原始 token（可带 Bearer 前缀）解析身份；缺失/非法/过期返回 null
     *
     * @param int|null $now 当前时间戳（便于测试过期场景）
     */
    public function fromToken(?string $rawToken, ?int $now = null): ?Identity
    {
        $token = self::normalizeBearer($rawToken);
        if ($token === '') {
            return null;
        }

        $claims = $this->token->parse($token, $now);
        if ($claims === null) {
            return null;
        }

        return Identity::fromClaims($claims);
    }

    /**
     * 从服务端会话数组解析身份（兜底通道）；缺少 user_id 返回 null
     *
     * @param array<string, mixed> $session 形如 ['user_id' => 1, 'effective_role_code' => 'audience']
     */
    public function fromSession(array $session): ?Identity
    {
        if (!isset($session['user_id']) || !is_numeric($session['user_id'])) {
            return null;
        }

        return Identity::fromClaims(array(
            'uid' => (int) $session['user_id'],
            'erc' => $session['effective_role_code'] ?? null,
            'rcs' => $session['role_codes'] ?? array(),
        ));
    }

    /**
     * 去除可选的 "Bearer " 前缀并 trim
     */
    public static function normalizeBearer(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $raw = trim($raw);
        if (stripos($raw, 'Bearer ') === 0) {
            $raw = trim(substr($raw, 7));
        }

        return $raw;
    }
}
