<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Admin\AdminMenu;
use PHPUnit\Framework\TestCase;

final class AdminMenuTest extends TestCase
{
    public function testMenuCodesCoverAllOperationalAreas(): void
    {
        $codes = AdminMenu::menuCodes();

        // 工程 PRD「重运营后台」职责的 11 个菜单全部就位
        foreach (array(
            AdminMenu::CMS,
            AdminMenu::ACTIVITY,
            AdminMenu::TICKET,
            AdminMenu::EXHIBITOR,
            AdminMenu::COOPERATION,
            AdminMenu::SOCIAL,
            AdminMenu::INVITE,
            AdminMenu::NOTIFY,
            AdminMenu::VENUE,
            AdminMenu::STATS,
            AdminMenu::SYSTEM,
        ) as $menu) {
            $this->assertContains($menu, $codes);
            $this->assertTrue(AdminMenu::isMenu($menu));
        }
    }

    public function testEveryMenuHasViewAction(): void
    {
        // view 是每个菜单的只读基线（viewer 角色依赖此约定）
        foreach (AdminMenu::menuCodes() as $menu) {
            $this->assertTrue(
                AdminMenu::hasAction($menu, AdminMenu::VIEW),
                "菜单 {$menu} 应含 view 操作"
            );
        }
    }

    public function testUnknownMenuIsRejected(): void
    {
        $this->assertFalse(AdminMenu::isMenu('nope'));
        $this->assertSame(array(), AdminMenu::actionsOf('nope'));
        $this->assertFalse(AdminMenu::hasAction('nope', AdminMenu::VIEW));
    }

    public function testQualifyAndQualifiedActionCodes(): void
    {
        $this->assertSame('ticket.save', AdminMenu::qualify(AdminMenu::TICKET, AdminMenu::SAVE));

        $all = AdminMenu::qualifiedActionCodes();
        $this->assertContains('ticket.save', $all);
        $this->assertContains('cms.view', $all);
        $this->assertContains('system.manage', $all);

        // 每个全限定码都应是合法的「菜单.操作」
        foreach ($all as $code) {
            $this->assertSame(1, substr_count($code, '.'));
            [$menu, $action] = explode('.', $code, 2);
            $this->assertTrue(AdminMenu::hasAction($menu, $action));
        }
    }

    public function testLabelsAreBilingual(): void
    {
        $label = AdminMenu::menuLabel(AdminMenu::TICKET);
        $this->assertArrayHasKey('zh', $label);
        $this->assertArrayHasKey('en', $label);
        $this->assertNotSame('', $label['zh']);
        $this->assertNotSame('', $label['en']);

        $actionLabel = AdminMenu::actionLabel(AdminMenu::SAVE);
        $this->assertNotSame('', $actionLabel['zh']);
        $this->assertNotSame('', $actionLabel['en']);

        // 未知项返回空 {zh,en}
        $this->assertSame(array('zh' => '', 'en' => ''), AdminMenu::menuLabel('nope'));
        $this->assertSame(array('zh' => '', 'en' => ''), AdminMenu::actionLabel('nope'));
    }

    public function testExhibitorMenuExposesAuditSyncBind(): void
    {
        $actions = AdminMenu::actionsOf(AdminMenu::EXHIBITOR);
        $this->assertContains(AdminMenu::AUDIT, $actions);
        $this->assertContains(AdminMenu::SYNC, $actions);
        $this->assertContains(AdminMenu::BIND, $actions);
    }
}
