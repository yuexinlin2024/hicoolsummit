<?php

declare(strict_types=1);

namespace App\Common\I18n;

/**
 * 多语言 {zh,en} 序列化工具
 *
 * 全站可翻译文本统一以 {zh,en} 结构存取（DB 中可为 JSON/TEXT 列）。本工具提供：
 *  - normalize() ：把任意来源值（数组 / JSON 字符串 / 标量 / null）归一为 {zh,en}；
 *  - make()      ：构造 {zh,en} 结构；
 *  - pick()      ：按语言取值，回退顺序 lang -> zh -> 任意非空 -> ''（对齐前端 pickText）；
 *  - serializeRow()：把一行数据中的指定多语言字段批量降维为单语言字符串（接口出参）。
 *
 * 纯静态、无副作用，便于复用与测试。
 */
final class Lang
{
    /** 默认/回退语言 */
    public const DEFAULT_LANG = 'zh';

    /** 支持的语言 */
    public const SUPPORTED = array('zh', 'en');

    /**
     * 构造 {zh,en} 结构
     *
     * @return array{zh: string, en: string}
     */
    public static function make(string $zh, string $en = ''): array
    {
        return array('zh' => $zh, 'en' => $en);
    }

    /**
     * 归一为 {zh,en}
     *
     * 支持入参：{zh,en} 数组、JSON 对象字符串、纯标量（视作 zh）、null（视作空）。
     *
     * @param mixed $field
     * @return array{zh: string, en: string}
     */
    public static function normalize($field): array
    {
        // DB 中以 JSON 字符串存储的可翻译列：尝试解码为数组
        if (is_string($field)) {
            $trimmed = ltrim($field);
            if ($trimmed !== '' && $trimmed[0] === '{') {
                $decoded = json_decode($field, true);
                if (is_array($decoded)) {
                    $field = $decoded;
                }
            }
        }

        if (is_array($field)) {
            return array(
                'zh' => isset($field['zh']) && is_scalar($field['zh']) ? (string) $field['zh'] : '',
                'en' => isset($field['en']) && is_scalar($field['en']) ? (string) $field['en'] : '',
            );
        }

        if (is_scalar($field)) {
            return array('zh' => (string) $field, 'en' => '');
        }

        return array('zh' => '', 'en' => '');
    }

    /**
     * 按语言取值；回退顺序 lang -> zh -> 任意非空 -> ''
     *
     * @param mixed $field
     */
    public static function pick($field, string $lang = self::DEFAULT_LANG): string
    {
        $normalized = self::normalize($field);

        if ($lang !== '' && isset($normalized[$lang]) && $normalized[$lang] !== '') {
            return $normalized[$lang];
        }

        if ($normalized['zh'] !== '') {
            return $normalized['zh'];
        }

        foreach ($normalized as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * 把一行数据中的指定多语言字段批量降维为单语言字符串
     *
     * @param array<string, mixed> $row
     * @param string[]             $fields 需要降维的字段名（值为 {zh,en} 结构）
     * @return array<string, mixed>
     */
    public static function serializeRow(array $row, array $fields, string $lang = self::DEFAULT_LANG): array
    {
        foreach ($fields as $key) {
            if (array_key_exists($key, $row)) {
                $row[$key] = self::pick($row[$key], $lang);
            }
        }

        return $row;
    }
}
