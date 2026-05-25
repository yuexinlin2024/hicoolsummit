<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Cms\HomeConfigRepository;

/**
 * 首页配置仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Cms\HomeConfigService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\HomeConfigModel} 对齐：snake_case 列名、JSON 列（modules/bottom_nav）
 * 为已解码的 PHP 数组。默认无任何配置（find 返回 null，触发基础配置兜底）；测试经 seed() 注入一行。
 */
final class InMemoryHomeConfigRepository implements HomeConfigRepository
{
    /** @var array<string, array<string, mixed>> 已存配置行：config_key -> 行 */
    private array $rows = array();

    public function find(string $configKey): ?array
    {
        return $this->rows[trim($configKey)] ?? null;
    }

    public function save(string $configKey, array $row): array
    {
        $key = trim($configKey);
        // 与生产 upsert 同口径：合并已存在行（保留 seed 的时间戳等），新值覆盖；modules/bottom_nav 仍为数组。
        $existing = $this->rows[$key] ?? array();
        $this->rows[$key] = array_merge($existing, $row, array('config_key' => $key));

        return $this->rows[$key];
    }

    /**
     * 测试辅助：注入一行配置（modules/bottom_nav 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seed(string $configKey, array $row): void
    {
        $this->rows[trim($configKey)] = $row;
    }
}
