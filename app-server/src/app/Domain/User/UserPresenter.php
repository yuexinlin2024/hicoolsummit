<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Common\Auth\Role;
use App\Common\Util\Mask;

/**
 * 用户行 → 前端用户契约序列化器（纯静态）
 *
 * 把 hc_user 行（snake_case 列名）降维为前端 `types/user.ts` 的 `User`（camelCase）：
 *  - 手机号 / 邮箱在【展示出参】统一脱敏（{@see Mask}），不回显明文（与前端「展示处后端脱敏」契约一致）；
 *  - 数组型字段（role_codes / identity_tags）归一为 string[]（兼容已解码数组与历史 JSON 字符串两种形态）；
 *  - 单语言资料字段（real_name/organization/position/bio/avatar_url）直接映射，缺失回退空串。
 *
 * 注册（US-015）/ 短信登录（US-016）/ 当前用户（US-017）/ 个人资料（US-104）等返回用户对象的接口统一经此序列化。
 */
final class UserPresenter
{
    /**
     * @param array<string, mixed> $row        hc_user 行
     * @param bool|null            $cardPublic 嘉宾「公开我的名片」开关（US-104）；非 null 才输出 cardPublic 字段，
     *                                         供资料接口对嘉宾携带（前端 User.cardPublic 为可选字段）。
     * @return array<string, mixed> 前端 User 契约
     */
    public static function toApi(array $row, ?bool $cardPublic = null): array
    {
        $api = array(
            'userId'            => (string) ($row['user_id'] ?? ''),
            'mobile'            => Mask::mobile(self::nullableString($row['mobile'] ?? null)),
            'email'             => Mask::email(self::nullableString($row['email'] ?? null)),
            'name'              => (string) ($row['real_name'] ?? ''),
            'avatar'            => (string) ($row['avatar_url'] ?? ''),
            'company'           => (string) ($row['organization'] ?? ''),
            'title'             => (string) ($row['position'] ?? ''),
            'bio'               => (string) ($row['bio'] ?? ''),
            'roleCodes'         => self::stringList($row['role_codes'] ?? array()),
            'effectiveRoleCode' => (string) ($row['effective_role_code'] ?? Role::AUDIENCE),
            'roleSource'        => (string) ($row['role_source'] ?? ''),
            'identityTags'      => self::stringList($row['identity_tags'] ?? array()),
            'lang'              => (string) ($row['lang'] ?? 'zh'),
        );

        if ($cardPublic !== null) {
            $api['cardPublic'] = $cardPublic;
        }

        return $api;
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * 归一为字符串数组：接受 PHP 数组（契约形态）或 JSON 字符串（防御历史/裸行）。
     *
     * @return string[]
     */
    private static function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : array();
        }

        if (!is_array($value)) {
            return array();
        }

        $list = array();
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $list[] = $item;
            }
        }

        return $list;
    }

    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }
}
