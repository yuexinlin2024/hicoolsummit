<?php

declare(strict_types=1);

namespace App\Common\Auth;

use InvalidArgumentException;

/**
 * 功能权限注册表（权限码 → 最低角色 + 是否需展商主体绑定）
 *
 * 收口 PRD §5.2 权限矩阵的核心边界，供各接口经 {@see PermissionGuard} 校验。
 * 高阶角色自动继承低阶（由 Role 等级比较实现），故此处只声明【最低】所需角色。
 * 展商管理类权限额外要求绑定展商主体（needExhibitorBinding=true，对应 §5.4「绑定后才开放展商管理」）。
 */
final class Permission
{
    /** 活动报名（观众及以上） */
    public const ACTIVITY_SIGNUP = 'activity.signup';

    /** 提交交流意向 / 留言（观众及以上） */
    public const INTENTION_SUBMIT = 'intention.submit';

    /** 查看「仅报名可见」名片（观众及以上） */
    public const CARD_VIEW_SIGNED = 'card.view_signed';

    /** 公开 / 管理本人名片（嘉宾及以上） */
    public const CARD_PUBLISH = 'card.publish';

    /** 处理名片交换申请：同意 / 拒绝（嘉宾及以上） */
    public const CARD_EXCHANGE_HANDLE = 'card.exchange.handle';

    /** 管理展商资料 / 活动 / 展品（展商及以上 + 需绑定展商主体） */
    public const EXHIBITOR_MANAGE = 'exhibitor.manage';

    /** 活动签到（工作人员） */
    public const STAFF_CHECKIN = 'staff.checkin';

    /** 礼品核验 / 发放（工作人员） */
    public const STAFF_GIFT_VERIFY = 'staff.gift_verify';

    /**
     * 权限码 → 校验规则。
     *
     * @var array<string, array{role: string, needExhibitorBinding: bool}>
     */
    private const REGISTRY = array(
        self::ACTIVITY_SIGNUP      => array('role' => Role::AUDIENCE,  'needExhibitorBinding' => false),
        self::INTENTION_SUBMIT     => array('role' => Role::AUDIENCE,  'needExhibitorBinding' => false),
        self::CARD_VIEW_SIGNED     => array('role' => Role::AUDIENCE,  'needExhibitorBinding' => false),
        self::CARD_PUBLISH         => array('role' => Role::GUEST,     'needExhibitorBinding' => false),
        self::CARD_EXCHANGE_HANDLE => array('role' => Role::GUEST,     'needExhibitorBinding' => false),
        self::EXHIBITOR_MANAGE     => array('role' => Role::EXHIBITOR, 'needExhibitorBinding' => true),
        self::STAFF_CHECKIN        => array('role' => Role::STAFF,     'needExhibitorBinding' => false),
        self::STAFF_GIFT_VERIFY    => array('role' => Role::STAFF,     'needExhibitorBinding' => false),
    );

    private function __construct()
    {
        // 纯常量/注册表类，禁止实例化
    }

    /** 是否为已注册的权限码。 */
    public static function isDefined(string $permission): bool
    {
        return isset(self::REGISTRY[$permission]);
    }

    /**
     * 该权限要求的最低角色码。
     *
     * @throws InvalidArgumentException 未注册的权限码
     */
    public static function requiredRole(string $permission): string
    {
        if (!isset(self::REGISTRY[$permission])) {
            throw new InvalidArgumentException("未定义的权限码: {$permission}");
        }

        return self::REGISTRY[$permission]['role'];
    }

    /**
     * 该权限是否额外要求绑定展商主体。
     *
     * @throws InvalidArgumentException 未注册的权限码
     */
    public static function needsExhibitorBinding(string $permission): bool
    {
        if (!isset(self::REGISTRY[$permission])) {
            throw new InvalidArgumentException("未定义的权限码: {$permission}");
        }

        return self::REGISTRY[$permission]['needExhibitorBinding'];
    }

    /**
     * 全部已注册权限码。
     *
     * @return string[]
     */
    public static function all(): array
    {
        return array_keys(self::REGISTRY);
    }
}
