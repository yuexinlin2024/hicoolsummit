<?php

declare(strict_types=1);

namespace App\Domain\Admin;

/**
 * 后台菜单 / 按钮目录（纯常量 / 注册表）
 *
 * 收口运营后台的【菜单级 + 按钮级】资源清单（对齐工程 PRD「重运营后台」职责：
 * 首页 CMS / 活动·分舞台·议程分类·直播 / 票种配置与第三方映射 / 展商审核·同步·绑定·活动审核 /
 * 合作申请审核 / 商务连接处理池 / 观众邀请与内部员工账号关联 / 通知推送 / 场馆配置 / 数据统计 / RBAC）。
 *
 * 设计要点：
 *  - 每个菜单有唯一 code、{zh,en} 标签、若干「按钮（操作）」code；按钮以「菜单.操作」全限定码表达（如 ticket.save）；
 *  - 全部纯常量、无 DI / 无 DB，供 {@see AdminPermissionResolver} 计算角色权限范围、
 *    {@see AdminPermissionScope} 序列化为前端菜单树、{@see AdminAccessGuard} 运行时校验复用；
 *  - 后续各 admin 写域 story（US-105~111 等）若新增菜单 / 按钮，只往本目录加一行，
 *    权限矩阵在 {@see AdminPermissionResolver} 维护，不散落到各接口。
 */
final class AdminMenu
{
    // —— 菜单 code ——
    public const CMS         = 'cms';
    public const ACTIVITY    = 'activity';
    public const TICKET      = 'ticket';
    public const EXHIBITOR   = 'exhibitor';
    public const COOPERATION = 'cooperation';
    public const SOCIAL      = 'social';
    public const INVITE      = 'invite';
    public const NOTIFY      = 'notify';
    public const VENUE       = 'venue';
    public const STATS       = 'stats';
    public const SYSTEM      = 'system';

    // —— 操作（按钮）code ——
    public const VIEW   = 'view';
    public const SAVE   = 'save';
    public const DELETE = 'delete';
    public const AUDIT  = 'audit';
    public const SYNC   = 'sync';
    public const BIND   = 'bind';
    public const ASSIGN = 'assign';
    public const HANDLE = 'handle';
    public const RELATE = 'relate';
    public const EXPORT = 'export';
    public const SEND   = 'send';
    public const MANAGE = 'manage';

    /**
     * 菜单目录（定义顺序即左侧菜单排序）。每项：label {zh,en} + 该菜单下的操作 code 列表。
     * 约定每个菜单至少含 {@see self::VIEW}（只读基线）。
     *
     * @var array<string, array{label: array{zh: string, en: string}, actions: string[]}>
     */
    private const MENUS = array(
        self::CMS => array(
            'label'   => array('zh' => '首页配置', 'en' => 'Home CMS'),
            'actions' => array(self::VIEW, self::SAVE),
        ),
        self::ACTIVITY => array(
            'label'   => array('zh' => '活动管理', 'en' => 'Activities'),
            'actions' => array(self::VIEW, self::SAVE, self::DELETE),
        ),
        self::TICKET => array(
            'label'   => array('zh' => '票种配置', 'en' => 'Tickets'),
            'actions' => array(self::VIEW, self::SAVE),
        ),
        self::EXHIBITOR => array(
            'label'   => array('zh' => '展商管理', 'en' => 'Exhibitors'),
            'actions' => array(self::VIEW, self::AUDIT, self::SYNC, self::BIND),
        ),
        self::COOPERATION => array(
            'label'   => array('zh' => '合作申请', 'en' => 'Cooperation'),
            'actions' => array(self::VIEW, self::AUDIT, self::ASSIGN, self::SAVE),
        ),
        self::SOCIAL => array(
            'label'   => array('zh' => '商务连接', 'en' => 'Connections'),
            'actions' => array(self::VIEW, self::HANDLE, self::SAVE),
        ),
        self::INVITE => array(
            'label'   => array('zh' => '观众邀请', 'en' => 'Invitations'),
            'actions' => array(self::VIEW, self::RELATE, self::EXPORT),
        ),
        self::NOTIFY => array(
            'label'   => array('zh' => '通知推送', 'en' => 'Notifications'),
            'actions' => array(self::VIEW, self::SEND),
        ),
        self::VENUE => array(
            'label'   => array('zh' => '场馆配置', 'en' => 'Venue'),
            'actions' => array(self::VIEW, self::SAVE),
        ),
        self::STATS => array(
            'label'   => array('zh' => '数据统计', 'en' => 'Statistics'),
            'actions' => array(self::VIEW, self::EXPORT),
        ),
        self::SYSTEM => array(
            'label'   => array('zh' => '权限管理', 'en' => 'System & RBAC'),
            'actions' => array(self::VIEW, self::MANAGE),
        ),
    );

