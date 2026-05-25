<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\User\UserRepository;

/**
 * 用户仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\User\RegistrationService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\UserModel} 对齐：snake_case 列名、数组型列为 PHP 数组、
 * create() 分配自增 user_id 并补默认时间戳，返回完整行的拷贝（不可被外部 mutate 影响内部状态）。
 */
final class InMemoryUserRepository implements UserRepository
{
    /** @var array<int, array<string, mixed>> 已存用户行：user_id -> 行 */
    private array $rows = array();

    private int $autoId = 1000;

    public function findByAccount(string $channel, string $account): ?array
    {
        $column = strtolower(trim($channel)) === 'email' ? 'email' : 'mobile';
        $account = trim($account);

        foreach ($this->rows as $row) {
            if (($row[$column] ?? null) === $account) {
                return $row;
            }
        }

        return null;
    }

    public function findById(int $userId): ?array
    {
        return $this->rows[$userId] ?? null;
    }

    public function update(int $userId, array $attributes): ?array
    {
        if (!isset($this->rows[$userId])) {
            return null;
        }

        $this->rows[$userId] = array_merge(
            $this->rows[$userId],
            $attributes,
            array(
                'user_id'    => $userId,
                'updated_at' => '2026-05-24 12:00:00',
            )
        );

        return $this->rows[$userId];
    }

    public function create(array $attributes): array
    {
        $userId = ++$this->autoId;
        $now = '2026-05-24 12:00:00';

        $row = array_merge(
            array(
                'mobile'        => null,
                'email'         => null,
                'role_codes'    => array(),
                'identity_tags' => array(),
                'role_source'   => null,
                'status'        => 1,
                'lang'          => 'zh',
            ),
            $attributes,
            array(
                'user_id'    => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            )
        );

        $this->rows[$userId] = $row;

        return $row;
    }

    /** 测试辅助：当前已存账号数。 */
    public function count(): int
    {
        return count($this->rows);
    }
}
