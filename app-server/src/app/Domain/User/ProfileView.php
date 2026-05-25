<?php

declare(strict_types=1);

namespace App\Domain\User;

/**
 * 个人资料视图（不可变 VO）
 *
 * {@see ProfileService} 的返回载荷：把「用户行」与派生的「嘉宾名片公开态」一并交给接口层，
 * 由 {@see UserPresenter::toApi()} 统一序列化为前端 `User` 契约（保持序列化单一入口）。
 *
 *  - $userRow   ：完整 hc_user 行（snake_case 列名，数组型列已解码为 PHP 数组）；
 *  - $cardPublic：嘉宾「公开我的名片」开关；非嘉宾为 null（前端 User.cardPublic 为可选字段，
 *                 仅嘉宾出参携带）。
 */
final class ProfileView
{
    /**
     * @param array<string, mixed> $userRow    完整用户行
     * @param bool|null            $cardPublic 嘉宾名片公开态；非嘉宾为 null
     */
    public function __construct(
        public readonly array $userRow,
        public readonly ?bool $cardPublic,
    ) {
    }
}