    /**
     * 操作（按钮）标签 {zh,en}（跨菜单共享，避免重复）。
     *
     * @var array<string, array{zh: string, en: string}>
     */
    private const ACTION_LABELS = array(
        self::VIEW   => array('zh' => '查看', 'en' => 'View'),
        self::SAVE   => array('zh' => '保存', 'en' => 'Save'),
        self::DELETE => array('zh' => '删除', 'en' => 'Delete'),
        self::AUDIT  => array('zh' => '审核', 'en' => 'Audit'),
        self::SYNC   => array('zh' => '同步', 'en' => 'Sync'),
        self::BIND   => array('zh' => '绑定', 'en' => 'Bind'),
        self::ASSIGN => array('zh' => '分配', 'en' => 'Assign'),
        self::HANDLE => array('zh' => '处理', 'en' => 'Handle'),
        self::RELATE => array('zh' => '账号关联', 'en' => 'Relate'),
        self::EXPORT => array('zh' => '导出', 'en' => 'Export'),
        self::SEND   => array('zh' => '发送', 'en' => 'Send'),
        self::MANAGE => array('zh' => '管理', 'en' => 'Manage'),
    );

    private function __construct()
    {
        // 纯常量 / 注册表，禁止实例化
    }

    /**
     * 全部菜单 code（按定义顺序）。
     *
     * @return string[]
     */
    public static function menuCodes(): array
    {
        return array_keys(self::MENUS);
    }

    /** 是否为合法菜单 code。 */
    public static function isMenu(string $menu): bool
    {
        return isset(self::MENUS[$menu]);
    }

    /**
     * 某菜单下的操作 code 列表；菜单非法返回空数组。
     *
     * @return string[]
     */
    public static function actionsOf(string $menu): array
    {
        return self::MENUS[$menu]['actions'] ?? array();
    }

    /** 某菜单是否含某操作。 */
    public static function hasAction(string $menu, string $action): bool
    {
        return in_array($action, self::actionsOf($menu), true);
    }

    /**
     * 菜单 {zh,en} 标签；菜单非法返回空 {zh,en}。
     *
     * @return array{zh: string, en: string}
     */
    public static function menuLabel(string $menu): array
    {
        return self::MENUS[$menu]['label'] ?? array('zh' => '', 'en' => '');
    }

    /**
     * 操作 {zh,en} 标签；未知操作返回空 {zh,en}。
     *
     * @return array{zh: string, en: string}
     */
    public static function actionLabel(string $action): array
    {
        return self::ACTION_LABELS[$action] ?? array('zh' => '', 'en' => '');
    }

    /**
     * 全部「菜单.操作」全限定权限码（按定义顺序），如 ['cms.view','cms.save',...]。
     *
     * @return string[]
     */
    public static function qualifiedActionCodes(): array
    {
        $codes = array();
        foreach (self::MENUS as $menu => $def) {
            foreach ($def['actions'] as $action) {
                $codes[] = self::qualify($menu, $action);
            }
        }

        return $codes;
    }

    /** 组合菜单与操作为全限定权限码（如 ticket + save → ticket.save）。 */
    public static function qualify(string $menu, string $action): string
    {
        return $menu . '.' . $action;
    }
}
