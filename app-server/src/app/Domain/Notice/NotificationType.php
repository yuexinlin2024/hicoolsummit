<?php

declare(strict_types=1);

namespace App\Domain\Notice;

/**
 * 通知类型分类法（§3.9.3 · 驱动颜色与跳转规则）
 *
 * 通知创建（US-101）的类型白名单与「类型 → 默认标签语义色（tone）」映射，与读取端
 * {@see NoticePresenter} 的类型口径对齐（八类：议程/报名/直播/门票/邀请/连接/名片申请/系统公告）。
 *
 * 用途：
 *  - 创建/发送时校验 type 合法（{@see NotificationService::create}）；
 *  - 调用方未显式指定 tone 时按类型补默认色（写入自描述，前端缺省也能按 type 派生）。
 *
 * 纯常量 / 静态工具，无副作用。tone 取值约束在 hc_notice 注释枚举（blue/green/gray/orange/red）。
 */
final class NotificationType
{
    /** 议程提醒 */
    public const AGENDA = 'agenda';

    /** 报名结果 */
    public const SIGNUP = 'signup';

    /** 直播开始 / 回放 */
    public const LIVE = 'live';

    /** 门票 */
    public const TICKET = 'ticket';

    /** 邀请成功（US-045） */
    public const INVITE = 'invite';

    /** 商务连接（交流意向被转达等） */
    public const CONNECT = 'connect';

    /** 名片交换申请 / 结果（US-050 / US-094） */
    public const CARD_REQUEST = 'card_request';

    /** 系统公告 */
    public const SYSTEM = 'system';

    /**
     * 合法通知类型白名单（与 {@see NoticePresenter} 同口径）。
     *
     * @var string[]
     */
    public const ALL = array(
        self::AGENDA,
        self::SIGNUP,
        self::LIVE,
        self::TICKET,
        self::INVITE,
        self::CONNECT,
        self::CARD_REQUEST,
        self::SYSTEM,
    );

    /** 类型 → 默认标签语义色（缺省 tone，约束在 hc_notice 枚举 blue/green/gray/orange/red）。 */
    private const DEFAULT_TONES = array(
        self::AGENDA       => 'blue',
        self::SIGNUP       => 'green',
        self::LIVE         => 'orange',
        self::TICKET       => 'blue',
        self::INVITE       => 'gray',
        self::CONNECT      => 'blue',
        self::CARD_REQUEST => 'blue',
        self::SYSTEM       => 'gray',
    );

    /** 是否为合法通知类型。 */
    public static function isValid(string $type): bool
    {
        return in_array(trim($type), self::ALL, true);
    }

    /** 归一到白名单，未知回退 system（与 {@see NoticePresenter::normalizeType} 一致）。 */
    public static function normalize(string $type): string
    {
        $value = trim($type);

        return in_array($value, self::ALL, true) ? $value : self::SYSTEM;
    }

    /** 该类型的默认标签语义色（未知类型回退 system 的色）。 */
    public static function defaultTone(string $type): string
    {
        return self::DEFAULT_TONES[self::normalize($type)] ?? 'gray';
    }

    private function __construct()
    {
        // 纯常量 / 静态工具，禁止实例化
    }
}
