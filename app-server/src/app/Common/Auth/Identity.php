<?php

declare(strict_types=1);

namespace App\Common\Auth;

/**
 * 当前请求身份（不可变值对象）
 *
 * 统一承载鉴权后注入的核心身份信息：
 *  - userId            ：业务主键 user_id（统一账号主键，未登录为 0）
 *  - effectiveRoleCode ：当前生效角色码（决定权限，未登录为 guest）
 *  - roleCodes         ：用户拥有的全部角色码（可空）
 *
 * 通过构造产生新实例，不提供任何 setter（遵循不可变约定）。
 */
final class Identity
{
    /** 未登录/游客角色码 */
    public const GUEST_ROLE = 'guest';

    /**
     * @param string[] $roleCodes
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $effectiveRoleCode,
        public readonly array $roleCodes = array()
    ) {
    }

    /** 是否为游客（未登录） */
    public function isGuest(): bool
    {
        return $this->userId <= 0;
    }

    /**
     * 由令牌/会话声明构造身份；缺少有效 user_id 时返回 null
     *
     * 约定声明键：uid（user_id）、erc（effective_role_code）、rcs（role_codes[]）。
     *
     * @param array<string, mixed> $claims
     */
    public static function fromClaims(array $claims): ?self
    {
        $userId = isset($claims['uid']) && is_numeric($claims['uid']) ? (int) $claims['uid'] : 0;
        if ($userId <= 0) {
            return null;
        }

        $effectiveRoleCode = isset($claims['erc']) && is_string($claims['erc']) && $claims['erc'] !== ''
            ? $claims['erc']
            : self::GUEST_ROLE;

        $roleCodes = array();
        if (isset($claims['rcs']) && is_array($claims['rcs'])) {
            foreach ($claims['rcs'] as $code) {
                if (is_string($code) && $code !== '') {
                    $roleCodes[] = $code;
                }
            }
        }

        return new self($userId, $effectiveRoleCode, $roleCodes);
    }

    /**
     * 导出为令牌声明（供签发使用）
     *
     * @return array<string, mixed>
     */
    public function toClaims(): array
    {
        return array(
            'uid' => $this->userId,
            'erc' => $this->effectiveRoleCode,
            'rcs' => $this->roleCodes,
        );
    }
}
