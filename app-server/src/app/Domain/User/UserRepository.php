<?php

declare(strict_types=1);

namespace App\Domain\User;

/**
 * 用户账号仓储契约
 *
 * 抽象「按账号查重 + 创建账号」，使 {@see RegistrationService} 等业务规则与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\UserModel}（NotORM/MySQL），经 DI 单例 `userRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryUserRepository），无需数据库即可覆盖业务分支。
 *
 * 行数据约定（与前端契约 / hc_user 列对齐，保持单一数据形态）：
 *  - 关联数组以【数据库列名（snake_case）】为键：user_id / mobile / email / password_hash /
 *    real_name / avatar_url / organization / position / bio / role_codes / effective_role_code /
 *    role_source / identity_tags / lang / status / created_at / updated_at。
 *  - 数组型列（role_codes / identity_tags）在契约层一律为 PHP 数组（JSON 编解码在 Model 边界完成，
 *    业务/展示层始终拿到数组，不处理 JSON 字符串）。
 */
interface UserRepository
{
    /**
     * 按渠道账号查找已存在的用户行。
     *
     * @param string $channel mobile | email（决定查 mobile 列还是 email 列）
     * @param string $account 手机号或邮箱
     * @return array<string, mixed>|null 命中返回完整行（数组型列已解码为 PHP 数组），未命中返回 null
     */
    public function findByAccount(string $channel, string $account): ?array;

    /**
     * 按 user_id 查找用户行（供「当前用户信息 / 资料读取」等已登录场景使用，US-017 起）。
     *
     * @param int $userId 业务主键 user_id
     * @return array<string, mixed>|null 命中返回完整行（数组型列已解码为 PHP 数组），未命中返回 null
     */
    public function findById(int $userId): ?array;

    /**
     * 创建新用户并返回持久化后的完整行（含生成的 user_id 与数据库默认时间戳）。
     *
     * @param array<string, mixed> $attributes 以列名为键；数组型列传 PHP 数组（Model 负责 JSON 编码）
     * @return array<string, mixed> 完整行（数组型列已解码为 PHP 数组）
     */
    public function create(array $attributes): array;

    /**
     * 按 user_id 更新指定列并返回更新后的完整行（US-017 起：语言偏好等已登录态资料更新）。
     *
     * 仅写入传入的列，其余列保持不变；数组型列（role_codes / identity_tags）传 PHP 数组，
     * 由 Model 负责 JSON 编码。用户不存在时返回 null（不创建）。
     *
     * @param int                  $userId     业务主键 user_id
     * @param array<string, mixed> $attributes 以列名为键的待更新列（数组型列传 PHP 数组）
     * @return array<string, mixed>|null 更新后的完整行；用户不存在返回 null
     */
    public function update(int $userId, array $attributes): ?array;
}
