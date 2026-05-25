<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Cooperation\CooperationRepository;

use function PhalApi\DI;

/**
 * 合作域数据访问（NotORM / MySQL · hc_cooperation_application 写 / hc_cooperation_entry_config 读）
 *
 * {@see CooperationRepository} 的生产实现，沿用 {@see ExhibitorModel} / {@see IntentionModel} 既有范式：
 *  - 经 `DI()->notorm->cooperation_entry_config` / `->cooperation_application` 访问对应表
 *    （表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 入口配置读取在边界解码 JSON 列（title/subtitle/help_text）为 PHP 数组（同 ExhibitorModel decodeJsonColumns）；
 *  - 申请写入时把 content_payload 数组编码为 JSON 字符串（同 encodeJsonColumns 口径）；
 *  - 合作申请为「表单提交—进处理池」单向写入、无业务唯一键可回查（application_id 自增、dbs key 配置与本表
 *    PK 不一致 → 自增键不可靠），create 直接返回写入属性（同 IntentionModel；调用方不依赖自增 id）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class CooperationModel implements CooperationRepository
{
    /** 入口配置的 JSON 列（解码为 PHP 数组 {zh,en} 后交上层）。 */
    private const ENTRY_JSON_COLUMNS = array('title', 'subtitle', 'help_text');

    public function listVisibleEntries(): array
    {
        $result = DI()->notorm->cooperation_entry_config
            ->where('visible', 1)
            ->order('sort_order')
            ->order('entry_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::ENTRY_JSON_COLUMNS);
        }

        return $rows;
    }

    public function createApplication(array $attributes): array
    {
        $insert = $this->encodeJsonColumns($attributes, array('content_payload'));
        DI()->notorm->cooperation_application->insert($insert);

        // 无业务唯一键可回查（application_id 自增、dbs key 配置与本表 PK 不一致 → 自增键不可靠），
        // 合作申请写入后调用方只需确认成功，故返回写入属性即可（不依赖自增 id，同 IntentionModel）。
        return $attributes;
    }

    /**
     * 写入前：把指定列中的数组值编码为 JSON 字符串，其余原样保留（同 ExhibitorModel 口径）。
     *
     * @param array<string, mixed> $attributes
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function encodeJsonColumns(array $attributes, array $columns): array
    {
        foreach ($columns as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /**
     * 把指定 JSON 列解码为 PHP 数组（{zh,en}），使上层始终拿到数组形态（同 ExhibitorModel 口径）。
     *
     * @param array<string, mixed> $row
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row, array $columns): array
    {
        foreach ($columns as $column) {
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
