<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cms\DefaultHomeConfig;
use App\Domain\Cms\HomeConfigService;
use PHPUnit\Framework\TestCase;

final class DefaultHomeConfigTest extends TestCase
{
    public function testModulesCoverAllKnownTypesInSkeletonOrder(): void
    {
        $types = array_map(static fn (array $m): string => (string) $m['type'], DefaultHomeConfig::modules());

        // §4.3 骨架顺序，且与 HomeConfigService::MODULE_TYPES（前端 HomeModuleType）一一对应。
        $this->assertSame(HomeConfigService::MODULE_TYPES, $types);
    }

    public function testModulesAreSortedByAscendingSortOrder(): void
    {
        $orders = array_map(static fn (array $m): int => (int) $m['sortOrder'], DefaultHomeConfig::modules());
        $sorted = $orders;
        sort($sorted);

        $this->assertSame($sorted, $orders);
    }

    public function testEveryModuleHasRequiredShapeKeys(): void
    {
        foreach (DefaultHomeConfig::modules() as $module) {
            $this->assertArrayHasKey('type', $module);
            $this->assertArrayHasKey('visible', $module);
            $this->assertArrayHasKey('sortOrder', $module);
            $this->assertArrayHasKey('data', $module);
            $this->assertIsArray($module['data']);
        }
    }

    public function testHeroDataUsesLangTextObjects(): void
    {
        $hero = $this->moduleOfType('hero');

        $this->assertArrayHasKey('zh', $hero['data']['title']);
        $this->assertArrayHasKey('en', $hero['data']['title']);
        $this->assertNotSame('', $hero['data']['title']['zh']);
    }

    public function testTicketNotifyCarriesPromotionHiddenOverride(): void
    {
        $module = $this->moduleOfType('ticketNotify');

        $this->assertArrayHasKey('overrides', $module);
        $this->assertFalse($module['overrides']['promotion']['visible']);
    }

    public function testBottomNavHasFourFixedItems(): void
    {
        $nav = DefaultHomeConfig::bottomNav();
        $keys = array_map(static fn (array $n): string => (string) $n['key'], $nav);

        $this->assertSame(array('home', 'schedule', 'exhibitor', 'mine'), $keys);
        foreach ($nav as $item) {
            $this->assertArrayHasKey('label', $item);
            $this->assertArrayHasKey('icon', $item);
            $this->assertArrayHasKey('visible', $item);
        }
    }

    public function testConfigBundlesVersionStageModulesAndBottomNav(): void
    {
        $config = DefaultHomeConfig::config();

        $this->assertSame(DefaultHomeConfig::VERSION, $config['version']);
        $this->assertSame(DefaultHomeConfig::STAGE, $config['stage']);
        $this->assertSame(DefaultHomeConfig::modules(), $config['modules']);
        $this->assertSame(DefaultHomeConfig::bottomNav(), $config['bottomNav']);
    }

    /**
     * @return array<string, mixed>
     */
    private function moduleOfType(string $type): array
    {
        foreach (DefaultHomeConfig::modules() as $module) {
            if (($module['type'] ?? null) === $type) {
                return $module;
            }
        }

        $this->fail("基础配置缺少模块: {$type}");
    }
}
