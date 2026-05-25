<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\User\UserRepository;

use function PhalApi\DI;

/**
 * 用户账号数据访问（NotORM / MySQL · hc_user 表）
 *
 * {@see UserRepository} 的生产实现，本工程首个真实 Model：
 *  - 经 `DI()->notorm->user` 访问 hc_user（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界完成 JSON 列（role_codes / identity_tags）的编解码，使业务 / 展示层始终拿到 PHP 数组；
 *  - create() 插入后按账号回查完整行（拿到自增 user_id 与数据库默认时间戳），避免依赖驱动返回值差异。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class UserModel implements UserRepository
{
    /** 需要在 JSON 列与 PHP 数组之间编解码的列。 */
    private const JSON_COLUMNS = array('role_codes', 'identity_tags');

    public function findByAccount(string $channel, string $account): ?array
    {
        $column = $this->accountColumn($channel);
        if ($column === null) {
            return null;
        }

        $row = DI()->notorm->user->where($column, trim($account))->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeRow(iterator_to_array($row));
    }

    public function findById(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->user->where('user_id', $userId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeRow(iterator_to_array($row));
    }

    public function update(int $userId, array $attributes): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        if ($attributes !== array()) {
            DI()->notorm->user->where('user_id', $userId)->update($this->encodeRow($attributes));
        }

        // 统一回查完整行（NotORM update 返回受影响行数；值未变化时为 0，仍需返回当前行）。
        return $this->findById($userId);
    }

    public function create(array $attributes): array
    {
        $insert = $this->encodeRow($attributes);
        DI()->notorm->user->insert($insert);

        // 按本次注册的账号回查，拿到生成的 user_id 与数据库默认时间戳。
        $channel = isset($insert['email']) && $insert['email'] !== null ? 'email' : 'mobile';
        $account = (string) ($insert[$this->accountColumn($channel) ?? 'mobile'] ?? '');

        $row = $this->findByAccount($channel, $account);
        if ($row !== null) {
            return $row;
        }

        // 回查兜底（理论上不达；插入成功即应可查回），返回已写入属性以保证调用方拿到一致形态。
        return $this->decodeRow($insert);
    }

    /** 渠道 → 查询列名。 */
    private function accountColumn(string $channel): ?string
    {
        return match (strtolower(trim($channel))) {
            'mobile' => 'mobile',
            'email'  => 'email',
            default  => null,
        };
    }

    /**
     * 写入前：把数组型列编码为 JSON 字符串。
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function encodeRow(array $attributes): array
    {
        foreach (self::JSON_COLUMNS as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /**
     * 读取后：把 JSON 列解码为 PHP 数组，使上层始终拿到数组形态。
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeRow(array $row): array
    {
        foreach (self::JSON_COLUMNS as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
