<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Common\I18n\Lang;

/**
 * 后台权限范围（不可变值对象）
 *
 * 承载一个运营角色解析出的【可见菜单 + 可操作按钮】范围，供：
 *  - {@see AdminAccessGuard} 运行时按菜单 / 按钮校验；
 *  - 登录 / 会话接口经 {@see self::toApi} 序列化为前端菜单树（菜单级 + 按钮级），驱动 US-083 左侧菜单与按钮渲染 / 路由守卫。
 *
 * 内部以「可见菜单 code 集合」+「全限定操作码（菜单.操作）集合」表达，构造时即按 {@see AdminMenu} 目录过滤掉非法项。
 */
final class AdminPermissionScope
{
    /** @var array<int, string> 可见菜单 code（去重、按目录顺序） */
    private array $menus;

    /** @var array<string, true> 全限定操作码集合（如 'ticket.save' => true），便于 O(1) 命中 */
    private array $actions;

    /**
     * @param string   $role         所属运营角色码（仅作展示；空串表示无角色 / 无权限）
     * @param string[] $menuCodes    可见菜单 code（非法项被忽略）
     * @param string[] $actionCodes  全限定操作码（菜单.操作；非法项被忽略）
     */
    public function __construct(
        private readonly string $role,
        array $menuCodes,
        array $actionCodes
    ) {
        $menus = array();
        foreach (AdminMenu::menuCodes() as $code) {
            if (in_array($code, $menuCodes, true)) {
                $menus[] = $code;
            }
        }
        $this->menus = $menus;

        $actions = array();
        foreach ($actionCodes as $code) {
            if (!is_string($code) || substr_count($code, '.') !== 1) {
                continue;
            }
            [$menu, $action] = explode('.', $code, 2);
            // 仅接受目录内合法的「菜单.操作」，且其菜单在可见集合内
            if (AdminMenu::hasAction($menu, $action) && in_array($menu, $menus, true)) {
                $actions[$code] = true;
            }
        }
        $this->actions = $actions;
    }

    /** 空权限范围（无任何菜单 / 操作）。 */
    public static function empty(string $role = ''): self
    {
        return new self($role, array(), array());
    }

    /** 所属运营角色码。 */
    public function role(): string
    {
        return $this->role;
    }

    /**
     * 可见菜单 code（按目录顺序）。
     *
     * @return string[]
     */
    public function menuCodes(): array
    {
        return $this->menus;
    }

    /**
     * 全限定操作码（按目录顺序）。
     *
     * @return string[]
     */
    public function actionCodes(): array
    {
        $ordered = array();
        foreach (AdminMenu::qualifiedActionCodes() as $code) {
            if (isset($this->actions[$code])) {
                $ordered[] = $code;
            }
        }

        return $ordered;
    }

    /** 是否可见某菜单（菜单级）。 */
    public function hasMenu(string $menu): bool
    {
        return in_array($menu, $this->menus, true);
    }

    /**
     * 是否具备某操作（按钮级）。
     *
     * 支持两种调用：hasAction('ticket.save')（全限定）或 hasAction('ticket','save')（分段）。
     */
    public function hasAction(string $menuOrQualified, ?string $action = null): bool
    {
        $code = $action === null ? $menuOrQualified : AdminMenu::qualify($menuOrQualified, $action);

        return isset($this->actions[$code]);
    }

    /** 是否为空范围（无任何菜单）。 */
    public function isEmpty(): bool
    {
        return $this->menus === array();
    }

    /**
     * 序列化为前端菜单树（菜单级 + 按钮级），多语言标签按 $lang 降维。
     *
     * 形如：{ role, roleLabel, menus: [ { code, label, actions: [ { code, label } ] } ], actionCodes: [...] }
     *
     * @return array<string, mixed>
     */
    public function toApi(string $lang = Lang::DEFAULT_LANG): array
    {
        $menus = array();
        foreach ($this->menus as $menu) {
            $actions = array();
            foreach (AdminMenu::actionsOf($menu) as $action) {
                if (!$this->hasAction($menu, $action)) {
                    continue;
                }
                $actions[] = array(
                    'code'  => $action,
                    'label' => Lang::pick(AdminMenu::actionLabel($action), $lang),
                );
            }

            $menus[] = array(
                'code'    => $menu,
                'label'   => Lang::pick(AdminMenu::menuLabel($menu), $lang),
                'actions' => $actions,
            );
        }

        return array(
            'role'        => $this->role,
            'roleLabel'   => Lang::pick(AdminRole::label($this->role), $lang),
            'menus'       => $menus,
            'actionCodes' => $this->actionCodes(),
        );
    }
}
