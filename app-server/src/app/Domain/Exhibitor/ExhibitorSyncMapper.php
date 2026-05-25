<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

use App\Common\I18n\Lang;

/**
 * 老展商系统条目 → hc_exhibitor 列属性映射（纯静态，US-107 AC#4）
 *
 * 处理老系统增量条目的「空值 / 图片 / 多语言 / 状态转换」（AC#4），把异构源数据归一为
 * {@see ExhibitorAdminRepository} 写入口径（snake_case 列、多语言 {zh,en} 数组）。
 * 源字段名因系统而异 → 对每个目标列提供候选键回退（兼容常见命名）。
 *
 * 跳过规则（返回 null，调用方计入 skipped，不写库、不影响前台已有数据）：
 *  - 缺少同步源 ID（source_exhibitor_id 无法映射 → 不能去重 / 追溯）；
 *  - 缺少公司名称（name.zh 为空 → JSON NOT NULL 列无法落地）。
 *
 * 状态转换：源状态串映射为 audit_status（pending/approved/rejected）+ publish_status（0/1）。
 * 仅在【新建】时套用源状态；【更新】时由调用方剔除状态键以保留后台运营的审核 / 发布 / 推荐位决策。
 */
final class ExhibitorSyncMapper
{
    /** 合法展商分类。 */
    private const CATEGORIES = array('startup', 'investor', 'leading', 'government', 'university');

    /** 源分类同义词 → 标准分类。 */
    private const CATEGORY_ALIASES = array(
        'start-up'    => 'startup',
        'start_up'    => 'startup',
        'vc'          => 'investor',
        'investment'  => 'investor',
        'fund'        => 'investor',
        'enterprise'  => 'leading',
        'corporate'   => 'leading',
        'company'     => 'leading',
        'gov'         => 'government',
        'gov.'        => 'government',
        'edu'         => 'university',
        'school'      => 'university',
        'college'     => 'university',
    );

    /** 源状态 → audit_status=approved 的同义词。 */
    private const APPROVED_STATUSES = array('approved', 'active', 'published', 'online', 'enabled', 'normal', '1');

    /** 源状态 → audit_status=rejected 的同义词。 */
    private const REJECTED_STATUSES = array('rejected', 'disabled', 'offline', 'banned', 'denied');

    /** 源状态 → publish_status=1 的同义词（已上线 / 已发布）。 */
    private const PUBLISHED_STATUSES = array('published', 'online', 'active', 'enabled', '1');

    private function __construct()
    {
        // 纯静态映射器，禁止实例化
    }

    /**
     * 把一条老系统展商条目映射为 hc_exhibitor 列属性；无法落地返回 null（调用方计入 skipped）。
     *
     * @param mixed $item 老系统条目（关联数组）
     * @return array<string, mixed>|null 列属性（多语言列为 {zh,en} 数组），无法映射返回 null
     */
    public static function map(mixed $item): ?array
    {
        if (!is_array($item)) {
            return null;
        }

        $sourceId = self::firstString($item, array('source_exhibitor_id', 'source_id', 'id', 'exhibitor_id'));
        if ($sourceId === '') {
            return null;
        }

        $name = self::lang($item, array('name', 'company_name', 'title'), array('name_zh', 'company'), array('name_en'));
        if ($name['zh'] === '' && $name['en'] === '') {
            return null;
        }
        // JSON NOT NULL 列：zh 必须非空 → 缺 zh 用 en 兜底。
        if ($name['zh'] === '') {
            $name['zh'] = $name['en'];
        }

        $status = self::status(self::firstString($item, array('status', 'state', 'audit_status')));

        return array(
            'source_exhibitor_id' => $sourceId,
            'name'                => $name,
            'logo'                => self::imageOrNull($item, array('logo', 'logo_url', 'logo_image')),
            'intro'               => self::langOrNull($item, array('intro', 'description', 'desc'), array('intro_zh'), array('intro_en', 'description_en')),
            'category'            => self::category(self::firstString($item, array('category', 'type', 'industry'))),
            'venue_name'          => self::langOrNull($item, array('venue_name', 'venue', 'hall'), array('venue_zh'), array('venue_en')),
            'booth_no'            => self::stringOrNull($item, array('booth_no', 'booth', 'booth_number')),
            'audit_status'        => $status['audit_status'],
            'publish_status'      => $status['publish_status'],
            'video_url'           => self::imageOrNull($item, array('video_url', 'video')),
            'video_cover'         => self::imageOrNull($item, array('video_cover', 'video_thumb', 'cover')),
            'website'             => self::stringOrNull($item, array('website', 'url', 'homepage')),
            'public_email'        => self::stringOrNull($item, array('public_email', 'email', 'contact_email')),
            'contact_name'        => self::langOrNull($item, array('contact_name', 'contact'), array('contact_name_zh'), array('contact_name_en')),
            'contact_phone'       => self::stringOrNull($item, array('contact_phone', 'phone', 'mobile', 'tel')),
        );
    }

