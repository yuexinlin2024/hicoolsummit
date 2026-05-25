<?php

declare(strict_types=1);

namespace App\Common\Adapter;

/**
 * 第三方功能开关（feature flag）注册表
 *
 * 收口「保利威 / 票务 / 老展商同步 / 短信邮件 / 滑动验证 / 第三方登录 / Push 推送 / 微信订阅消息 /
 * AI 文档解析 / 对象存储」十个集成的开关与配置（来源 config/thirdparty.php，全部经环境变量注入、默认关闭）。
 *
 * - isEnabled(key)：该集成是否启用（缺省/未配置 → false → 走 Mock 兜底）；
 * - settings(key) ：该集成的配置子数组（凭据 / 端点等，由真实适配器消费）；
 * - all()         ：十个集成的启用状态映射（供健康检查 / 运维概览）。
 *
 * 由原始配置数组构造（纯类、无 DI），便于单测。未知 key 一律按「未启用 + 空配置」处理，绝不抛出。
 */
final class FeatureFlags
{
    /** 保利威直播 / 回放 */
    public const POLYV = 'polyv';

    /** 票务（购票 / 票状态同步） */
    public const TICKET = 'ticket';

    /** 老展商系统同步 */
    public const EXHIBITOR_SYNC = 'exhibitor_sync';

    /** 短信 / 邮件 */
    public const MESSAGING = 'messaging';

    /** 滑动验证码 */
    public const CAPTCHA = 'captcha';

    /** 第三方登录（Google / 微信） */
    public const OAUTH = 'oauth';

    /** App Push 推送 */
    public const PUSH = 'push';

    /** 微信订阅消息 */
    public const WECHAT_SUBSCRIBE = 'wechat_subscribe';

    /** AI 文档解析（US-075 · AI 智能导入：上传文档 → 议程/嘉宾初稿） */
    public const DOC_PARSE = 'doc_parse';

    /** 对象存储 / CDN（US-100 · 统一文件 / 图片上传 → 可访问 URL） */
    public const STORAGE = 'storage';

    /**
     * 全部已登记的集成 key（顺序对齐 AC#1 清单 + 后续增补通道）。
     *
     * @var string[]
     */
    public const KNOWN = array(
        self::POLYV,
        self::TICKET,
        self::EXHIBITOR_SYNC,
        self::MESSAGING,
        self::CAPTCHA,
        self::OAUTH,
        self::PUSH,
        self::WECHAT_SUBSCRIBE,
        self::DOC_PARSE,
        self::STORAGE,
    );

    /** @var array<string, mixed> 形如 ['polyv' => ['enabled' => bool, ...凭据], ...] */
    private array $config;

    /**
     * @param array<string, mixed> $config config/thirdparty.php 返回的数组
     */
    public function __construct(array $config = array())
    {
        $this->config = $config;
    }

    /** 该集成是否启用（未配置 / 非数组 → false）。 */
    public function isEnabled(string $key): bool
    {
        $section = $this->config[$key] ?? null;

        return is_array($section) && (bool) ($section['enabled'] ?? false);
    }

    /**
     * 该集成的配置子数组（含 enabled 与各凭据；未配置 → 空数组）。
     *
     * @return array<string, mixed>
     */
    public function settings(string $key): array
    {
        $section = $this->config[$key] ?? null;

        return is_array($section) ? $section : array();
    }

    /** 是否为已登记的集成 key。 */
    public function isKnown(string $key): bool
    {
        return in_array($key, self::KNOWN, true);
    }

    /**
     * 十个集成的启用状态映射。
     *
     * @return array<string, bool>
     */
    public function all(): array
    {
        $map = array();
        foreach (self::KNOWN as $key) {
            $map[$key] = $this->isEnabled($key);
        }

        return $map;
    }
}
