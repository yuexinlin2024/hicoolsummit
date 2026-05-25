<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\TicketThemeResolver;
use PHPUnit\Framework\TestCase;

final class TicketThemeResolverTest extends TestCase
{
    public function testResolvesFullThemeFromArray(): void
    {
        $colors = TicketThemeResolver::resolveColors(array(
            'primary'   => '#7c3aed',
            'gradient'  => array('#7c3aed', '#4f46e5'),
            'textColor' => '#ffffff',
        ));

        $this->assertSame(array(
            'primary'   => '#7c3aed',
            'gradient'  => array('#7c3aed', '#4f46e5'),
            'textColor' => '#ffffff',
        ), $colors);
    }

    public function testResolvesPrimaryOnlyOmitsGradientAndText(): void
    {
        $colors = TicketThemeResolver::resolveColors(array('primary' => '#2563eb'));

        $this->assertSame(array('primary' => '#2563eb'), $colors);
        $this->assertArrayNotHasKey('gradient', $colors);
        $this->assertArrayNotHasKey('textColor', $colors);
    }

    public function testDecodesJsonStringThemeColors(): void
    {
        $colors = TicketThemeResolver::resolveColors('{"primary":"#b45309","textColor":"#fffbeb"}');

        $this->assertSame(array('primary' => '#b45309', 'textColor' => '#fffbeb'), $colors);
    }

    public function testGradientRequiresTwoNonEmptyEntries(): void
    {
        // 仅一个渐变色 → 不输出 gradient（前端会用 primary 自成单色票面）。
        $colors = TicketThemeResolver::resolveColors(array(
            'primary'  => '#2563eb',
            'gradient' => array('#2563eb'),
        ));

        $this->assertSame(array('primary' => '#2563eb'), $colors);
    }

    public function testReturnsNullWhenNoColorsConfigured(): void
    {
        $this->assertNull(TicketThemeResolver::resolveColors(null));
        $this->assertNull(TicketThemeResolver::resolveColors(array()));
        $this->assertNull(TicketThemeResolver::resolveColors('not-json'));
        $this->assertNull(TicketThemeResolver::resolveColors(array('primary' => '   ')));
    }

    public function testDefaultColorsAlignWithBrandTokens(): void
    {
        $this->assertSame(array(
            'primary'   => '#4f46e5',
            'gradient'  => array('#4f46e5', '#2563eb'),
            'textColor' => '#ffffff',
        ), TicketThemeResolver::defaultColors());

        $this->assertSame('default', TicketThemeResolver::DEFAULT_KEY);
    }
}
