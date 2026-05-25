<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Ticket\DefaultStampConfig;
use PHPUnit\Framework\TestCase;

final class DefaultStampConfigTest extends TestCase
{
    public function testBoothsAreNonEmptyAndWellFormed(): void
    {
        $booths = DefaultStampConfig::booths();

        $this->assertNotSame(array(), $booths);
        foreach ($booths as $booth) {
            $this->assertArrayHasKey('boothId', $booth);
            $this->assertNotSame('', $booth['boothId']);
            $this->assertArrayHasKey('name', $booth);
            $this->assertArrayHasKey('zh', $booth['name']);
            $this->assertArrayHasKey('en', $booth['name']);
            $this->assertNotSame('', $booth['name']['zh']);
            $this->assertNotSame('', $booth['name']['en']);
        }
    }

    public function testBoothIdsAreUnique(): void
    {
        $ids = array_map(static fn (array $b): string => $b['boothId'], DefaultStampConfig::booths());

        $this->assertSame($ids, array_values(array_unique($ids)));
    }

    public function testTotalEqualsBoothCount(): void
    {
        $this->assertSame(count(DefaultStampConfig::booths()), DefaultStampConfig::total());
    }

    public function testBoothNameLookupHits(): void
    {
        $first = DefaultStampConfig::booths()[0];

        $this->assertSame($first['name'], DefaultStampConfig::boothName($first['boothId']));
    }

    public function testBoothNameLookupTrimsInput(): void
    {
        $first = DefaultStampConfig::booths()[0];

        $this->assertSame($first['name'], DefaultStampConfig::boothName('  ' . $first['boothId'] . '  '));
    }

    public function testBoothNameLookupMissReturnsNull(): void
    {
        $this->assertNull(DefaultStampConfig::boothName('does-not-exist'));
    }

    public function testRulesArePreservedBilingual(): void
    {
        $rules = DefaultStampConfig::rules();

        $this->assertNotSame(array(), $rules);
        foreach ($rules as $rule) {
            $this->assertArrayHasKey('zh', $rule);
            $this->assertArrayHasKey('en', $rule);
            $this->assertNotSame('', $rule['zh']);
            $this->assertNotSame('', $rule['en']);
        }
    }
}