    /** 状态转换中【更新时需剔除】的源驱动键（保留后台运营的审核 / 发布决策）。 */
    public const STATUS_KEYS = array('audit_status', 'publish_status');

    /**
     * 源状态串 → {audit_status, publish_status}。
     *
     * @return array{audit_status: string, publish_status: int}
     */
    private static function status(string $raw): array
    {
        $value = strtolower(trim($raw));

        $audit = 'pending';
        if (in_array($value, self::APPROVED_STATUSES, true)) {
            $audit = 'approved';
        } elseif (in_array($value, self::REJECTED_STATUSES, true)) {
            $audit = 'rejected';
        }

        $publish = ($audit === 'approved' && in_array($value, self::PUBLISHED_STATUSES, true)) ? 1 : 0;

        return array('audit_status' => $audit, 'publish_status' => $publish);
    }

    /**
     * 源分类归一：标准分类原样、同义词映射，未知 / 空 → null。
     */
    private static function category(string $raw): ?string
    {
        $value = strtolower(trim($raw));
        if ($value === '') {
            return null;
        }
        if (in_array($value, self::CATEGORIES, true)) {
            return $value;
        }

        return self::CATEGORY_ALIASES[$value] ?? null;
    }

    /**
     * 取多语言 {zh,en}：优先整对象键（{zh,en} / JSON），回退 zh 单键、en 单键。
     *
     * @param array<string, mixed> $item
     * @param string[]             $objectKeys 可能是 {zh,en} 对象 / JSON / 标量的键
     * @param string[]             $zhKeys     单独的 zh 值键
     * @param string[]             $enKeys     单独的 en 值键
     * @return array{zh: string, en: string}
     */
    private static function lang(array $item, array $objectKeys, array $zhKeys, array $enKeys): array
    {
        foreach ($objectKeys as $key) {
            if (array_key_exists($key, $item) && (is_array($item[$key]) || self::looksLangObject($item[$key]))) {
                $lang = Lang::normalize($item[$key]);
                if ($lang['zh'] !== '' || $lang['en'] !== '') {
                    return self::fillSingles($lang, $item, $zhKeys, $enKeys);
                }
            }
        }

        // 对象键为标量（仅 zh）也接受
        $zh = self::firstString($item, array_merge($objectKeys, $zhKeys));
        $en = self::firstString($item, $enKeys);

        return array('zh' => $zh, 'en' => $en);
    }

    /**
     * 补全单语键：若对象只给了一边，用单独 zh/en 键补另一边。
     *
     * @param array{zh: string, en: string} $lang
     * @param array<string, mixed>          $item
     * @param string[]                      $zhKeys
     * @param string[]                      $enKeys
     * @return array{zh: string, en: string}
     */
    private static function fillSingles(array $lang, array $item, array $zhKeys, array $enKeys): array
    {
        if ($lang['zh'] === '') {
            $lang['zh'] = self::firstString($item, $zhKeys);
        }
        if ($lang['en'] === '') {
            $lang['en'] = self::firstString($item, $enKeys);
        }

        return $lang;
    }

    /**
     * 取多语言；全空 → null（可空多语言列）。
     *
     * @param array<string, mixed> $item
     * @param string[]             $objectKeys
     * @param string[]             $zhKeys
     * @param string[]             $enKeys
     * @return array{zh: string, en: string}|null
     */
    private static function langOrNull(array $item, array $objectKeys, array $zhKeys, array $enKeys): ?array
    {
        $lang = self::lang($item, $objectKeys, $zhKeys, $enKeys);

        return ($lang['zh'] === '' && $lang['en'] === '') ? null : $lang;
    }

    /** 值看起来像 {zh,en} JSON 对象串。 */
    private static function looksLangObject(mixed $value): bool
    {
        return is_string($value) && str_starts_with(ltrim($value), '{');
    }

    /**
     * 取第一个非空字符串键值（trim）。
     *
     * @param array<string, mixed> $item
     * @param string[]             $keys
     */
    private static function firstString(array $item, array $keys): string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $item) && is_scalar($item[$key])) {
                $value = trim((string) $item[$key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * 取第一个非空字符串键值；全空 → null（可空列）。
     *
     * @param array<string, mixed> $item
     * @param string[]             $keys
     */
    private static function stringOrNull(array $item, array $keys): ?string
    {
        $value = self::firstString($item, $keys);

        return $value !== '' ? $value : null;
    }

    /**
     * 图片 URL 归一（同 stringOrNull，语义化区分；空 → null）。
     *
     * @param array<string, mixed> $item
     * @param string[]             $keys
     */
    private static function imageOrNull(array $item, array $keys): ?string
    {
        return self::stringOrNull($item, $keys);
    }
}
