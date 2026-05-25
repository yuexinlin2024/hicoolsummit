<?php

declare(strict_types=1);

namespace App\Domain\Activity;

/**
 * 活动域 id 归一工具（US-074 管理服务复用）
 *
 * 前端 id 一律为字符串（types/activity.ts 各契约的 id 字段）；管理服务在系统边界统一经本工具归一为整型，
 * 杜绝 "abc" / "0" / "-1" 等非法值落到仓储 where 条件。纯静态、无副作用。
 */
final class ActivityId
{
    /**
     * 单个 id 归一：空白 / 非数字 / 非正 → null（调用方据此判定「未指定 / 非法」）。
     */
    public static function parse(string $value): ?int
    {
        $trimmed = trim($value);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $id = (int) $trimmed;

        return $id > 0 ? $id : null;
    }

    /**
     * id 列表归一为 int[]（过滤非正值、去重、保留首次出现顺序）。
     *
     * @param array<int|string, mixed> $values
     * @return int[]
     */
    public static function parseList(array $values): array
    {
        $result = array();
        foreach ($values as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $result[$id] = $id;
            }
        }

        return array_values($result);
    }
}
