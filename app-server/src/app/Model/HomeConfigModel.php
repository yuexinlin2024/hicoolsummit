<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Cms\HomeConfigRepository;

use function PhalApi\DI;

/**
 * 首页配置数据访问（NotORM / MySQL · hc_home_config 表）
 *
 * {@see HomeConfigRepository} 的生产实现：
 *  - 经 `DI()->notorm->home_config` 访问 hc_home_config（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界完成 JSON 列（modules / bottom_nav）的解码，使业务/展示层始终拿到 PHP 数组；
 *  - 单活动 singleton：按 config_key 唯一键取一行。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class HomeConfigModel implements HomeConfigRepository
{
    /** 需要在 JSON 列与 PHP 数组之间解码的列。 */
    private const JSON_COLUMNS = array('modules', 'bottom_nav');

    public function find(string $configKey): ?array
    {
        $key = trim($configKey);
        if ($key === '') {
            return null;
        }

        $row = DI()->notorm->home_config->where('config_key', $key)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeRow(iterator_to_array($row));
    }

    public function save(string $configKey, array $row): array
    {
        $key = trim($configKey);
        if ($key === '') {
            $key = 'default';
        }

        $payload = $this->encodeRow($row);

        // 单活动 singleton：按 config_key 唯一键 upsert（沿用 AudienceCardModel 既有 upsert 范式）。
        $existing = DI()->notorm->home_config->where('config_key', $key)->fetch();
        if ($existing === false || $existing === null) {
            $payload['config_key'] = $key;
            DI()->notorm->home_config->insert($payload);
        } else {
            // 不覆盖 config_key/created_at；updated_at 由表 ON UPDATE CURRENT_TIMESTAMP 自动刷新。
            unset($payload['config_key']);
            DI()->notorm->home_config->where('config_key', $key)->update($payload);
        }

        // 统一回查完整行（拿到自增 config_id 与数据库时间戳，并使 JSON 列解码后回到数组形态）。
        $saved = $this->find($key);
        if ($saved !== null) {
            return $saved;
        }

        // 回查兜底（理论上不达；upsert 成功即应可查回），返回已写入属性的数组形态。
        return array_merge($row, array('config_key' => $key));
    }

    /**
     * 写入前：把数组型列编码为 JSON 字符串（modules / bottom_nav）。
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
