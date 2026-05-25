<?php

declare(strict_types=1);

namespace App\Domain\Admin;

/**
 * 后台登录会话（不可变值对象）
 *
 * 承载后台登录 / 会话解析的结果：登录运营账号的用户行（snake_case 列名，含 effective_role_code）、
 * 解析出的运营角色码、对应权限范围（{@see AdminPermissionScope}）。
 *
 * 接口层据此：用户行经 {@see \App\Domain\User\UserPresenter} 序列化、{@see \App\Domain\User\UserTokenIssuer} 签发令牌、
 * scope 经 {@see AdminPermissionScope::toApi} 序列化为前端菜单树。
 */
final class AdminSession
{
    /**
     * @param array<string, mixed> $userRow 登录账号的完整用户行
     */
    public function __construct(
        public readonly array $userRow,
        public readonly string $role,
        public readonly AdminPermissionScope $scope
    ) {
    }
}
