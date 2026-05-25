<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Admin\AdminMenu;
use App\Domain\Admin\AdminPermissionResolver;
use App\Domain\Admin\AdminRole;
use PHPUnit\Framework\TestCase;

final class AdminPermissionResolverTest extends TestCase
{
    private AdminPermissionResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new AdminPermissionResolver();
    }

    public function testSuperAdminHasEveryMenuAndAction(): void
    {
        $scope = $this->resolver->resolve(AdminRole::SUPER_ADMIN);

        $this->assertSame(AdminMenu::menuCodes(), $scope->menuCodes());
        $this->assertSame(AdminMenu::qualifiedActionCodes(), $scope->actionCodes());
        $this->assertTrue($scope->hasMenu(AdminMenu::SYSTEM));
        $this->assertTrue($scope->hasAction(AdminMenu::SYSTEM, AdminMenu::MANAGE));
        $this->assertTrue($scope->hasAction('ticket.save'));
    }

    public function testOperatorHasAllButSystemMenu(): void
    {
        $scope = $this->resolver->resolve(AdminRole::OPERATOR);

        // 全部运营菜单可见与可写，唯独无权限管理（system）
        $this->assertFalse($scope->hasMenu(AdminMenu::SYSTEM));
        $this->assertFalse($scope->hasAction(AdminMenu::SYSTEM, AdminMenu::MANAGE));

        $this->assertTrue($scope->hasMenu(AdminMenu::TICKET));
        $this->assertTrue($scope->hasAction(AdminMenu::TICKET, AdminMenu::SAVE));
        $this->assertTrue($scope->hasAction(AdminMenu::EXHIBITOR, AdminMenu::AUDIT));
        $this->assertTrue($scope->hasAction(AdminMenu::NOTIFY, AdminMenu::SEND));

        foreach ($scope->menuCodes() as $menu) {
            $this->assertNotSame(AdminMenu::SYSTEM, $menu);
        }
    }

    public function testViewerSeesAllMenusButOnlyViewActions(): void
    {
        $scope = $this->resolver->resolve(AdminRole::VIEWER);

        // 全部菜单可见
        $this->assertSame(AdminMenu::menuCodes(), $scope->menuCodes());

        // 仅 view 操作，无任何写 / 审核 / 同步 / 发送按钮
        $this->assertTrue($scope->hasAction(AdminMenu::TICKET, AdminMenu::VIEW));
        $this->assertFalse($scope->hasAction(AdminMenu::TICKET, AdminMenu::SAVE));
        $this->assertFalse($scope->hasAction(AdminMenu::EXHIBITOR, AdminMenu::AUDIT));
        $this->assertFalse($scope->hasAction(AdminMenu::NOTIFY, AdminMenu::SEND));

        foreach ($scope->actionCodes() as $code) {
            $this->assertStringEndsWith('.' . AdminMenu::VIEW, $code);
        }
    }

    public function testInvalidOrNullRoleYieldsEmptyScope(): void
    {
        foreach (array(null, '', 'root') as $role) {
            $scope = $this->resolver->resolve($role);
            $this->assertTrue($scope->isEmpty());
            $this->assertSame(array(), $scope->menuCodes());
            $this->assertSame(array(), $scope->actionCodes());
            $this->assertFalse($scope->hasMenu(AdminMenu::CMS));
        }
    }

    public function testToApiSerializesBilingualMenuTree(): void
    {
        $api = $this->resolver->resolve(AdminRole::OPERATOR)->toApi('en');

        $this->assertSame(AdminRole::OPERATOR, $api['role']);
        $this->assertSame('Operator', $api['roleLabel']);
        $this->assertIsArray($api['menus']);
        $this->assertContains('ticket.save', $api['actionCodes']);

        // 菜单树含 code + 已降维为 en 的 label + 该菜单可操作按钮（短码）
        $ticket = null;
        foreach ($api['menus'] as $menu) {
            if ($menu['code'] === AdminMenu::TICKET) {
                $ticket = $menu;
                break;
            }
        }
        $this->assertNotNull($ticket);
        $this->assertSame('Tickets', $ticket['label']);
        $actionCodes = array_column($ticket['actions'], 'code');
        $this->assertContains(AdminMenu::VIEW, $actionCodes);
        $this->assertContains(AdminMenu::SAVE, $actionCodes);

        // operator 的菜单树不含 system
        $this->assertNotContains(AdminMenu::SYSTEM, array_column($api['menus'], 'code'));
    }
}
