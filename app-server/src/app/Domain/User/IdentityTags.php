<?php

declare(strict_types=1);

namespace App\Domain\User;

/**
 * 身份标签分类法（纯常量 / 校验原语）
 *
 * 与前端契约 app/types/user.ts 的 `IdentityTagCode` 字面量【完全一致】（§5.1.2 归一集合）：
 *   entrepreneur（创业者）/ investor（投资机构）/ government（政府）/ enterprise（大企业）/
 *   media（媒体）/ university（高校）/ audience（观众）/ other（其他）。
 *
 * ⚠️ 身份标签【仅作展示与筛选】，不决定账号角色权限（FR-4）——更新身份标签【绝不】改写
 *    effective_role_code / role_codes（角色解析见 {@see \App\Common\Auth\Role}）。
 *
 * 供资料更新（{@see ProfileService}）校验入参，以及未来「身份标签字典」端点（/user/identity-tags）复用。
 */
final class IdentityTags
{
    /**
     * 全部合法身份标签编码（顺序对齐资料页 Bottom Sheet）。
     *
     * @var string[]
     */
    public const ALL = array(
        'entrepreneur',
        'investor',
        'government',
        'enterprise',
        'media',
        'university',
        'audience',
        'other',
    );

    /**
     * 身份标签编码 → 多语言展示文案 {zh,en}（与前端 app/mock/user.mock.ts 的身份字典逐项一致）。
     *
     * 供需要返回「身份徽标」的出参（报名观众 / 商务连接名片等）把编码降维为 {@see \App\Domain\User\UserPresenter}
     * 之外的轻量 IdentityTag（code + label），以及未来「身份标签字典」端点（/user/identity-tags）复用。
     *
     * @var array<string, array{zh: string, en: string}>
     */
    public const LABELS = array(
        'entrepreneur' => array('zh' => '创业者', 'en' => 'Entrepreneur'),
        'investor'     => array('zh' => '投资机构', 'en' => 'Investor'),
        'government'   => array('zh' => '政府', 'en' => 'Government'),
        'enterprise'   => array('zh' => '大企业', 'en' => 'Enterprise'),
        'media'        => array('zh' => '媒体', 'en' => 'Media'),
        'university'   => array('zh' => '高校', 'en' => 'University'),
        'audience'     => array('zh' => '观众', 'en' => 'Audience'),
        'other'        => array('zh' => '其他', 'en' => 'Other'),
    );

    /** 是否为合法身份标签编码。 */
    public static function isValid(string $code): bool
    {
        return in_array($code, self::ALL, true);
    }

    /**
     * 把身份标签编码降维为前端 IdentityTag 契约（code + 多语言 label）。
     *
     * @param string $code 身份标签编码
     * @return array{code: string, label: array{zh: string, en: string}}|null 合法编码返回 IdentityTag，非法返回 null
     */
    public static function tag(string $code): ?array
    {
        if (!isset(self::LABELS[$code])) {
            return null;
        }

        return array('code' => $code, 'label' => self::LABELS[$code]);
    }

    /**
     * 取一组身份标签里的【主身份】并降维为 IdentityTag（取首个合法编码）。
     *
     * 报名观众 / 名片仅展示单个身份徽标，约定取标签数组首个合法项；无合法标签返回 null（出参不输出徽标）。
     *
     * @param mixed $tags 身份标签集合（前端 IdentityTagCode[]，或已解码的 PHP 数组）
     * @return array{code: string, label: array{zh: string, en: string}}|null
     */
    public static function primaryTag(mixed $tags): ?array
    {
        if (!is_array($tags)) {
            return null;
        }
        foreach ($tags as $code) {
            if (is_string($code) && isset(self::LABELS[$code])) {
                return self::tag($code);
            }
        }

        return null;
    }

    /**
     * 归一一组身份标签：保序去重，且每一项都必须是合法编码。
     *
     * 输入预期为字符串数组（前端 IdentityTagCode[]）；非数组、含非字符串项、含非法编码均视为非法。
     *
     * @param mixed $tags 待校验的标签集合
     * @return string[] 归一后的合法标签（保序去重）
     * @throws \InvalidArgumentException 非数组 / 含非字符串项 / 含非法编码
     */
    public static function normalize(mixed $tags): array
    {
        if (!is_array($tags)) {
            throw new \InvalidArgumentException('身份标签格式非法');
        }

        $result = array();
        foreach ($tags as $tag) {
            if (!is_string($tag) || !self::isValid($tag)) {
                throw new \InvalidArgumentException('身份标签格式非法');
            }
            if (!in_array($tag, $result, true)) {
                $result[] = $tag;
            }
        }

        return $result;
    }

    private function __construct()
    {
        // 纯常量 / 校验原语类，禁止实例化
    }
}
