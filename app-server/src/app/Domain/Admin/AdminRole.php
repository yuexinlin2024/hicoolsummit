<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Common\Auth\Role;

/**
 * 后台运营角色分类法（纯常量 / 派生原语）
 *
 * 后台 RBAC 是【独立于 C 端业务角色】的一层：C 端 {@see Role}（观众 / 嘉宾 / 展商 / 工作人员）
 * 决定参会者权限；后台运营角色（本类）决定运营后台的菜单 / 按钮可见与可操作范围。
 *
 * 三个内置角色（权限范围由 {@see AdminPermissionResolver} 维护）：
 *  - super_admin（超级管理员）：全部菜单 + 全部按钮；
 *  - operator（运营）：除「权限管理（system）」外的全部运营菜单与按钮；
 *  - viewer（只读）：全部菜单可见，但仅 view 操作（无写 / 审核 / 同步等按钮）。
 *
 * ⚠️【账号↔运营角色的指派属暂缓范围】PRD §11 Open Question #1（后台运营账号是否与 app 工作人员账号同源）
 *    未定，故本期【不建后台账号表、不做按账号指派运营角色】。运行期统一约定：
 *    持 {@see Role::STAFF}（工作人员）的统一账号登录后台，默认映射为 super_admin（{@see self::forBusinessRole}）；
 *    {@see self::resolveForRow} 预留 admin_role 列读取钩子——待「后台账号 / 角色管理」story 落地后只需写该列，
 *    本 RBAC 机制（菜单目录 / 权限矩阵 / 守卫）无需改动。
 */
final class AdminRole
{
    /** 超级管理员：全部菜单 + 全部按钮 */
    public const SUPER_ADMIN = 'super_admin';

    /** 运营：除权限管理外的全部运营菜单与按钮 */
    public const OPERATOR = 'operator';

    /** 只读：全部菜单可见，仅 view 操作 */
    public const VIEWER = 'viewer';

    /**
     * 角色 {zh,en} 标签。
     *
     * @var array<string, array{zh: string, en: string}>
     */
    private const LABELS = array(
        self::SUPER_ADMIN => array('zh' => '超级管理员', 'en' => 'Super Admin'),
        self::OPERATOR    => array('zh' => '运营', 'en' => 'Operator'),
        self::VIEWER      => array('zh' => '只读', 'en' => 'Viewer'),
    );

    private function __construct()
    {
        // 纯常量 / 原语类，禁止实例化
    }

    /**
     * 全部后台运营角色码（按权限高→低）。
     *
     * @return string[]
     */
    public static function all(): array
    {
        return array(self::SUPER_ADMIN, self::OPERATOR, self::VIEWER);
    }

    /** 是否为合法后台运营角色码。 */
    public static function isValid(string $role): bool
    {
        return isset(self::LABELS[$role]);
    }

    /**
     * 角色 {zh,en} 标签；非法角色返回空 {zh,en}。
     *
     * @return array{zh: string, en: string}
     */
    public static function label(string $role): array
    {
        return self::LABELS[$role] ?? array('zh' => '', 'en' => '');
    }

    /**
     * 由 C 端业务角色码派生默认后台运营角色（暂缓按账号指派期间的统一约定）。
     *
     * 工作人员（{@see Role::STAFF}）→ super_admin；其余业务角色 / 访客 → null（无后台访问权限）。
     */
    public static function forBusinessRole(string $effectiveRoleCode): ?string
    {
        return $effectiveRoleCode === Role::STAFF ? self::SUPER_ADMIN : null;
    }

    /**
     * 由用户行解析后台运营角色：优先显式 admin_role 列（预留钩子），否则按业务角色派生。
     *
     * 无后台访问权限（非工作人员且无合法 admin_role）返回 null。
     *
     * @param array<string, mixed> $row 用户行（snake_case 列名）
     */
    public static function resolveForRow(array $row): ?string
    {
        $explicit = isset($row['admin_role']) && is_string($row['admin_role']) ? $row['admin_role'] : '';
        if (self::isValid($explicit)) {
            return $explicit;
        }

        return self::forBusinessRole((string) ($row['effective_role_code'] ?? ''));
    }
}
